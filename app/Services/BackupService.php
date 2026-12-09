<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Backups of the system (administrators: Backups page): one .zip per backup in storage/app/backups (not served on
 * the web), holding
 *   database.sql  the whole MySQL database: each table's structure and rows (written here in PHP, so it works
 *                 without the mysqldump tool); import it with `mysql <database> < database.sql`
 *   storage/      the uploaded files: storage/app/private (activities/: each activity's pictures and
 *                 attendance photos; profiles/: profile pictures) and storage/app/public
 *   backup.json   when and by whom it was made, and what it holds
 */
class BackupService
{
    /** Where the backups are kept. */
    public static function directory(): string
    {
        return storage_path('app/backups');
    }

    /** The folders of uploaded files that go in a backup (name in the zip => folder). */
    public static function storageFolders(): array
    {
        return [
            'storage/private' => storage_path('app/private'),
            'storage/public' => storage_path('app/public'),
        ];
    }

    /** Rows read (and written) at a time, so a big table does not fill the memory. */
    private const CHUNK = 500;

    /**
     * Makes a backup of the database and the uploaded files; returns its file name.
     *
     * @param  bool  $withFiles  include the uploaded files (else the database only)
     */
    public function create(?string $by = null, bool $withFiles = true): string
    {
        File::ensureDirectoryExists(self::directory());

        $name = 'saat-backup-'.now()->format('Y-m-d-His').($withFiles ? '' : '-database').'.zip';
        $zipPath = self::directory().DIRECTORY_SEPARATOR.$name;
        $sqlPath = tempnam(sys_get_temp_dir(), 'saat-sql-');

        try {
            $tables = $this->dumpDatabase($sqlPath);

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The backup file could not be created.');
            }

            $zip->addFile($sqlPath, 'database.sql');
            $files = $withFiles ? $this->addStorage($zip) : 0;
            $zip->addFromString('backup.json', json_encode([
                'app' => config('app.name'),
                'created_at' => now()->toIso8601String(),
                'created_by' => $by,
                'database' => config('database.connections.'.config('database.default').'.database'),
                'tables' => $tables,
                'files' => $files,
            ], JSON_PRETTY_PRINT));

            if (! $zip->close()) {
                throw new RuntimeException('The backup file could not be written.');
            }
        } catch (\Throwable $exception) {
            File::delete($zipPath);

            throw $exception;
        } finally {
            File::delete($sqlPath);
        }

        return $name;
    }

    /**
     * The backups, newest first: [{ name, size, created_at (Carbon), database_only }].
     *
     * @return Collection<int, array{name: string, size: int, created_at: Carbon, database_only: bool}>
     */
    public function all(): Collection
    {
        if (! File::isDirectory(self::directory())) {
            return collect();
        }

        return collect(File::files(self::directory()))
            ->filter(fn ($file) => self::validName($file->getFilename()))
            ->map(fn ($file) => [
                'name' => $file->getFilename(),
                'size' => $file->getSize(),
                'created_at' => Carbon::createFromTimestamp($file->getMTime())->timezone(config('app.timezone')),
                'database_only' => str_ends_with($file->getFilename(), '-database.zip'),
            ])
            ->sortByDesc('created_at')
            ->values();
    }

    /** The full path of a backup, or null when there is no such backup (only names this service makes). */
    public function path(string $name): ?string
    {
        $path = self::directory().DIRECTORY_SEPARATOR.$name;

        return self::validName($name) && File::isFile($path) ? $path : null;
    }

    public function delete(string $name): bool
    {
        $path = $this->path($name);

        return $path !== null && File::delete($path);
    }

    /** "saat-backup-2026-12-05-143000.zip" (or "...-database.zip"): nothing else (no paths). */
    public static function validName(string $name): bool
    {
        return (bool) preg_match('/^saat-backup-\d{4}-\d{2}-\d{2}-\d{6}(-database)?\.zip$/', $name);
    }

    /**
     * Writes the database as SQL to $path: per table, DROP + CREATE (as MySQL shows it) and the rows as INSERTs.
     * Returns how many tables.
     */
    private function dumpDatabase(string $path): int
    {
        $connection = DB::connection();
        $pdo = $connection->getPdo();
        $handle = fopen($path, 'wb');
        if (! $handle) {
            throw new RuntimeException('The database could not be written to a temporary file.');
        }

        $database = $connection->getDatabaseName();
        fwrite($handle, "-- SAAT database backup of `{$database}`, ".now()->toDateTimeString()."\n");
        fwrite($handle, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");

        $tables = collect($connection->select('SHOW FULL TABLES'))
            ->map(fn ($row) => array_values((array) $row))
            ->filter(fn (array $row) => strtoupper($row[1] ?? 'BASE TABLE') === 'BASE TABLE')
            ->map(fn (array $row) => $row[0])
            ->values();

        foreach ($tables as $table) {
            $create = (array) $connection->selectOne("SHOW CREATE TABLE `{$table}`");
            fwrite($handle, "-- {$table}\nDROP TABLE IF EXISTS `{$table}`;\n".array_values($create)[1].";\n\n");

            // every row in one read (no paging: a table without an order could skip or repeat rows), written as
            // INSERTs of CHUNK rows each
            $columns = null;
            $batch = [];
            $flush = function () use (&$batch, &$columns, $handle, $table) {
                if ($batch !== []) {
                    fwrite($handle, "INSERT INTO `{$table}` ({$columns}) VALUES\n".implode(",\n", $batch).";\n");
                    $batch = [];
                }
            };
            foreach ($connection->table($table)->cursor() as $row) {
                $row = (array) $row;
                $columns ??= '`'.implode('`, `', array_keys($row)).'`';
                $batch[] = '('.implode(', ', array_map(fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), $row)).')';
                if (count($batch) >= self::CHUNK) {
                    $flush();
                }
            }
            $flush();

            fwrite($handle, "\n");
        }

        fwrite($handle, "SET FOREIGN_KEY_CHECKS = 1;\n");
        fclose($handle);

        return $tables->count();
    }

    /** Adds the uploaded files; returns how many. */
    private function addStorage(ZipArchive $zip): int
    {
        $count = 0;
        foreach (self::storageFolders() as $inZip => $folder) {
            if (! File::isDirectory($folder)) {
                continue;
            }
            foreach (File::allFiles($folder) as $file) {
                // .gitignore placeholders are not data
                if ($file->getFilename() === '.gitignore') {
                    continue;
                }
                $zip->addFile($file->getPathname(), $inZip.'/'.Str::replace('\\', '/', $file->getRelativePathname()));
                $count++;
            }
        }

        return $count;
    }
}
