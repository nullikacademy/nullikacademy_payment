-- Orders gain the session_id mode and an encrypted column for the pasted
-- session JSON (AES-256-GCM, like password_enc).
-- A session-plan order whose customer fell back to email/password is stored
-- as an ordinary email_password order, so this enum value only appears on
-- orders that actually carry a session token.
--
-- MODIFY COLUMN restates the whole type, so re-running it is harmless.
-- ADD COLUMN is not, and is guarded for the same reason as 0013.
ALTER TABLE orders MODIFY COLUMN mode_type ENUM('email_password','organization_id','session_id') NOT NULL;
SET @ddl := (
    SELECT IF(COUNT(*) > 0,
              'DO 0',
              'ALTER TABLE orders ADD COLUMN session_token_enc TEXT DEFAULT NULL AFTER organization_id')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'session_token_enc'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
