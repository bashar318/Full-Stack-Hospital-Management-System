# Hospital Management System

This project is a vanilla HTML/CSS/JavaScript front end backed by a PHP JSON API and a MySQL database. This guide follows the main folders and the request flow a student can explain in a short project discussion.

## Requirements

- PHP 8.0 or later with MySQLi, `mysqli_stmt_get_result()` support (mysqlnd), and cURL enabled for the test scripts.
- MySQL or MariaDB with InnoDB support.
- XAMPP for local Apache/PHP/MySQL development, and a modern browser.
- No Composer, npm, or frontend build step is required.

## Project map

```text
.
├── api/                         PHP JSON endpoints grouped by feature
│   ├── appointments/            Appointment CRUD and status endpoints
│   ├── auth/                    Login, logout, current-user, and password endpoints
│   ├── departments/             Department CRUD endpoints
│   ├── doctors/                 Doctor CRUD endpoints
│   ├── patients/                Patient CRUD endpoints
│   ├── public/                  Unauthenticated read-only directory endpoints
│   ├── records/                 Medical-record CRUD endpoints
│   └── users/                   Administrator-only user-management endpoints
├── config/                      PHP database configuration and example
├── docs/                        API contract and database-change notes
├── frontend/
│   ├── appointments/            Appointment page markup and behavior
│   ├── auth/                    Login page markup, behavior, and page styles
│   ├── dashboard/               Dashboard markup, data loading, and page styles
│   ├── departments/             Department page markup and behavior
│   ├── doctors/                 Doctor page markup and behavior
│   ├── patients/                Patient page markup and behavior
│   ├── public/                  Public doctor directory markup, behavior, and styles
│   ├── records/                 Medical-record page markup and behavior
│   ├── users/                   User-management page markup and behavior
│   ├── assets/                  Local images and static assets
│   ├── css/                     Shared CSS sources, main.css, and responsive.css
│   └── shared/                  Reusable JavaScript modules
├── includes/                    Shared PHP database, auth, response, and validation code
├── sql/                         Base schema and database migrations
├── tests/                       PHP test scripts
└── tools/                       Database seeding utility
```

Each feature folder keeps its HTML and JavaScript together. Only login, dashboard, and the public directory have page-specific CSS; other pages use the shared styles.

## Shared JavaScript

| File | Job |
|---|---|
| `frontend/shared/api.js` | Sends API requests, parses responses, and attaches the CSRF token to writes. |
| `frontend/shared/config.js` | Resolves the same-origin API base URL independently of page depth. |
| `frontend/shared/auth-nav.js` | Renders public/protected shells and initializes authenticated-page access. |
| `frontend/shared/nav-config.js` | Defines navigation links, role visibility, and navigation icons. |
| `frontend/shared/ui.js` | Provides dialogs, banners, toasts, loading indicators, icons, and field errors. |
| `frontend/shared/validation.js` | Provides client-side validators, password policy checks, and debounce. |
| `frontend/shared/crud-helpers.js` | Shares form-reset, list-rendering, and loading patterns between CRUD pages. |

## CSS load order

Each HTML page loads these styles in order:

1. `frontend/css/main.css` imports `tokens.css`, `base.css`, `shell.css`, `components.css`, `public-shell.css`, `modals.css`, and `utilities.css`, in that order.
2. The optional page stylesheet (`login.css`, `dashboard.css`, or `our-doctors.css`) follows the shared styles.
3. `responsive.css` is linked last so its breakpoint rules can override both shared and page-specific styles.

The order establishes design tokens and base styles first, then shared components, page-specific presentation, and finally responsive overrides.

## What happens when a protected page opens

1. The page's module script calls `initProtectedPage()`.
2. `auth-nav.js` requests `/auth/me.php` through `api.js`. If the session is valid, it stores the returned CSRF token and renders the protected header and sidebar; otherwise, the API layer redirects on a 401 response.
3. `applyRoleVisibility()` hides navigation and controls that do not match the user's role.
4. The page fetches its data. CRUD pages use `loadCrudRows()` to show loading state, call the feature endpoint, and render results.
5. On submit, the page validates input and sends an `apiPost()` request. The API module adds the CSRF header; PHP performs the authoritative authorization and validation.
6. The page shows success or error feedback. After a successful write, CRUD pages reload their list.

## Navigation visibility by role

This table reflects the real links in `frontend/shared/nav-config.js`. It describes navigation visibility, not server-side authorization; protected API endpoints enforce permissions independently.

| Navigation item | Administrator | Receptionist | Doctor | Public |
|---|---:|---:|---:|---:|
| Dashboard | Yes | Yes | Yes | No |
| Patients | Yes | Yes | Yes | No |
| Appointments | Yes | Yes | Yes | No |
| Medical Records | Yes | No | Yes | No |
| Doctors | Yes | Yes | Yes | No |
| Departments | Yes | Yes | Yes | No |
| Users | Yes | No | No | No |
| Our Doctors | Yes | Yes | Yes | Yes |

## Design decisions

- The front end uses browser-native HTML, CSS, ES modules, and `fetch`; there is no framework or build step.
- Feature-specific behavior stays with its page; shared modules cover only reusable API, UI, validation, navigation, and CRUD patterns.
- `API_BASE` is resolved from `config.js`, so API requests do not depend on the depth of the current page URL.
- Interface role visibility improves navigation, but the PHP backend remains the security boundary.
- Shared CSS is imported by `main.css`; page CSS stays optional and `responsive.css` stays last.
- List pages request 25 rows at a time; API sorting uses endpoint-specific allowlists, and unpaged list requests keep their original array response.
- A medical record can be created only after its appointment has `Completed` status. Patient and doctor IDs are derived from that appointment in PHP.
- An appointment with a medical record must stay `Completed` and cannot be deleted.
- Appointment scheduling, rescheduling, status changes, and record creation lock the relevant InnoDB rows so concurrent requests cannot double-book a doctor or detach an existing record.
- Login failures are stored by a SHA-256 username/client-IP key. Five failures start a five-minute lock; successful login clears that key. Sessions expire after 30 minutes idle or 8 hours total.
- Forms use searchable, name-based selectors; dialogs support Escape, focus trapping and focus return. A skip link and polite/urgent announcements support keyboard and assistive-technology use.

## Local setup (XAMPP)

1. Copy the project folder into XAMPP's `htdocs`, then start Apache and MySQL from the XAMPP control panel.
2. In phpMyAdmin, create a database named `HospitalDB` and select it.
3. Import `sql/01_base_hosted.sql`, then `sql/02_users_migration.sql`, `sql/03_must_change_password.sql`, and `sql/04_login_attempts.sql`, in that order.
4. Copy `config/config.example.php` to `config/config.php`. Keep the local XAMPP values for `localhost` and verify the database name is `HospitalDB`.
5. To set private local demo passwords, provide `HMS_SEED_ADMIN_PASSWORD`, `HMS_SEED_RECEPTIONIST_PASSWORD`, and `HMS_SEED_DOCTOR_PASSWORD` in the local CLI environment, then run `php tools/seed_passwords.php` from the project root. This tool hashes the values and must only be run against the local database; never commit the values or upload `tools/`.
6. Open `http://localhost/Full-Stack-Hospital-Management-System/frontend/auth/login.html`. Do not open the HTML file from the filesystem: ES modules and `fetch()` require HTTP.

## Hosted setup (InfinityFree)

1. Create an InfinityFree account and a MySQL database in its control panel. Record the exact database host, database name, username, and password shown there.
2. In phpMyAdmin, select that hosted database and import `01_base_hosted.sql`, then `02_users_migration.sql`, `03_must_change_password.sql`, `04_login_attempts.sql`, and `05_demo_users_force_change.sql`, in order. The final migration requires the three seeded demo accounts to change their passwords after login; it contains no plaintext passwords. The base file intentionally has no `CREATE DATABASE`, `DROP DATABASE`, or `USE` statement.
3. On the server only, create `config/config.php` from `config/config.example.php` and fill in the production block using the exact values from the control panel. Do not use `localhost` as the hosted database host, and never commit or share the production config.
4. Upload the application files using FTP or the InfinityFree File Manager into the site's `htdocs` directory. Do **not** upload `.idea/`, `.git/`, `tests/`, or `tools/`.
5. Enable/confirm HTTPS for the site and verify that the login page loads over `https://`. The session cookie uses the forwarded HTTPS protocol when served behind a proxy.

The SQL migrations assume you have already selected the correct database in phpMyAdmin. They do not select a fixed database name, so the same files work with the generated InfinityFree database name.

## Submission info

Live URL: `https://<your-site>.infinityfree.me/`

GitHub repo URL: `https://github.com/<your-username>/<your-repo>`

The base SQL file includes these account names and roles. Demo passwords are communicated privately and are not published in this README.

| Username | Role |
|---|---|
| `admin` | Administrator |
| `receptionist` | Receptionist |
| `doctor1` | Doctor (linked to doctor profile 1 by migration 02) |

`01_base_hosted.sql` seeds these accounts with `IsActive = 1`. Migration 05 sets `MustChangePassword = 1` for them on the hosted database; their seeded passwords remain the initial login credentials until changed, and protected APIs are blocked while a change is required. Locally, `tools/seed_passwords.php` can hash private values supplied through environment variables; it resets the flag and must never be run against the hosted database.

## Pre-deployment checklist

- Do not upload `tests/`, `tools/`, `.idea/`, or `.git/`.
- Confirm `config/config.php` exists only on the server and is gitignored.
- Confirm HTTPS works for the live site.

## Security notes

- Authenticated state-changing requests require the session CSRF token in `X-CSRF-Token`.
- Session cookies use strict mode, `HttpOnly`, `SameSite=Lax`, and `Secure` when HTTPS is detected. Sessions expire after 30 minutes without activity or 8 hours total.
- Login failures are counted in the database by normalized username and resolved client IP. Five failures cause a five-minute lock.
- Role checks and ownership checks are enforced by PHP on protected endpoints; hiding a link in the interface is not authorization.
- Delete `tests/` and `tools/` from production deployments. The scripts are CLI-only, but should not be hosted.
- Keep `config/config.php` private and excluded from version control.

## Public API

See [docs/API_CONTRACT.md](docs/API_CONTRACT.md) for all endpoints and response details. The public doctors endpoint is a read-only `GET` and does not require login:

```js
const response = await fetch('/api/public/doctors.php');
const result = await response.json();
if (!response.ok || !result.success) {
  throw new Error(result.message || 'Could not load doctors.');
}
console.log(result.data);
```

Example response:

```json
{
  "success": true,
  "data": [
    {
      "doctorId": 1,
      "firstName": "Ahmad",
      "lastName": "Khalil",
      "specialization": "Cardiology",
      "departmentName": "Cardiology"
    }
  ]
}
```

## Tests and manual acceptance checklist

Run the integration suites only from a local PHP CLI with cURL enabled and a disposable local/staging database. They create and delete test data; never point them at production:

Set `HMS_TEST_ADMIN_PASSWORD`, `HMS_TEST_RECEPTIONIST_PASSWORD`, and `HMS_TEST_DOCTOR_PASSWORD` in the CLI environment before running the standard suite; the advanced suite needs the admin and doctor variables. The runners have no default account passwords.

```text
php tests/run_tests.php http://localhost/Full-Stack-Hospital-Management-System
php tests/run_advanced_tests.php http://localhost/Full-Stack-Hospital-Management-System
```

Manual acceptance checks:

- Log in and log out as Administrator, Receptionist, and Doctor.
- Verify forbidden actions are rejected by the API for each role; confirm a Doctor sees only their own patients, appointments, and records.
- Create, search, update, and delete synthetic patients, appointments, doctors, departments, users, and medical records where each role is permitted.
- Complete an appointment, create and search its medical record, and verify that its status cannot be changed away from `Completed` and it cannot be deleted while the record exists.
- Call `GET /api/public/doctors.php` with `fetch()` without logging in; verify the public doctors page and its department/specialty filters.
- Block or disconnect the weather service and verify the dashboard displays its unavailable message.
- Check the responsive layout and touch targets at 360px, 768px, and 1024px viewport widths.

The API contract is documented in [docs/API_CONTRACT.md](docs/API_CONTRACT.md); schema changes are described in [docs/DB_CHANGES.md](docs/DB_CHANGES.md).
