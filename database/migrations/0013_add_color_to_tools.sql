-- Give each tool a brand colour.
--
-- Guarded, because a database created by importing database/schema.sql has
-- this column already but no migration history: a bare ADD COLUMN then fails
-- with "Duplicate column name" the first time anyone runs the migrations.
-- information_schema + PREPARE is used rather than ADD COLUMN IF NOT EXISTS,
-- which MariaDB has and MySQL does not.
SET @ddl := (
    SELECT IF(COUNT(*) > 0,
              'DO 0',
              'ALTER TABLE tools ADD COLUMN color VARCHAR(32) NOT NULL DEFAULT ''#0076FA'' AFTER logo')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tools' AND COLUMN_NAME = 'color'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
