<?php

declare(strict_types=1);

/**
 * Migration runner.
 * Usage:
 *   php database/migrate.php                  Run all pending migrations
 *   php database/migrate.php fresh            Drop all tables, then re-run
 *   php database/migrate.php fresh --force    ... without the confirmation
 */

$basePath = dirname(__DIR__);
require $basePath . '/app/Core/Autoloader.php';
App\Core\Autoloader::register();

use App\Core\Database;

// Bootstrap config/env without HTTP side-effects.
App\Core\Env::load($basePath . '/.env');
App\Core\Config::load($basePath . '/config');
date_default_timezone_set((string) config('app.timezone', 'Asia/Tehran'));

$flags = array_values(array_filter(array_slice($argv, 1), static fn ($a) => str_starts_with($a, '--')));
$args = array_values(array_filter(array_slice($argv, 1), static fn ($a) => !str_starts_with($a, '--')));
$command = $args[0] ?? 'migrate';
$force = in_array('--force', $flags, true);

// An unrecognised command used to fall through to a plain migrate, so a typo
// or an invented verb ("rollback") reported "up to date" and exited 0 — a
// success message for something that never happened.
if (!in_array($command, ['migrate', 'fresh'], true)) {
    fwrite(STDERR, "Unknown command: {$command}\n");
    fwrite(STDERR, "Usage: php database/migrate.php [migrate|fresh] [--force]\n");
    exit(1);
}

$pdo = Database::connection();

fwrite(STDOUT, "Nullik Academy — Database Migrator\n");
fwrite(STDOUT, str_repeat('=', 42) . "\n");

if ($command === 'fresh') {
    $tables = array_map(static fn (array $row) => array_values($row)[0], Database::select('SHOW TABLES'));

    // `fresh` destroys every table, orders and receipts included, and the
    // command sits one keystroke away from a plain migrate in the install
    // docs. Nothing here is recoverable, so it asks first — unless --force
    // says otherwise, for a scripted rebuild.
    if ($tables !== [] && !$force) {
        $database = (string) config('database.database', '');
        fwrite(STDOUT, "About to DROP " . count($tables) . " table(s) from `{$database}`, destroying all data.\n");

        if (!stream_isatty(STDIN)) {
            fwrite(STDERR, "Refusing to run unattended. Re-run with --force if that is what you want.\n");
            exit(1);
        }

        fwrite(STDOUT, "Type 'yes' to continue: ");
        if (strtolower(trim((string) fgets(STDIN))) !== 'yes') {
            fwrite(STDOUT, "Aborted. Nothing was changed.\n");
            exit(1);
        }
    }

    fwrite(STDOUT, "Dropping all tables...\n");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($tables as $table) {
        $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
        fwrite(STDOUT, "  dropped {$table}\n");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
}

// Track which migrations have run.
$pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    migration VARCHAR(255) NOT NULL,
    batch INT NOT NULL,
    ran_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_migration (migration)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

$ran = array_column(Database::select('SELECT migration FROM migrations'), 'migration');
$batch = (int) Database::scalar('SELECT COALESCE(MAX(batch),0) FROM migrations') + 1;

$files = glob($basePath . '/database/migrations/*.sql') ?: [];
sort($files);

$applied = 0;
foreach ($files as $file) {
    $name = basename($file, '.sql');
    if (in_array($name, $ran, true)) {
        continue;
    }

    $sql = file_get_contents($file);
    fwrite(STDOUT, "Migrating: {$name}\n");

    try {
        $pdo->exec($sql);
        Database::insert('INSERT INTO migrations (migration, batch) VALUES (?, ?)', [$name, $batch]);
        $applied++;
    } catch (Throwable $e) {
        fwrite(STDERR, "  FAILED ({$name}): {$e->getMessage()}\n");
        fwrite(STDERR, "  Stopped here; migrations before this one have been applied.\n");
        exit(1);
    }
}

fwrite(STDOUT, str_repeat('=', 42) . "\n");
fwrite(STDOUT, $applied === 0 ? "Nothing to migrate. Database is up to date.\n" : "Applied {$applied} migration(s).\n");
