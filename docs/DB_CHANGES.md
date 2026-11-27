# Database Schema Changes and Justification

No existing tables, primary keys, or foreign key constraints from `Hospital_Management_Database.sql` were removed or weakened. Two additive migrations (ported from the JavaFX Desktop project) were applied:

## 1. `sql/02_users_migration.sql` — Linking Doctor Accounts to Doctor Profiles
```sql
ALTER TABLE Users
  ADD COLUMN DoctorID INT NULL UNIQUE AFTER Role,
  ADD CONSTRAINT fk_users_doctor FOREIGN KEY (DoctorID)
      REFERENCES Doctor(DoctorID) ON UPDATE CASCADE ON DELETE RESTRICT;
UPDATE Users SET DoctorID = 1 WHERE Username = 'doctor1';