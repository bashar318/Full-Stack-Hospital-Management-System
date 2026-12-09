-- Require the seeded demo accounts to choose new passwords after first login.
-- Import after 03_must_change_password.sql and 04_login_attempts.sql.
-- This does not contain or change any password values.

START TRANSACTION;

UPDATE Users
SET MustChangePassword = TRUE
WHERE (Username = 'admin' AND Role = 'Administrator')
   OR (Username = 'receptionist' AND Role = 'Receptionist')
   OR (Username = 'doctor1' AND Role = 'Doctor');

COMMIT;
