# Hospital Management System — Web Application (SWER353)

**Course:** Web Technologies (SWER353) — Bethlehem University, Technology Department
**Instructor:** Dr. Mohammad Ghattas
**Stack:** HTML5, CSS3, Vanilla JavaScript (Fetch API, DOM), PHP (procedural MySQLi), MySQL / MariaDB

A full-stack browser-based Hospital Management System converted from the JavaFX desktop version into a web architecture. It enforces Role-Based Access Control (RBAC) across three roles (**Administrator**, **Receptionist**, **Doctor**), exposes a read-only public JSON API, and integrates an external public weather API (Open-Meteo, no API key required).
 
---

## 1. Project Structure

```text
Full-Stack-Hospital-Management-System/
├─ config/
│   ├─ config.example.php        # Committed configuration template (placeholders only)
│   └─ config.php                # Git-ignored local & hosted DB credentials
├─ includes/
│   ├─ db.php                    # Procedural MySQLi connection & prepared-statement helpers
│   ├─ auth.php                  # Hardened sessions, RBAC, CSRF, login throttling
│   ├─ response.php              # Unified JSON response & HTTP method helpers
│   ├─ validate.php              # Server-side input validators & password policy
│   └─ messages.php              # Centralized messages & MySQL errno mapping
├─ api/
│   ├─ auth/                     # login, logout, me, change_password
│   ├─ departments/              # list, get, create, update, delete
│   ├─ doctors/                  # list, get, create, update, delete
│   ├─ patients/                 # list, get, create, update, delete
│   ├─ appointments/             # list, get, create, update, delete, set_status
│   ├─ records/                  # list, get, create, update, delete
│   ├─ users/                    # Admin-only: list, create, set_role, set_active, reset_password
│   └─ public/                   # Read-only, no login: doctors.php, departments.php
├─ frontend/                     # HTML pages, CSS and JavaScript (ES modules)
│   ├─ *.html                    # login, dashboard, patients, appointments, records, doctors,
│   │                            #   departments, users, our-doctors (public)
│   ├─ api.js                    # Fetch wrapper + CSRF handling
│   ├─ ui.js, validation.js      # Shared UI helpers and client-side validation
│   ├─ auth-nav.js               # Session check and role-based navigation
│   ├─ <page>.js                 # One script per page
│   └─ style.css                 # Responsive stylesheet
├─ sql/
│   ├─ 01_base_hosted.sql        # Base tables + synthetic seed data (no CREATE/USE DB)
│   ├─ 02_users_migration.sql    # Adds Users.DoctorID (UNIQUE FK -> Doctor.DoctorID)
│   └─ 03_must_change_password.sql # Adds Users.MustChangePassword flag
├─ tools/
│   └─ seed_passwords.php        # One-time password hash seeder (DELETE after running)
└─ docs/
    ├─ API_CONTRACT.md           # Endpoint specification
    ├─ DB_CHANGES.md             # Schema changes and justification
    └─ TEST_CHECKLIST.md         # Manual functional, RBAC and security tests
```

> **Important:** `frontend/` and `api/` must stay side by side. The frontend calls the API through the relative path `../api`.
 
---

## 2. Roles and Permissions

| Area | Administrator | Receptionist | Doctor |
|---|---|---|---|
| Departments | Full CRUD | View / search | View / search |
| Doctors | Full CRUD | View / search | View / search |
| Patients | Full CRUD | Create, view, edit, search | View relevant patients |
| Appointments | Full CRUD | Create, view, edit, search, change status | View own appointments |
| Medical records | Full CRUD | No access | Create / edit own records |
| User accounts | Create, set role, activate / deactivate, reset password | No access | No access |

Permissions are enforced in PHP on every protected request, not only by hiding interface elements.
 
---

## 3. Sample Accounts

| Role | Username |
|---|---|
| Administrator | `admin` |
| Receptionist | `receptionist` |
| Doctor | `doctor1` (linked to a Doctor profile through `Users.DoctorID`) |

Demo passwords are set by `tools/seed_passwords.php` and are communicated to the instructor privately. They are intentionally not published in this repository.
 
---

## 4. Local Setup (XAMPP)

**Requirements:** XAMPP (Apache + MySQL/MariaDB, PHP 8.x) and a modern browser.

1. Copy the project folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`, create a database named `HospitalDB` (collation `utf8mb4_general_ci`), then import in this order:
    1. `sql/01_base_hosted.sql`
    2. `sql/02_users_migration.sql`
    3. `sql/03_must_change_password.sql`
4. Copy `config/config.example.php` to `config/config.php`. The local defaults (`root`, empty password, `HospitalDB`) work with XAMPP.
5. Run the password seeder once: `http://localhost/Full-Stack-Hospital-Management-System/tools/seed_passwords.php`
6. Open `http://localhost/Full-Stack-Hospital-Management-System/frontend/login.html`.

Open the pages through `http://localhost`, not by double-clicking the files: the scripts are ES modules and need HTTP.
 
---

## 5. Hosted Setup (InfinityFree)

1. Create a hosting account and a MySQL database in the InfinityFree control panel. Note the database host, name, user and password.
2. In phpMyAdmin (from the panel), select the assigned database and import the three SQL files in the same order. The files contain no `CREATE DATABASE` / `USE` statements.
3. Edit the `else` (production) branch in `config/config.php` with the real host, database, user and password. **Never commit this file.**
4. Upload `api/`, `config/`, `frontend/`, `includes/` and `tools/` to `htdocs`, keeping the same structure.
5. Run `tools/seed_passwords.php` once on the live site, then **delete it from the server**.
6. Test the site over HTTPS using `docs/TEST_CHECKLIST.md`.

File and folder names are case-sensitive on the hosting server (Linux). Keep them exactly as in this repository.
 
---

## 6. Public and External APIs

- **Public API (no login, GET only):** `GET api/public/doctors.php` and `GET api/public/departments.php`. They return only non-sensitive fields and are consumed with the Fetch API on the public **Our Doctors** page.
- **External API:** current weather from [Open-Meteo](https://open-meteo.com/) is shown on the dashboard (no key required, with attribution and failure handling).

Full endpoint details are in `docs/API_CONTRACT.md`.
 
---

## 7. Security Summary

- Passwords stored with `password_hash()` and checked with `password_verify()`.
- Prepared statements (procedural MySQLi) for all queries involving user input.
- Hardened sessions, CSRF token on state-changing requests, and login throttling (5 failures lock the account temporarily).
- Server-side validation for every input, in addition to client-side validation.
- Untrusted content is escaped when rendered, to mitigate XSS.
- Database credentials stay server-side in `config/config.php`, which is git-ignored.
- Only synthetic data is used.

---

## 8. Documentation

- [`docs/API_CONTRACT.md`](docs/API_CONTRACT.md) — endpoints, methods, example JSON, access rules
- [`docs/DB_CHANGES.md`](docs/DB_CHANGES.md) — schema changes and justification
- [`docs/TEST_CHECKLIST.md`](docs/TEST_CHECKLIST.md) — manual test checklist
 