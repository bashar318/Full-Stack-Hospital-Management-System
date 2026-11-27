-- ============================================================================
-- Migration: 02_users_migration.sql
-- Purpose:
--   Adds DoctorID to the Users table so a user account with the 'Doctor' role
--   is linked 1-to-1 with their corresponding Doctor record. This enables the
--   service layer to restrict Doctor users to viewing and managing only their
--   own appointments and medical records.
--
-- Execution Order:
--   1. Run the original course script (Hospital_Management_Database.sql) first.
--   2. Run this migration script (02_users_migration.sql) once on a fresh DB.
--   3. Run edu.bethlehem.hospital.util.PasswordSeeder to populate BCrypt hashes.
-- ============================================================================

USE HospitalDB;

ALTER TABLE Users
    ADD COLUMN DoctorID INT NULL UNIQUE AFTER Role,
    ADD CONSTRAINT fk_users_doctor FOREIGN KEY (DoctorID)
        REFERENCES Doctor(DoctorID)
        ON UPDATE CASCADE
           ON DELETE RESTRICT;

-- Link the demo doctor login account to DoctorID = 1
UPDATE Users
SET DoctorID = 1
WHERE Username = 'doctor1';