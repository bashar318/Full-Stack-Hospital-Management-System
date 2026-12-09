# Database Schema Changes and Justification

`sql/01_base_hosted.sql` contains the core tables and demo rows. The `Users.DoctorID` link and `Users.MustChangePassword` flag are added by migrations 02 and 03, respectively. Select the target database in phpMyAdmin before importing each SQL file; the migrations do not assume a database name. Apply the files in order:

## `sql/02_users_migration.sql` — Doctor account link

Adds a nullable, unique `Users.DoctorID` foreign key to associate a Doctor login with exactly one `Doctor` profile. The demo `doctor1` account is linked to `DoctorID = 1`.

## `sql/03_must_change_password.sql` — Initial/reset password workflow

Adds `Users.MustChangePassword`, used to require new users and users with administrator-reset passwords to choose a new password before accessing protected features.

## `sql/04_login_attempts.sql` — Shared login throttling

Adds the InnoDB `LoginAttempts` table. `AttemptKey` is a SHA-256 digest of normalized username and client IP; the raw values are not stored. `FailureCount`, `LockedUntil`, and `LastAttemptAt` let the login endpoint apply a shared five-failures/five-minute lock. Successful authentication deletes the matching row; stale unlocked rows older than a day are cleaned up during login checks.

## Appointment integrity

No schema change is needed for double-booking prevention. Appointment creation, rescheduling, and status changes start transactions and lock the relevant doctor row(s) with `SELECT ... FOR UPDATE` before checking for another non-cancelled appointment at the same time. Medical-record creation locks its appointment row, serializing record creation with appointment reassignment.

## Medical-record policy

The application permits creating a medical record only when the related appointment status is `Completed`. This is enforced in PHP, not only in the interface. New records take their patient and doctor IDs from the locked appointment row. An appointment with a medical record cannot be reassigned to a different patient or doctor, moved out of `Completed`, or deleted. Status changes and deletion return HTTP 409 with a clear message.

## Installation and existing databases

For a fresh database, create/select the database, import `01_base_hosted.sql`, then migrations `02`, `03`, and `04` in order. For an existing installation, inspect the `Users` columns first: earlier copies of the base schema may already contain `DoctorID` or `MustChangePassword`, so skip the corresponding migration if that column exists. Do not re-run the non-idempotent `02` or `03` migrations. `04_login_attempts.sql` is safe to re-run because it uses `CREATE TABLE IF NOT EXISTS`.