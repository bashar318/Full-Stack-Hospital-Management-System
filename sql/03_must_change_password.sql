-- ============================================================================
-- Migration: 03_must_change_password.sql
-- Purpose:
--   Adds MustChangePassword to the Users table so newly created users or
--   users whose passwords were reset by an administrator are forced to choose
--   a new password upon their next login.
--
-- Import after 02_users_migration.sql with the target database selected.
-- This migration runs once on a fresh database.
-- ============================================================================

ALTER TABLE Users ADD COLUMN MustChangePassword BOOLEAN NOT NULL DEFAULT FALSE;