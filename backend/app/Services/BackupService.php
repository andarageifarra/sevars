<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BackupService
{
    public const DIRECTORY = 'backups';

    public const FILENAME_PATTERN = '/^db_sevars_asli-\d{8}-\d{6}\.sql$/';

    /**
     * Dump the application database into private storage.
     *
     * Pure-PHP implementation (no external binary): deterministic on
     * every OS and safe to run from any PHP SAPI.
     *
     * @return array{filename: string, size: int}
     *
     * @throws \RuntimeException when the dump cannot be written.
     */
    public static function create(): array
    {
        $connection = DB::connection('mysql');
        $pdo = $connection->getPdo();
        $database = $connection->getConfig('database');

        $filename = 'db_sevars_asli-'.now()->format('Ymd-His').'.sql';
        $relative = self::DIRECTORY.'/'.$filename;

        if (! Storage::exists(self::DIRECTORY)) {
            Storage::makeDirectory(self::DIRECTORY);
        }
        $absolute = Storage::path($relative);

        $handle = fopen($absolute, 'wb');
        if ($handle === false) {
            throw new \RuntimeException('Backup database gagal dibuat.');
        }

        try {
            self::write($handle, '-- SEVARS database backup');
            self::write($handle, '-- Database: '.$database);
            self::write($handle, '-- Created: '.now()->toDateTimeString());
            self::write($handle, 'SET FOREIGN_KEY_CHECKS=0;');

            $tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'')
                ->fetchAll(\PDO::FETCH_COLUMN);

            foreach ($tables as $table) {
                self::dumpTable($pdo, $handle, $table);
            }

            self::write($handle, 'SET FOREIGN_KEY_CHECKS=1;');
        } finally {
            fclose($handle);
        }

        return ['filename' => $filename, 'size' => filesize($absolute)];
    }

    /**
     * @return array<int, array{filename: string, size: int, created_at: string|null}>
     */
    public static function list(): array
    {
        if (! Storage::exists(self::DIRECTORY)) {
            return [];
        }

        $items = [];
        foreach (Storage::files(self::DIRECTORY) as $path) {
            $filename = basename($path);
            if (! preg_match(self::FILENAME_PATTERN, $filename)) {
                continue;
            }
            $items[] = [
                'filename' => $filename,
                'size' => Storage::size($path),
                'created_at' => date('c', Storage::lastModified($path)),
            ];
        }

        usort($items, fn ($a, $b) => strcmp($b['filename'], $a['filename']));

        return $items;
    }

    public static function pathFor(string $filename): ?string
    {
        // Strict allowlist: server-generated names only. No traversal.
        if (! preg_match(self::FILENAME_PATTERN, $filename)) {
            return null;
        }

        $path = self::DIRECTORY.'/'.$filename;

        return Storage::exists($path) ? Storage::path($path) : null;
    }

    public static function delete(string $filename): bool
    {
        if (! preg_match(self::FILENAME_PATTERN, $filename)) {
            return false;
        }

        $path = self::DIRECTORY.'/'.$filename;

        return Storage::exists($path) && Storage::delete($path);
    }

    private static function dumpTable(\PDO $pdo, mixed $handle, string $table): void
    {
        $safe = '`'.str_replace('`', '``', $table).'`';

        $create = $pdo->query("SHOW CREATE TABLE {$safe}")->fetch(\PDO::FETCH_ASSOC);
        self::write($handle, '');
        self::write($handle, "-- Table: {$table}");
        self::write($handle, "DROP TABLE IF EXISTS {$safe};");
        self::write($handle, $create['Create Table'].';');

        $columns = array_keys($pdo->query("SELECT * FROM {$safe} LIMIT 0")->fetch(\PDO::FETCH_ASSOC) ?: []);
        if ($columns === []) {
            $columns = array_column(
                $pdo->query("SHOW COLUMNS FROM {$safe}")->fetchAll(\PDO::FETCH_ASSOC),
                'Field'
            );
        }

        $quoted = array_map(fn ($column) => '`'.str_replace('`', '``', $column).'`', $columns);
        $prefix = "INSERT INTO {$safe} (".implode(', ', $quoted).') VALUES ';

        $batch = [];
        $rows = $pdo->query("SELECT * FROM {$safe}", \PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $values = [];
            foreach ($columns as $column) {
                $value = $row[$column] ?? null;
                $values[] = $value === null ? 'NULL' : $pdo->quote((string) $value);
            }
            $batch[] = '('.implode(', ', $values).')';

            if (count($batch) >= 200) {
                self::write($handle, $prefix.implode(', ', $batch).';');
                $batch = [];
            }
        }

        if ($batch !== []) {
            self::write($handle, $prefix.implode(', ', $batch).';');
        }
    }

    private static function write(mixed $handle, string $line): void
    {
        fwrite($handle, $line."\n");
    }
}
