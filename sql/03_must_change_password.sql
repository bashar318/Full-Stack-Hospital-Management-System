-- ============================================================================
-- Migration: 03_must_change_password.sql
-- Purpose:
--   Adds MustChangePassword to the Users table so newly created users or
--   users whose passwords were reset by an administrator are forced to choose
--   a new password upon their next login.
--
-- Execution Order:
--   1. Run the original course script (Hospital_Management_Database.sql).
--   2. Run 02_users_migration.sql.
--   3. Run this migration script (03_must_change_password.sql).
--   4. Run edu.bethlehem.hospital.util.PasswordSeeder to populate BCrypt hashes.
-- ============================================================================

USE HospitalDB;

ALTER TABLE Users ADD COLUMN MustChangePassword BOOLEAN NOT NULL DEFAULT FALSE;