<?php

// Ejecutar con PHP. El ensayo es el modo predeterminado.
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class ImportacionSas
{
    private const SOLO_ARCHIVO = [
        'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches',
        'migrations', 'password_reset_tokens', 'sessions',
    ];

    private array $ids = [];
    private array $resumen = [];
    private array $temporales = [];
    private array $sourceIds = [];
    private ?\Illuminate\Encryption\Encrypter $sasEncryption = null;
    private string $tabla = '';
    private ?int $fila = null;

    public function ejecutar(int $lote, bool $aplicar, array $scope, ?string $sasEnv, bool $diferirCamara): void
    {
        $db = DB::connection();
        $host = $db->getConfig('host');
        if (!app()->environment('local') || $db->getDriverName() !== 'mysql'
            || !in_array($host, ['127.0.0.1', '::1', 'localhost'], true)
            || $db->getDatabaseName() !== 'farmasoma_laravel') {
            throw new RuntimeException('Se requiere la base MySQL local farmasoma_laravel.');
        }
        $port = (int) $db->getConfig('port');
        $address = $host === '::1' ? '[::1]' : $host;
        $socket = @stream_socket_client("tcp://{$address}:{$port}", $errno, $errstr, 3);
        if ($socket === false) {
            throw new RuntimeException("MySQL local no es accesible en {$address}:{$port} desde esta terminal.");
        }
        fclose($socket);

        $lock = 'farmasoma_laravel.importar_sas';
        if ((int) $db->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->acquired !== 1) {
            throw new RuntimeException('Ya hay una importación SAS en curso.');
        }

        $db->disableQueryLog();
        $timeZone = null;
        try {
            // El dump de SAS contiene TIMESTAMP exportados en UTC.
            $timeZone = $db->selectOne('SELECT @@session.time_zone AS tz', [], false)->tz;
            $db->statement("SET SESSION time_zone = '+00:00'");
            $db->beginTransaction();
            $batch = $db->table('legacy_sas_import_batches')->where('id', $lote)->lockForUpdate()->first();
            if (!$batch || $batch->status !== 'completed' || $batch->source_system !== 'sasordenesdecompra') {
                throw new RuntimeException('El lote SAS debe existir y estar completado.');
            }
            $meta = json_decode($batch->metadata ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $previous = $meta['operational_import'] ?? [];
            if ($previous['complete'] ?? false) {
                echo "El lote {$lote} ya tiene una carga operativa registrada.", PHP_EOL;
                return;
            }
            echo 'Lote ', $lote, ' | SHA-256 ', $batch->source_dump_sha256, PHP_EOL;
            [$rows, $references] = $this->leerLote($lote, $batch);
            $allRows = $rows;
            if ($diferirCamara && isset($rows['security_cameras'])) {
                foreach ($rows as $name => $records) {
                    foreach (array_keys($references[$name] ?? [], 'security_cameras', true) as $column) {
                        if (array_filter($records, fn (array $row) => isset($row[$column]))) {
                            throw new RuntimeException("La tabla {$name} depende de cámaras y requiere cargarla en el mismo ensayo.");
                        }
                    }
                }
                unset($rows['security_cameras']);
                echo "Cámaras diferidas. La carga integral quedará pendiente.\n";
            }
            $partial = $scope !== [];
            if ($partial) {
                for ($i = 0; $i < count($scope); $i++) {
                    foreach ($references[$scope[$i]] ?? [] as $dependency) {
                        if (!in_array($dependency, $scope, true)) {
                            $scope[] = $dependency;
                        }
                    }
                }
                $rows = array_intersect_key($rows, array_flip($scope));
            }
            $this->sourceIds = array_map(fn (array $records) => array_fill_keys(array_keys($records), true), $rows);
            $this->ids = $previous['id_map'] ?? [];
            $this->validarMapasPrevios($allRows);
            $rows = array_diff_key($rows, $this->ids);
            if ($rows === []) {
                echo "Las tablas del alcance solicitado ya se cargaron o están vacías.", PHP_EOL;
            }
            if ($sasEnv !== null && isset($rows['security_cameras'])) {
                $this->sasEncryption = $this->encryptionFromEnv($sasEnv);
            }
            $this->validarDestino($rows, $references);

            while ($rows !== []) {
                $procesadas = count($rows);
                foreach ($rows as $table => $sourceRows) {
                    if (array_intersect($references[$table] ?? [], array_keys($rows))) {
                        continue;
                    }
                    $this->procesarTabla($table, $sourceRows, $references[$table] ?? [], $aplicar);
                    unset($rows[$table]);
                }
                if ($procesadas === count($rows)) {
                    throw new RuntimeException('Hay dependencias cíclicas entre: '.implode(', ', array_keys($rows)));
                }
            }

            if ($aplicar) {
                $meta['operational_import'] = [
                    'complete' => count(array_diff_key($allRows, $this->ids)) === 0,
                    'completed_at' => now()->toIso8601String(),
                    'tables' => $this->resumen + ($previous['tables'] ?? []),
                    'id_map' => $this->ids,
                ];
                $db->table('legacy_sas_import_batches')->where('id', $lote)
                    ->update(['metadata' => json_encode($meta, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
                $db->commit();
            }
            $this->imprimirResumen();
            echo $aplicar ? "Carga operativa confirmada.\n" : "Ensayo completo en tablas temporales.\n";
        } finally {
            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }
            foreach ($this->temporales as $temporary) {
                $db->statement('DROP TEMPORARY TABLE IF EXISTS '.$this->identificador($temporary));
            }
            if ($timeZone !== null) {
                $db->statement('SET SESSION time_zone = ?', [$timeZone]);
            }
            $db->selectOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function validarMapasPrevios(array $allRows): void
    {
        foreach ($this->ids as $table => $map) {
            $this->tabla = $table;
            if (!isset($allRows[$table]) || !is_array($map)
                || array_diff_key($allRows[$table], $map) !== [] || array_diff_key($map, $allRows[$table]) !== []
                || count(array_unique($map)) !== count($map)) {
                throw new RuntimeException('El mapa previo de IDs no cubre exactamente las filas de SAS.');
            }
            $targetCount = 0;
            foreach (array_chunk(array_values($map), 500) as $targetIds) {
                $targetCount += DB::table($table)->whereIn('id', $targetIds)->count();
            }
            if ($targetCount !== count($map)) {
                throw new RuntimeException('El mapa previo contiene IDs que ya no existen en Farmasoma.');
            }
        }
    }

    private function leerLote(int $lote, object $batch): array
    {
        $tables = DB::table('legacy_sas_import_tables')->where('batch_id', $lote)->get();
        if ($tables->count() !== (int) $batch->expected_table_count) {
            throw new RuntimeException('El número de tablas no coincide con el lote.');
        }
        $source = $references = [];
        $total = 0;
        foreach ($tables as $table) {
            $name = $this->tabla = $table->source_table_name;
            $this->identificador($name);
            $count = DB::table('legacy_sas_import_rows')->where('import_table_id', $table->id)->count();
            if ($table->status !== 'completed' || $count !== (int) $table->expected_row_count
                || $count !== (int) $table->archived_row_count) {
                throw new RuntimeException('El conteo archivado no coincide.');
            }
            $total += $count;
            if (in_array($name, self::SOLO_ARCHIVO, true) || $count === 0) {
                if ($count > 0) {
                    echo "Solo archivo: {$name} ({$count})", PHP_EOL;
                }
                continue;
            }
            preg_match_all('/FOREIGN KEY\s*\(`(\w+)`\)\s+REFERENCES\s+`(\w+)`\s*\(`id`\)/i',
                (string) $table->source_create_statement, $keys, PREG_SET_ORDER);
            foreach ($keys as [, $column, $target]) {
                $references[$name][$column] = $target;
            }
            foreach (DB::table('legacy_sas_import_rows')->where('import_table_id', $table->id)
                ->orderBy('source_row_number')->cursor() as $entry) {
                $this->fila = (int) $entry->source_row_number;
                if (!(bool) $entry->payload_encrypted) {
                    throw new RuntimeException('Se requiere el archivo cifrado.');
                }
                $json = Crypt::decryptString($entry->row_payload);
                if (!hash_equals($entry->row_hmac, hash_hmac('sha256', $json, (string) config('app.key')))) {
                    throw new RuntimeException('La verificación de integridad de la fila falló.');
                }
                $row = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
                $id = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false || isset($source[$name][$id])) {
                    throw new RuntimeException('ID de origen ausente, inválido o repetido.');
                }
                $source[$name][$id] = $row;
                if ($name === 'audit_logs' && isset($row['auditable_id'])) {
                    $references[$name]['@'.$this->modeloAuditado($row)] = $this->modeloAuditado($row);
                }
            }
            $this->fila = null;
        }
        if ($total !== (int) $batch->expected_row_count || $total !== (int) $batch->archived_row_count) {
            throw new RuntimeException('El total archivado no coincide.');
        }
        return [$source, $references];
    }

    private function validarDestino(array $rows, array &$references): void
    {
        $schema = DB::getSchemaBuilder();
        $engines = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->pluck('ENGINE', 'TABLE_NAME');
        $triggerTables = DB::table('information_schema.TRIGGERS')
            ->where('TRIGGER_SCHEMA', DB::connection()->getDatabaseName())
            ->pluck('EVENT_OBJECT_TABLE')->all();
        foreach (array_keys($rows) as $table) {
            $this->tabla = $table;
            if (strcasecmp($engines[$table] ?? '', 'InnoDB') !== 0 || in_array($table, $triggerTables, true)) {
                throw new RuntimeException('Se requiere una tabla de destino InnoDB sin disparadores.');
            }
            foreach ($schema->getForeignKeys($table) as $key) {
                if (count($key['columns']) !== 1 || $key['foreign_columns'] !== ['id']
                    || !in_array($key['foreign_schema'], [null, DB::connection()->getDatabaseName()], true)) {
                    throw new RuntimeException('La relación de destino requiere un mapeo explícito.');
                }
                $column = $key['columns'][0];
                $target = $key['foreign_table'];
                if (($references[$table][$column] ?? $target) !== $target) {
                    throw new RuntimeException("Destino distinto para la relación {$column}.");
                }
                $references[$table][$column] = $target;
            }
        }
    }

    private function procesarTabla(string $table, array $sourceRows, array $keys, bool $aplicar): void
    {
        $this->tabla = $table;
        $schema = DB::getSchemaBuilder();
        $columns = array_column($schema->getColumns($table), null, 'name');
        $unique = array_filter($schema->getIndexes($table), fn ($index) => $index['unique'] && !$index['primary']);
        $destination = $table;
        $existingCount = DB::table($table)->count();
        if (!$aplicar) {
            $destination = 'sas_ensayo_'.$table;
            $this->temporales[] = $destination;
            $shadow = $this->identificador($destination);
            $real = $this->identificador($table);
            DB::statement("CREATE TEMPORARY TABLE {$shadow} LIKE {$real}");
            DB::statement("INSERT INTO {$shadow} SELECT * FROM {$real}");
        }
        $nextId = max((int) DB::table($destination)->max('id'), max(array_keys($sourceRows)));
        $stats = ['origen' => count($sourceRows), 'destino inicial' => $existingCount,
            'nuevas' => 0, 'coinciden' => 0, 'ids reasignados' => 0];
        if ($table === 'users') {
            $stats['claves a restablecer'] = 0;
        }
        foreach ($sourceRows as $id => $row) {
            $this->fila = $id;
            $exposed = $table === 'users' && !empty($row['plain_password']);
            if ($table === 'users') {
                unset($row['plain_password']);
                $row['remember_token'] = null;
            }
            foreach ($row as $column => $value) {
                if (!isset($columns[$column])) {
                    if ($value !== null) {
                        throw new RuntimeException("Columna SAS con datos y sin equivalente: {$column}.");
                    }
                    unset($row[$column]);
                }
            }
            foreach ($keys as $column => $target) {
                if (isset($row[$column])) {
                    $row[$column] = $this->idRelacionado($target, $row[$column], $column);
                }
            }
            if ($table === 'audit_logs' && isset($row['auditable_id'])) {
                $model = $this->modeloAuditado($row);
                if (!isset($this->sourceIds[$model][$row['auditable_id']]) && !isset($this->ids[$model][$row['auditable_id']])) {
                    $auditMeta = json_decode($row['metadata'] ?? '{}', true, flags: JSON_THROW_ON_ERROR) ?? [];
                    if (array_key_exists('_sas_auditable', $auditMeta)) {
                        throw new RuntimeException('La auditoría ya tiene metadatos SAS con la misma clave.');
                    }
                    $auditMeta['_sas_auditable'] = ['type' => $row['auditable_type'], 'id' => $row['auditable_id']];
                    $row['metadata'] = json_encode($auditMeta, JSON_THROW_ON_ERROR);
                    $row['auditable_type'] = $row['auditable_id'] = null;
                    $stats['auditorías con registro eliminado'] = ($stats['auditorías con registro eliminado'] ?? 0) + 1;
                } else {
                    $row['auditable_id'] = $this->idRelacionado($model, $row['auditable_id'], 'auditable_id');
                }
            }
            $camera = $table === 'security_cameras' && isset($row['stream_url']);
            if ($camera) {
                $row['stream_url'] = $this->urlCamara($row['stream_url']);
            }

            $matches = [];
            $matchedIndexes = [];
            foreach ($unique as $index) {
                $query = DB::table($destination);
                foreach ($index['columns'] as $column) {
                    if (!isset($row[$column])) {
                        continue 2;
                    }
                    $query->where($column, $row[$column]);
                }
                $match = $query->first();
                if ($match !== null) {
                    $matches[$match->id] = $match;
                    $matchedIndexes[] = implode('+', $index['columns']);
                }
            }
            $sameId = DB::table($destination)->where('id', $id)->first();
            if ($matches === [] && $sameId && $this->equivale($columns, $row, $sameId, $camera)) {
                $matches[$id] = $sameId;
            }
            if (count($matches) > 1) {
                throw new RuntimeException('Las claves únicas coinciden con filas diferentes: '.implode(', ', $matchedIndexes).'.');
            }
            $match = reset($matches);
            if ($match) {
                $compatible = $table === 'users'
                    ? $this->usuarioCompatible($row, $match)
                    : $this->equivale($columns, $row, $match, $camera);
                if (!$compatible || in_array((int) $match->id, $this->ids[$table] ?? [], true)) {
                    $keysFound = implode(', ', $matchedIndexes ?: ['id']);
                    throw new RuntimeException("Conflicto de duplicidad en {$keysFound} con el ID local {$match->id}.");
                }
                if ($exposed && hash_equals($match->password, $row['password'])) {
                    throw new RuntimeException('La cuenta local conserva un hash de una contraseña expuesta en SAS. Restablécela antes de importar.');
                }
                $newId = (int) $match->id;
                $stats['coinciden']++;
            } else {
                $newId = $sameId ? ++$nextId : $id;
                $row['id'] = $newId;
                if ($exposed) {
                    $row['password'] = Hash::make(bin2hex(random_bytes(32)));
                    $stats['claves a restablecer']++;
                }
                if ($camera) {
                    $row['stream_url'] = Crypt::encryptString($row['stream_url']);
                }
                DB::table($destination)->insert($row);
                $stats['nuevas']++;
            }
            $this->ids[$table][$id] = $newId;
            if ($id !== $newId) {
                $stats['ids reasignados']++;
            }
        }
        $this->fila = null;
        $stats['destino final'] = DB::table($destination)->count();
        if ($stats['destino final'] !== $existingCount + $stats['nuevas']
            || count($this->ids[$table]) !== count($sourceRows)) {
            throw new RuntimeException('No se pudo conciliar el conteo final de la tabla.');
        }
        $this->resumen[$table] = $stats;
    }

    private function usuarioCompatible(array $row, object $existing): bool
    {
        return strcasecmp($row['email'], $existing->email) === 0
            && $row['role'] === $existing->role
            && (int) $row['active'] === (int) $existing->active
            && (!isset($row['username']) || strcasecmp($row['username'], (string) $existing->username) === 0)
            && ($row['buyer_subrole'] ?? null) === ($existing->buyer_subrole ?? null)
            && $this->valorJson($row['companies'] ?? null) === $this->valorJson($existing->companies ?? null)
            && $this->valorJson($row['menu_permissions'] ?? null) === $this->valorJson($existing->menu_permissions ?? null);
    }

    private function valorJson(?string $value): mixed
    {
        return $value === null ? null : json_decode($value, true, flags: JSON_THROW_ON_ERROR);
    }

    private function equivale(array $columns, array $row, object $existing, bool $camera): bool
    {
        foreach ($row as $column => $value) {
            if (in_array($column, ['id', 'created_at', 'updated_at'], true)) {
                continue;
            }
            $other = $existing->{$column};
            if ($camera && $column === 'stream_url') {
                $other = $this->urlCamara($other);
            }
            if ($columns[$column]['type_name'] === 'json') {
                if ($this->valorJson($value) != $this->valorJson($other)
                    || ($value === null) !== ($other === null)) {
                    return false;
                }
            } elseif (($value === null) !== ($other === null) || (string) $value !== (string) $other) {
                return false;
            }
        }
        return true;
    }

    private function urlCamara(string $value): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $value)) {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            if ($this->sasEncryption !== null) {
                try {
                    return $this->sasEncryption->decryptString($value);
                } catch (Throwable) {
                    throw new RuntimeException('No se pudo descifrar la URL de cámara con la clave de SAS.');
                }
            }
            throw new RuntimeException('Para descifrar la URL de cámara, indica --sas-env con la ruta a una copia local del .env de SAS.');
        }
    }

    private function encryptionFromEnv(string $path): \Illuminate\Encryption\Encrypter
    {
        if (!is_readable($path)) {
            throw new RuntimeException('El archivo de configuración SAS no es legible.');
        }
        $config = \Dotenv\Dotenv::parse((string) file_get_contents($path));
        $key = $config['APP_KEY'] ?? '';
        $key = str_starts_with($key, 'base64:') ? (base64_decode(substr($key, 7), true) ?: '') : $key;
        if ($key === '') {
            throw new RuntimeException('Falta la clave de SAS en el archivo de configuración indicado.');
        }
        return new \Illuminate\Encryption\Encrypter($key, $config['APP_CIPHER'] ?? 'AES-256-CBC');
    }

    private function modeloAuditado(array $row): string
    {
        return match ($row['auditable_type'] ?? null) {
            'App\\Models\\Company' => 'companies',
            'App\\Models\\OccasionalServiceEntry' => 'occasional_service_entries',
            'App\\Models\\OccasionalServicePayment' => 'occasional_service_payments',
            'App\\Models\\Provider' => 'providers',
            'App\\Models\\PurchaseOrder' => 'purchase_orders',
            'App\\Models\\RecurringService' => 'recurring_services',
            'App\\Models\\User' => 'users',
            default => throw new RuntimeException('Tipo de registro auditado sin mapeo.'),
        };
    }

    private function idRelacionado(string $target, mixed $id, string $column): int
    {
        return $this->ids[$target][$id]
            ?? throw new RuntimeException("Referencia SAS sin destino: {$column} → {$target} (ID {$id}).");
    }

    private function identificador(string $name): string
    {
        if (!preg_match('/^[a-z0-9_]+$/D', $name)) {
            throw new RuntimeException('Identificador SQL no admitido.');
        }
        return '`'.$name.'`';
    }

    public function imprimirResumen(): void
    {
        $nuevas = $coinciden = 0;
        foreach ($this->resumen as $table => $stats) {
            $nuevas += $stats['nuevas'];
            $coinciden += $stats['coinciden'];
            echo $table;
            foreach ($stats as $label => $count) {
                echo " | {$label} {$count}";
            }
            echo PHP_EOL;
        }
        if ($this->resumen !== []) {
            echo "Total del alcance: {$nuevas} filas nuevas, {$coinciden} filas existentes conciliadas.", PHP_EOL;
        }
    }

    public function ubicacion(): string
    {
        return "{$this->tabla}".($this->fila === null ? '' : " / fila o ID {$this->fila}");
    }
}

$options = getopt('', ['project:', 'batch:', 'dry-run', 'apply', 'compras', 'op-obra', 'sas-env:', 'diferir-camara'], $rest);
$path = $options['project'] ?? 'C:\laragon\www\farmasoma_laravel';
$batch = filter_var($options['batch'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$sasEnv = $options['sas-env'] ?? null;
$diferirCamara = isset($options['diferir-camara']);
if (!is_string($path) || ($sasEnv !== null && !is_string($sasEnv))
    || $batch === false || $rest !== $argc || (isset($options['apply']) && isset($options['dry-run']))
    || ($diferirCamara && (isset($options['compras']) || isset($options['op-obra']) || $sasEnv !== null))
    || !is_file($path.'/bootstrap/app.php') || !is_file($path.'/vendor/autoload.php')) {
    fwrite(STDERR, "Uso: php importar-sas-farmasoma.php [--project=RUTA] [--batch=1] [--compras] [--op-obra] [--sas-env=RUTA | --diferir-camara] [--dry-run | --apply]\n");
    exit(2);
}

$importer = new ImportacionSas();
$scope = [];
if (isset($options['compras'])) {
    $scope = ['users', 'purchase_orders', 'purchase_order_items', 'purchase_order_payments',
        'purchase_order_receipts', 'purchase_order_receipt_items'];
}
if (isset($options['op-obra'])) {
    array_push($scope, 'construction_payment_orders', 'construction_payment_progress_photos');
}
try {
    chdir($path);
    require $path.'/vendor/autoload.php';
    $app = require $path.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $importer->ejecutar($batch, isset($options['apply']), $scope, $sasEnv, $diferirCamara);
} catch (QueryException $error) {
    $importer->imprimirResumen();
    fwrite(STDERR, 'Error SQL '.$error->getCode().' (código MySQL '.($error->errorInfo[1] ?? '?').') en '.$importer->ubicacion().PHP_EOL);
    exit(1);
} catch (Throwable $error) {
    $importer->imprimirResumen();
    $message = $error::class === RuntimeException::class ? $error->getMessage() : $error::class;
    fwrite(STDERR, $message.' '.$importer->ubicacion().PHP_EOL);
    exit(1);
}
