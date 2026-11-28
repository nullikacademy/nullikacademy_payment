-- Orders gain the session_id mode and an encrypted column for the pasted
-- session JSON (AES-256-GCM, like password_enc). One ALTER = one statement.
-- A session-plan order whose customer fell back to email/password is stored
-- as an ordinary email_password order, so this enum value only appears on
-- orders that actually carry a session token.
ALTER TABLE orders MODIFY COLUMN mode_type ENUM('email_password','organization_id','session_id') NOT NULL, ADD COLUMN session_token_enc TEXT DEFAULT NULL AFTER organization_id;
