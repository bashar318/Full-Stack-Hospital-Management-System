# Hospital Management System — Web Application (SWER353)

**Course:** Web Technologies (SWER353) — Bethlehem University, Technology Department  
**Instructor:** Dr. Mohammad Ghattas  
**Stack:** HTML5, CSS3, Vanilla JavaScript (Fetch API, DOM), PHP (Procedural MySQLi), MySQL / MariaDB

A full-stack browser-based Hospital Management System converted from the JavaFX Desktop version into a modern web architecture. The system enforces Role-Based Access Control (RBAC) across three roles (**Administrator**, **Receptionist**, and **Doctor**), exposes a read-only public JSON API, and integrates an external public weather API.

---

## 1. Project Structure

```text
hospital-web/
├─ config/
│   ├─ config.example.php        # Committed configuration template (placeholders only)
│   └─ config.php                # Git-ignored local & hosted DB credentials
├─ includes/
│   ├─ db.php                    # Procedural MySQLi connection & prepared-statement helpers
│   ├─ auth.php                  # Hardened sessions, RBAC, CSRF, login throttling
│   ├─ response.php              # Unified JSON response & HTTP method helpers
│   ├─ validate.php              # Server-side input validators & BCrypt password policy
│   └─ messages.php              # Centralized messages & MySQL errno mapping (1062/1451/1452)
├─ api/
│   ├─ auth/                     # login.php, logout.php, me.php, change_password.php
│   ├─ departments/              # list.php, get.php, create.php, update.php, delete.php
│   ├─ doctors/                  # CRUD & search endpoints
│   ├─ patients/                 # CRUD & search endpoints (Doctor scoped to own patients)
│   ├─ appointments/             # CRUD, filters, conflict check, set_status.php
│   ├─ records/                  # CRUD & search endpoints (Doctor/Appointment match verified)
│   ├─ users/                    # Admin-only user management (list, create, set_role, set_active, reset_password)
│   └─ public/                   # Read-only unauthenticated GET endpoints (doctors.php, departments.php)
├─ pages/                        # HTML5 frontend pages
├─ assets/
│   ├─ css/                      # Responsive stylesheets
│   └─ js/                       # api.js (Fetch + CSRF wrapper), ui.js, page scripts
├─ sql/
│   ├─ 01_base_hosted.sql        # Base tables + synthetic seed data (no CREATE/USE DB)
│   ├─ 02_users_migration.sql    # Adds Users.DoctorID UNIQUE FK -> Doctor(DoctorID)
│   └─ 03_must_change_password.sql # Adds Users.MustChangePassword flag
├─ tools/
│   └─ seed_passwords.php        # One-time password hash seeder (DELETE after running in production)
└─ docs/
    ├─ API_CONTRACT.md           # Full REST/JSON endpoint specification
    ├─ DB_CHANGES.md             # Schema migration justification
    └─ TEST_CHECKLIST.md         # Manual security, RBAC & functional test checklist