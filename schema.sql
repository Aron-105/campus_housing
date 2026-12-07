-- Back up the database first. Apply once to the existing HomeSC users table.
ALTER TABLE users ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0;
-- Promote an existing account manually with a database administrator, e.g.:
-- UPDATE users SET is_admin = 1 WHERE email = 'admin@example.com';

-- Account features migration: apply once after the existing admin flag migration.
-- Confirm these columns and table do not already exist before applying.
ALTER TABLE users ADD COLUMN display_name VARCHAR(80) NULL,
    ADD COLUMN last_login_at DATETIME NULL;
CREATE TABLE login_attempts (
    address_hash CHAR(64) NOT NULL PRIMARY KEY,
    attempts INT UNSIGNED NOT NULL,
    window_start DATETIME NOT NULL
);
-- Periodically remove old rows: DELETE FROM login_attempts WHERE window_start < NOW() - INTERVAL 1 DAY;
