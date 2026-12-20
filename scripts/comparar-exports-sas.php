<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;

final class ComparacionSas
{
    private const ARCHIVO = ['cache', 'cache_locks', 'failed_jobs', 'jobs', 'job_batches', 'migrations',
        'password_reset_tokens', 'sessions'];
    private const MODELOS = [
        'App\\Models\\Company' => 'companies',
        'App\\Models\\OccasionalServiceEntry' => 'occasional_service_entries',
        'App\\Models\\OccasionalServicePayment' => 'occasional_service_payments',
        'App\\Models\\Provider' => 'providers',
        'App\\Models\\PurchaseOrder' => 'purchase_orders',
        'App\\Models\\RecurringService' => 'recurring_services',
        'App\\Models\\User' => 'users',
    ];

    private array $indicesOrigen = [];
    private array $indicesDestino = [];
    private array $mapas = [];
    private ?Encrypter $cifradoSas = null;

    private function leerExport(string $path): array
    {
        $parser = new \App\Console\Commands\ArchiveSasDump();
        $schema = (new ReflectionMethod($parser, 'scanSourceSchema'))->invoke($parser, $path);
        $sql = new ReflectionMethod($parser, 'statements');
        $tuples = new ReflectionMethod($parser, 'parseValueTuples');
        $rows = [];
        foreach ($sql->invoke($parser, $path) as $statement) {
            if (!preg_match('/^INSERT\s+INTO\s+`([^`]+)`\s*(?:\((.*?)\))?\s+VALUES\s*(.+)$/is', $statement, $match)) {
                continue;
            }
            $table = $match[1];
            preg_match_all('/`((?:``|[^`])+)`/', $match[2], $m);
            $columns = $m[1] ? array_map(fn (string $name) => str_replace('``', '`', $name), $m[1])
                : array_column($schema[$table]['columns'], 'name');
            foreach ($tuples->invoke($parser, $match[3], $table) as $values) {
                $rows[$table][] = array_combine($columns, $values);
            }
        }
        return [$schema, $rows];
    }

    public function ejecutar(string $sasPath, string $localPath, ?string $sasEnv): int
    {
        [$sasSchema, $sas] = $this->leerExport($sasPath);
        [$localSchema, $local] = $this->leerExport($localPath);
        $sha = hash_file('sha256', $sasPath);
        if ($sha === false || $sasSchema === [] || isset($sasSchema['legacy_sas_import_batches'])) {
            throw new RuntimeException('El primer SQL debe ser el export original de SAS.');
        }
        $batch = null;
        foreach ($local['legacy_sas_import_batches'] ?? [] as $candidate) {
            if ($candidate['source_system'] === 'sasordenesdecompra' && hash_equals($candidate['source_dump_sha256'], $sha)) {
                $batch = $candidate;
                break;
            }
        }
        if ($batch === null) {
            throw new RuntimeException('El export local no incluye un lote SAS con la misma huella que el dump de origen.');
        }
        if ($sasEnv !== null) {
            $contents = @file_get_contents($sasEnv);
            if ($contents === false) {
                throw new RuntimeException('No se pudo abrir el archivo de configuración de SAS.');
            }
            $env = \Dotenv\Dotenv::parse($contents);
            $key = $env['APP_KEY'] ?? '';
            $key = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
            if (!is_string($key) || $key === '') {
                throw new RuntimeException('No se pudo leer la clave de SAS de la ruta indicada.');
            }
            $this->cifradoSas = new Encrypter($key, $env['APP_CIPHER'] ?? 'AES-256-CBC');
        }

        $meta = json_decode($batch['metadata'] ?? '{}', true, flags: JSON_THROW_ON_ERROR) ?? [];
        $this->mapas = $meta['operational_import']['id_map'] ?? [];
        $catalogos = ['construction_unit_prices' => 'code', 'occasional_services' => 'name', 'provider_business_lines' => 'name'];
        foreach ($sas as $table => $records) {
            $this->indicesOrigen[$table] = array_column($records, null, 'id');
            $this->indicesDestino[$table] = array_column($local[$table] ?? [], null, 'id');
            if (!isset($catalogos[$table])) {
                continue;
            }
            $column = $catalogos[$table];
            $match = array_column($local[$table] ?? [], 'id', $column);
            if (count($match) !== count($local[$table] ?? [])) {
                throw new RuntimeException("Existe una clave de catálogo duplicada en {$table}.");
            }
            foreach ($records as $row) {
                if (!isset($this->mapas[$table][$row['id']]) && isset($match[$row[$column]])) {
                    $this->mapas[$table][$row['id']] = $match[$row[$column]];
                }
            }
        }

        echo 'Huella SAS: ', $sha, PHP_EOL;
        echo 'Lote en el export local: ', $batch['id'], ' | carga integral: ',
            !empty($meta['operational_import']['complete']) ? 'sí' : 'pendiente', PHP_EOL;
        $archive = $this->verificarArchivo($batch, $sasSchema, $sas, $local);
        $totals = ['presentes' => 0, 'faltan' => 0, 'sin mapa' => 0, 'filas distintas' => 0, 'FK incorrectas' => 0,
            'FK verificadas' => 0, 'fechas técnicas distintas' => 0, 'cámara sin verificar' => 0, 'solo archivo' => 0];
        foreach ($sas as $table => $records) {
            if (in_array($table, self::ARCHIVO, true)) {
                $totals['solo archivo'] += count($records);
                continue;
            }
            $relaciones = [];
            preg_match_all('/FOREIGN KEY\s*\(`(\w+)`\)\s+REFERENCES\s+`(\w+)`\s*\(`id`\)/i',
                implode("\n", $sasSchema[$table]['ddl']), $refs, PREG_SET_ORDER);
            foreach ($refs as [, $column, $target]) {
                $relaciones[$column] = $target;
            }
            $stats = array_fill_keys(array_diff(array_keys($totals), ['solo archivo']), 0);
            $fields = [];
            $used = [];
            $types = array_column($localSchema[$table]['columns'] ?? [], 'definition', 'name');
            foreach ($records as $row) {
                $id = $this->mapas[$table][$row['id'] ?? ''] ?? null;
                if ($id === null) {
                    $stats[empty($local[$table]) ? 'faltan' : 'sin mapa']++;
                    continue;
                }
                $target = $this->indicesDestino[$table][$id] ?? null;
                if ($target === null) {
                    $stats['faltan']++;
                    continue;
                }
                if (isset($used[$id])) {
                    $stats['sin mapa']++;
                    $fields['ID de destino repetido'] = ($fields['ID de destino repetido'] ?? 0) + 1;
                    continue;
                }
                $used[$id] = true;
                $stats['presentes']++;
                $this->compararFila($table, $row, $target, $types, $relaciones, $stats, $fields);
            }
            foreach ($stats as $name => $count) {
                $totals[$name] += $count;
            }
            echo $table, ': origen ', count($records), ', local ', count($local[$table] ?? []);
            foreach ($stats as $name => $count) {
                if ($count > 0) {
                    echo " | {$name} {$count}";
                }
            }
            echo PHP_EOL;
            if ($fields !== []) {
                echo '  Columnas distintas: ', json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
            }
        }
        echo 'Resumen: ', json_encode($totals, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
        return !$archive || $totals['faltan'] + $totals['sin mapa'] + $totals['filas distintas']
            + $totals['FK incorrectas'] + $totals['cámara sin verificar'] > 0 ? 2 : 0;
    }

    private function verificarArchivo(array $batch, array $schema, array $sas, array $local): bool
    {
        $tables = $rows = [];
        foreach ($local['legacy_sas_import_tables'] ?? [] as $entry) {
            if ($entry['batch_id'] === $batch['id']) {
                $tables[$entry['source_table_name']] = $entry;
            }
        }
        $tableIds = array_column($tables, 'source_table_name', 'id');
        $duplicates = 0;
        foreach ($local['legacy_sas_import_rows'] ?? [] as $entry) {
            if (isset($tableIds[$entry['import_table_id']])) {
                $table = $tableIds[$entry['import_table_id']];
                $position = $entry['source_row_number'];
                $duplicates += (int) isset($rows[$table][$position]);
                $rows[$table][$position] = $entry;
            }
        }
        $valid = $invalid = $tableDiffs = 0;
        foreach ($schema as $table => $definition) {
            $source = $sas[$table] ?? [];
            $entry = $tables[$table] ?? [];
            if (($entry['status'] ?? null) !== 'completed'
                || (int) ($entry['expected_row_count'] ?? -1) !== count($source)
                || (int) ($entry['archived_row_count'] ?? -1) !== count($source)
                || count($rows[$table] ?? []) !== count($source)
                || ($entry['source_create_statement'] ?? null) !== implode(";\n", $definition['ddl']).';') {
                $tableDiffs++;
            }
            foreach ($source as $index => $row) {
                $archived = $rows[$table][$index + 1] ?? [];
                try {
                    $content = Crypt::decryptString($archived['row_payload'] ?? '');
                    $matches = (int) $archived['payload_encrypted'] === 1
                        && hash_equals($archived['row_hmac'], hash_hmac('sha256', $content, (string) config('app.key')))
                        && $content === json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                } catch (Throwable) {
                    $matches = false;
                }
                $matches ? $valid++ : $invalid++;
            }
        }
        echo "Archivo: {$valid} filas idénticas, {$invalid} con error, {$tableDiffs} tablas con diferencias, {$duplicates} posiciones repetidas.", PHP_EOL;
        return $invalid + $tableDiffs + $duplicates === 0 && count($tables) === count($schema)
            && (int) $batch['expected_table_count'] === count($schema) && (int) $batch['archived_row_count'] === $valid
            && (int) $batch['expected_row_count'] === $valid && $batch['status'] === 'completed';
    }

    private function compararFila(string $table, array $source, array $target, array $types, array $keys, array &$stats, array &$fields): void
    {
        $different = false;
        $timestamps = false;
        $polymorphic = [];
        if ($table === 'audit_logs' && isset($source['auditable_id'])) {
            $model = self::MODELOS[$source['auditable_type']] ?? null;
            $oldId = $source['auditable_id'];
            if ($model !== null && !isset($this->indicesOrigen[$model][$oldId])) {
                $metadata = json_decode($source['metadata'] ?? '{}', true, flags: JSON_THROW_ON_ERROR) ?? [];
                $metadata['_sas_auditable'] = ['type' => $source['auditable_type'], 'id' => $oldId];
                $polymorphic = ['metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'auditable_type' => null, 'auditable_id' => null];
            } elseif ($model !== null) {
                $keys['auditable_id'] = $model;
            } else {
                $stats['FK incorrectas']++;
            }
        }
        foreach ($polymorphic + $source as $field => $value) {
            if ($field === 'id' || ($table === 'users' && in_array($field, ['password', 'plain_password', 'remember_token'], true))) {
                continue;
            }
            $actual = $target[$field] ?? null;
            if (in_array($field, ['created_at', 'updated_at'], true)) {
                $timestamps = $timestamps || $value !== $actual;
                continue;
            }
            if ($table === 'users' && $field === 'username' && $value === null && $actual === $target['email']) {
                continue;
            }
            if (isset($keys[$field]) && ($value !== null || $actual !== null)) {
                $expectedId = $this->mapas[$keys[$field]][$value ?? ''] ?? null;
                $same = $expectedId !== null && (string) $expectedId === (string) $actual
                    && isset($this->indicesDestino[$keys[$field]][$actual]);
                $stats[$same ? 'FK verificadas' : 'FK incorrectas']++;
            } elseif ($table === 'security_cameras' && $field === 'stream_url' && $value !== null && $actual !== null) {
                try {
                    $same = $this->urlOrigen($value) === Crypt::decryptString($actual);
                } catch (Throwable) {
                    $stats['cámara sin verificar']++;
                    continue;
                }
            } else {
                $same = $this->valorIgual($value, $actual, $types[$field] ?? '');
            }
            if (!$same) {
                $different = true;
                $fields[$field] = ($fields[$field] ?? 0) + 1;
            }
        }
        $stats['fechas técnicas distintas'] += (int) $timestamps;
        $stats['filas distintas'] += (int) $different;
    }

    private function urlOrigen(string $value): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $value)) {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (Throwable $error) {
            return $this->cifradoSas?->decryptString($value) ?? throw $error;
        }
    }

    private function valorIgual(?string $expected, ?string $actual, string $type): bool
    {
        if ($expected === $actual || $expected === null || $actual === null) {
            return $expected === $actual;
        }
        if (preg_match('/^json\b/i', $type)) {
            // MySQL puede cambiar el orden de las claves de un objeto al exportar JSON.
            return $this->jsonNormalizado(json_decode($expected, false, flags: JSON_THROW_ON_ERROR))
                === $this->jsonNormalizado(json_decode($actual, false, flags: JSON_THROW_ON_ERROR));
        }
        if (preg_match('/^(?:decimal|bigint|mediumint|smallint|tinyint|int|numeric)\b/i', $type)) {
            return $this->decimalNormalizado($expected) === $this->decimalNormalizado($actual);
        }
        return false;
    }

    private function jsonNormalizado(mixed $value): string
    {
        if (is_object($value)) {
            $properties = get_object_vars($value);
            ksort($properties);
            return '{'.implode(',', array_map(fn ($k, $v) => json_encode((string) $k, JSON_THROW_ON_ERROR).':'.$this->jsonNormalizado($v),
                array_keys($properties), array_values($properties))).'}';
        }
        if (is_array($value)) {
            return '['.implode(',', array_map($this->jsonNormalizado(...), $value)).']';
        }
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function decimalNormalizado(string $value): string
    {
        if (!preg_match('/^([+-]?)([0-9]+)(?:\.([0-9]+))?$/', $value, $match)) {
            return $value;
        }
        $base = ltrim($match[2], '0') ?: '0';
        $fraction = rtrim($match[3] ?? '', '0');
        return ($match[1] === '-' && ($base !== '0' || $fraction !== '') ? '-' : '')
            .$base.($fraction !== '' ? '.'.$fraction : '');
    }
}

if ($argc < 3 || $argc > 4 || !is_file($argv[1]) || !is_file($argv[2]) || (isset($argv[3]) && !is_file($argv[3]))) {
    fwrite(STDERR, "Uso: php comparar-exports-sas.php SAS.sql Farmasoma.sql [RUTA_ENV_SAS]\n");
    exit(1);
}

try {
    $project = 'C:/laragon/www/farmasoma_laravel';
    require $project.'/vendor/autoload.php';
    $app = require $project.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    exit((new ComparacionSas())->ejecutar($argv[1], $argv[2], $argv[3] ?? null));
} catch (Throwable $error) {
    fwrite(STDERR, ($error::class === RuntimeException::class ? $error->getMessage() : $error::class).PHP_EOL);
    exit(1);
}
