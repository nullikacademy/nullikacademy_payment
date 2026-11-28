-- Add the ChatGPT "session token" account mode to plans.
-- Single statement per file, matching the runner's one-exec-per-file contract.
ALTER TABLE plans MODIFY COLUMN mode_type ENUM('email_password','organization_id','session_id') NOT NULL DEFAULT 'email_password';
