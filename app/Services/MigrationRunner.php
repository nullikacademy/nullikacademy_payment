<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use RuntimeException;
use Throwable;

/**
 * Applies the SQL files in database/migrations, tracking what has run.
 *
 * This exists as a service rather than living inside database/migrate.php
 * because a cPanel account often has no shell, and the admin panel needs to
 * be able to apply a pending migration from a page. Both entry points go
 * through here so they cannot disagree about what "pending" means.
 *
 * Forward only. Dropping tables is a CLI-only operation and is deliberately
 * not reachable from anything that serves HTTP.
 */
final class MigrationRunner
{
    private string $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?? dirname(__DIR__, 2) . '/database/migrations';
    }

    /** Create the bookkeeping table if this database has never been migrated. */
    public function ensureTable(): void
    {
        Database::connection()->exec('CREATE TABLE IF NOT EXISTS migrations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            migration VARCHAR(255) NOT NULL,
            batch INT NOT NULL,
            ran_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_migration (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /**
     * Migration names already applied, newest first.
     *
     * @return array<int,array{migration:string,batch:int,ran_at:string}>
     */
    public function applied(): array
    {
        $this->ensureTable();

        return Database::select('SELECT migration, batch, ran_at FROM migrations ORDER BY migration ASC');
    }

    /**
     * Every migration file on disk, in the order they must run.
     *
     * @return array<int,string>
     */
    public function files(): array
    {
        $files = glob($this->path . '/*.sql') ?: [];
        sort($files);

        return $files;
    }

    /**
     * Migration names on disk that this database has not run.
     *
     * @return array<int,string>
     */
    public function pending(): array
    {
        $ran = array_column($this->applied(), 'migration');

        $pending = [];
        foreach ($this->files() as $file) {
            $name = basename($file, '.sql');
            if (!in_array($name, $ran, true)) {
                $pending[] = $name;
            }
        }

        return $pending;
    }

    /**
     * Apply every pending migration, stopping at the first failure.
     *
     * Stopping matters: migrations build on each other, so running the rest
     * after one has failed turns a clear error into a corrupted schema.
     *
     * @return array{applied:array<int,string>,failed:?array{migration:string,error:string}}
     */
    public function run(): array
    {
        $this->ensureTable();

        $ran = array_column($this->applied(), 'migration');
        $batch = (int) Database::scalar('SELECT COALESCE(MAX(batch),0) FROM migrations') + 1;
        $pdo = Database::connection();

        $applied = [];
        foreach ($this->files() as $file) {
            $name = basename($file, '.sql');
            if (in_array($name, $ran, true)) {
                continue;
            }

            $sql = file_get_contents($file);
            if ($sql === false) {
                return [
                    'applied' => $applied,
                    'failed'  => ['migration' => $name, 'error' => 'Could not read the migration file.'],
                ];
            }

            try {
                $pdo->exec($sql);
                Database::insert('INSERT INTO migrations (migration, batch) VALUES (?, ?)', [$name, $batch]);
                $applied[] = $name;
            } catch (Throwable $e) {
                return [
                    'applied' => $applied,
                    'failed'  => ['migration' => $name, 'error' => $e->getMessage()],
                ];
            }
        }

        return ['applied' => $applied, 'failed' => null];
    }

    /**
     * Drop every table in the database. CLI only — nothing that serves HTTP
     * may call this, and nothing does.
     *
     * @return array<int,string> the names dropped
     */
    public function dropAllTables(): array
    {
        if (PHP_SAPI !== 'cli') {
            throw new RuntimeException('Dropping tables is only available from the command line.');
        }

        $pdo = Database::connection();
        $tables = array_map(
            static fn (array $row) => array_values($row)[0],
            Database::select('SHOW TABLES')
        );

        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($tables as $table) {
            $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        return $tables;
    }

    /** Tables currently present, for the panel's status page. */
    public function tables(): array
    {
        return array_map(
            static fn (array $row) => array_values($row)[0],
            Database::select('SHOW TABLES')
        );
    }
}
