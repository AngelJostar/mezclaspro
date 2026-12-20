<?php

declare(strict_types=1);

/**
 * Copia solo los archivos de storage/app referenciados por el dump SAS.
 * Uso: php integrar-adjuntos-sas.php DUMP.sql storage.zip [--apply]
 */

final class AdjuntosSas
{
    private string $project;
    private ZipArchive $zip;

    public function __construct(string $project, string $archive)
    {
        $root = realpath($project);
        if ($root === false || !is_file($root.'/artisan') || !is_dir($root.'/storage/app')) {
            throw new RuntimeException('No se encontró el proyecto local Farmasoma.');
        }
        $this->project = str_replace('\\', '/', $root);
        require $root.'/vendor/autoload.php';

        $this->zip = new ZipArchive();
        if ($this->zip->open($archive, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('No se pudo abrir el ZIP como archivo de solo lectura.');
        }
    }

    public function run(string $dump, bool $apply): void
    {
        try {
            $entries = $this->indexStorage();
            $paths = $this->references($dump);
            $copy = [];
            $existing = $missing = $conflicts = 0;
            $missingByDirectory = [];
            foreach ($paths as $relative => $candidates) {
                $candidateEntries = array_intersect($candidates, array_keys($entries));
                $existingFiles = array_filter($candidates, fn (string $p) => is_file($this->project.'/'.$p));
                if ($candidateEntries === []) {
                    if ($existingFiles !== []) {
                        $existing++;
                    } else {
                        $missing++;
                        $directory = explode('/', $relative, 2)[0];
                        $missingByDirectory[$directory] = ($missingByDirectory[$directory] ?? 0) + 1;
                    }
                    continue;
                }

                $archivePath = reset($candidateEntries);
                $stats = $this->fingerprint($entries[$archivePath]);
                foreach ($candidateEntries as $candidateEntry) {
                    if ($candidateEntry !== $archivePath && $stats !== $this->fingerprint($entries[$candidateEntry])) {
                        $conflicts++;
                        continue 2;
                    }
                }
                foreach ($existingFiles as $current) {
                    if (hash_file('sha256', $this->project.'/'.$current) !== $stats['sha256']) {
                        $conflicts++;
                        continue 2;
                    }
                }
                if ($existingFiles !== []) {
                    $existing++;
                    continue;
                }

                $copy[$archivePath] = $stats + ['index' => $entries[$archivePath]];
            }

            echo 'Rutas en el SQL: ', count($paths), PHP_EOL;
            echo 'Ya presentes en Farmasoma: ', $existing, PHP_EOL;
            echo 'Por copiar del ZIP: ', count($copy), PHP_EOL;
            echo 'Sin archivo disponible: ', $missing, PHP_EOL;
            foreach ($missingByDirectory as $directory => $count) {
                echo "  {$directory}: {$count}", PHP_EOL;
            }
            echo 'Conflictos de contenido: ', $conflicts, PHP_EOL;
            if ($conflicts > 0) {
                throw new RuntimeException('Hay rutas con contenido distinto. Revisa los conflictos antes de copiar.');
            }
            if (!$apply) {
                echo 'Ensayo de adjuntos terminado.', PHP_EOL;
                return;
            }

            foreach ($copy as $path => $stats) {
                $this->copyFile($path, $stats);
            }
            echo 'Archivos copiados y verificados con SHA-256: ', count($copy), PHP_EOL;
        } finally {
            $this->zip->close();
        }
    }

    private function indexStorage(): array
    {
        $entries = [];
        for ($index = 0; $index < $this->zip->numFiles; $index++) {
            $name = str_replace('\\', '/', (string) $this->zip->getNameIndex($index));
            if (!str_starts_with($name, 'storage/app/') || str_ends_with($name, '/')) {
                continue;
            }
            $this->assertSafePath($name);
            if (isset($entries[$name])) {
                throw new RuntimeException('El ZIP contiene rutas repetidas en storage/app.');
            }
            $entries[$name] = $index;
        }
        return $entries;
    }

    private function references(string $dump): array
    {
        $reader = new \App\Console\Commands\ArchiveSasDump();
        $schema = (new ReflectionMethod($reader, 'scanSourceSchema'))->invoke($reader, $dump);
        $statements = new ReflectionMethod($reader, 'statements');
        $tuples = new ReflectionMethod($reader, 'parseValueTuples');
        $paths = [];
        foreach ($statements->invoke($reader, $dump) as $statement) {
            if (!preg_match('/^INSERT\s+INTO\s+`([^`]+)`\s*(?:\((.*?)\))?\s+VALUES\s*(.+)$/is', $statement, $match)) {
                continue;
            }
            $table = $match[1];
            preg_match_all('/`([^`]+)`/', $match[2], $columns);
            $names = $columns[1] ?: array_column($schema[$table]['columns'], 'name');
            $indexes = array_filter($names, fn (string $name) => preg_match('/(^|_)path$/i', $name) && $name !== 'recorder_path');
            if ($indexes === []) {
                continue;
            }
            foreach ($tuples->invoke($reader, $match[3], $table) as $values) {
                foreach (array_keys($indexes) as $index) {
                    $value = $values[$index] ?? null;
                    if (!is_string($value) || $value === '') {
                        continue;
                    }
                    $normalized = ltrim(str_replace('\\', '/', $value), '/');
                    $relative = preg_replace('#^(storage/app/public|storage/app/private|storage/app|public/storage|storage|app/public|app/private|app|public)/#', '', $normalized);
                    $this->assertSafePath($relative);
                    $candidates = [
                        "storage/app/private/{$relative}", "storage/app/{$relative}", "storage/app/public/{$relative}",
                        "storage/app/private/{$normalized}", "storage/app/{$normalized}", "storage/app/public/{$normalized}",
                        "public/storage/{$relative}", "public/{$relative}", "public/{$normalized}",
                    ];
                    $paths[$relative] = array_unique(array_merge($paths[$relative] ?? [], $candidates));
                }
            }
        }
        return $paths;
    }

    private function assertSafePath(string $path): void
    {
        foreach (explode('/', $path) as $component) {
            if ($component === '' || preg_match('/[<>:"|?*\x00-\x1f]|[. ]$/', $component)
                || preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $component)) {
                throw new RuntimeException('Se encontró una ruta de archivo que no se puede procesar de forma segura.');
            }
        }
    }

    private function fingerprint(int $index): array
    {
        $stat = $this->zip->statIndex($index);
        $stream = $this->zip->getStreamIndex($index);
        if ($stat === false || $stream === false) {
            throw new RuntimeException('No se pudo leer un adjunto del ZIP.');
        }
        $sha = hash_init('sha256');
        $crc = hash_init('crc32b');
        $size = 0;
        try {
            while (!feof($stream)) {
                $bytes = fread($stream, 1024 * 1024);
                if ($bytes === false || ($bytes === '' && !feof($stream))) {
                    throw new RuntimeException('Error de lectura al verificar un adjunto del ZIP.');
                }
                hash_update($sha, $bytes);
                hash_update($crc, $bytes);
                $size += strlen($bytes);
            }
        } finally {
            fclose($stream);
        }
        if ($size !== $stat['size'] || hash_final($crc) !== sprintf('%08x', $stat['crc'])) {
            throw new RuntimeException('El tamaño o CRC de un adjunto no coincide con el ZIP.');
        }
        return ['size' => $size, 'sha256' => hash_final($sha)];
    }

    private function copyFile(string $path, array $stats): void
    {
        $destination = $this->project.'/'.$path;
        $directory = dirname($destination);
        $parent = $directory;
        while (!is_dir($parent)) {
            $parent = dirname($parent);
        }
        $this->assertInsideStorage($parent);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo crear una carpeta de adjuntos en Farmasoma.');
        }
        $this->assertInsideStorage($directory);

        $source = $this->zip->getStreamIndex($stats['index']);
        if ($source === false) {
            throw new RuntimeException('No se pudo abrir un adjunto del ZIP.');
        }
        $output = @fopen($destination, 'xb');
        if ($output === false) {
            fclose($source);
            throw new RuntimeException('No se pudo crear un adjunto nuevo en Farmasoma. Verifica permisos o si el archivo ya existe.');
        }
        $verified = false;
        try {
            $copied = stream_copy_to_stream($source, $output);
            $closed = fclose($output);
            $verified = $closed && $copied === $stats['size']
                && hash_file('sha256', $destination) === $stats['sha256'];
            if (!$verified) {
                throw new RuntimeException('La copia de un adjunto no pasó la verificación SHA-256.');
            }
        } finally {
            fclose($source);
            if (is_resource($output)) {
                fclose($output);
            }
            if (!$verified) {
                unlink($destination);
            }
        }
    }

    private function assertInsideStorage(string $directory): void
    {
        $real = realpath($directory);
        $root = strtolower($this->project.'/storage/app');
        $parent = $real === false ? '' : strtolower(str_replace('\\', '/', $real));
        if ($parent !== $root && !str_starts_with($parent, $root.'/')) {
            throw new RuntimeException('Una carpeta de destino se resuelve fuera de storage/app.');
        }
    }
}

if ($argc < 3 || $argc > 4 || ($argc === 4 && $argv[3] !== '--apply') || !is_file($argv[1]) || !is_file($argv[2])) {
    fwrite(STDERR, "Uso: php integrar-adjuntos-sas.php DUMP.sql storage.zip [--apply]\n");
    exit(2);
}

try {
    $sync = new AdjuntosSas('C:/laragon/www/farmasoma_laravel', $argv[2]);
    $sync->run($argv[1], $argc === 4);
} catch (Throwable $error) {
    fwrite(STDERR, ($error::class === RuntimeException::class ? $error->getMessage() : $error::class).PHP_EOL);
    exit(1);
}
