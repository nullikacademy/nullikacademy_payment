-- Add the ChatGPT "session token" account mode to plans.
-- MODIFY COLUMN restates the whole type, so re-running it is harmless and
-- it needs no guard.
ALTER TABLE plans MODIFY COLUMN mode_type ENUM('email_password','organization_id','session_id') NOT NULL DEFAULT 'email_password';
