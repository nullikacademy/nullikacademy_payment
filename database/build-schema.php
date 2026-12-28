<?php

declare(strict_types=1);

/**
 * Regenerates database/schema.sql from database/migrations/*.sql.
 *
 * schema.sql is the consolidated bootstrap a cPanel user imports through
 * phpMyAdmin, having no shell. It is the same statements in the same order,
 * plus a migration ledger: a database built from it has, by definition,
 * applied every migration, and recording that is what stops the panel's
 * migrate button from trying to apply them a second time.
 *
 * Usage: php database/build-schema.php
 */

$dir = __DIR__ . '/migrations';
$files = glob($dir . '/*.sql') ?: [];
sort($files);

if ($files === []) {
    fwrite(STDERR, "No migrations found in {$dir}\n");
    exit(1);
}

$out = <<<SQL
-- ============================================================
-- Nullik Academy — Consolidated Database Schema (MySQL 8+)
-- GENERATED FILE — do not edit by hand.
-- Run: php database/build-schema.php
-- Source: database/migrations/*.sql
-- Charset: utf8mb4 / utf8mb4_unicode_ci
-- ============================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

-- ---------- migration ledger ----------
-- A database created from this file has already applied every migration
-- below. Without this table and its rows, the first run of the migrations
-- (from the CLI or the admin panel's دیتابیس page) would try to re-apply
-- them and fail on a column that is already there.
CREATE TABLE IF NOT EXISTS migrations (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    migration VARCHAR(255) NOT NULL,
    batch     INT NOT NULL,
    ran_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_migration (migration)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


SQL;

$names = [];
foreach ($files as $file) {
    $name = basename($file);
    $names[] = basename($file, '.sql');
    $out .= "-- ---------- {$name} ----------\n";
    $out .= trim((string) file_get_contents($file)) . "\n\n";
}

$values = implode(",\n    ", array_map(
    static fn (string $n) => "('" . $n . "', 1)",
    $names
));

$out .= "-- ---------- record the ledger ----------\n";
$out .= "-- INSERT IGNORE, so re-importing this file over an existing database\n";
$out .= "-- leaves the real ran_at timestamps alone.\n";
$out .= "INSERT IGNORE INTO migrations (migration, batch) VALUES\n    {$values};\n\n";
$out .= "SET FOREIGN_KEY_CHECKS=1;\n";

file_put_contents(__DIR__ . '/schema.sql', $out);

fwrite(STDOUT, 'Wrote database/schema.sql from ' . count($files) . " migration(s).\n");
