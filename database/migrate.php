<?php

declare(strict_types=1);

/**
 * Migration runner (command line).
 * Usage:
 *   php database/migrate.php                  Run all pending migrations
 *   php database/migrate.php fresh            Drop all tables, then re-run
 *   php database/migrate.php fresh --force    ... without the confirmation
 *
 * The logic lives in App\Services\MigrationRunner, shared with the admin
 * panel's database page — a cPanel account often has no shell.
 */

$basePath = dirname(__DIR__);
require $basePath . '/app/Core/Autoloader.php';
App\Core\Autoloader::register();

use App\Services\MigrationRunner;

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

$runner = new MigrationRunner();

fwrite(STDOUT, "Nullik Academy — Database Migrator\n");
fwrite(STDOUT, str_repeat('=', 42) . "\n");

if ($command === 'fresh') {
    $tables = $runner->tables();

    // `fresh` destroys every table, orders and receipts included, and the
    // command sits one keystroke away from a plain migrate in the install
    // docs. Nothing here is recoverable, so it asks first — unless --force
    // says otherwise, for a scripted rebuild.
    if ($tables !== [] && !$force) {
        $database = (string) config('database.database', '');
        fwrite(STDOUT, 'About to DROP ' . count($tables) . " table(s) from `{$database}`, destroying all data.\n");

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
    foreach ($runner->dropAllTables() as $table) {
        fwrite(STDOUT, "  dropped {$table}\n");
    }
}

foreach ($runner->pending() as $name) {
    fwrite(STDOUT, "Migrating: {$name}\n");
}

$result = $runner->run();

if ($result['failed'] !== null) {
    fwrite(STDERR, "  FAILED ({$result['failed']['migration']}): {$result['failed']['error']}\n");
    fwrite(STDERR, "  Stopped here; migrations before this one have been applied.\n");
    exit(1);
}

$applied = count($result['applied']);
fwrite(STDOUT, str_repeat('=', 42) . "\n");
fwrite(STDOUT, $applied === 0 ? "Nothing to migrate. Database is up to date.\n" : "Applied {$applied} migration(s).\n");
