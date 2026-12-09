# Changelog

## Hospital Management System frontend redesign

- `frontend/css/main.css` — Added the shared stylesheet entry point for the crimson/rose design system, importing the shared CSS in cascade order.
- `frontend/shared/auth-nav.js` — Centralized public and authenticated navigation, active-page semantics, role-based visibility, and accessible sidebar drawer controls.
- `frontend/shared/ui.js` — Added shared loading, toast, confirmation, and modal helpers with keyboard focus handling.
- `frontend/auth/login.html` — Added the split-screen login structure, password visibility control, and inline field feedback.
- `frontend/auth/login.js` — Added password visibility behavior, submit loading state, validation feedback, and clearer network/server errors.
- `frontend/dashboard/dashboard.html` — Added the compact welcome/KPI/quick-action/weather layout and password dialog.
- `frontend/dashboard/dashboard.js` — Added role-aware KPI counts, welcome details, compact weather handling, and password-dialog behavior.
- `frontend/patients/patients.html` — Added the patient list toolbar, table states, and grouped modal form.
- `frontend/patients/patients.js` — Added patient search/list rendering, modal form handling, and awaited delete confirmation.
- `frontend/appointments/appointments.html` — Added the appointment list toolbar, table states, and grouped modal form.
- `frontend/appointments/appointments.js` — Added appointment filtering/list rendering, modal form handling, and awaited delete confirmation.
- `frontend/records/records.html` — Added the records list toolbar, table states, and grouped modal form.
- `frontend/records/records.js` — Added record filtering/list rendering, modal form handling, awaited delete confirmation, and dashboard deep-link support.
- `frontend/doctors/doctors.html` — Added the doctors list toolbar, table states, and grouped modal form.
- `frontend/doctors/doctors.js` — Added doctor search/list rendering, modal form handling, and awaited delete confirmation.
- `frontend/departments/departments.html` — Added the department list toolbar, table states, and grouped modal form.
- `frontend/departments/departments.js` — Added department search/list rendering, modal form handling, and awaited delete confirmation.
- `frontend/users/users.html` — Added the user list toolbar, table states, and grouped account form.
- `frontend/users/users.js` — Updated user list rendering and role/status controls for the redesigned interface.
- `frontend/public/our-doctors.html` — Added the public directory search/filter controls and responsive card-grid structure.
- `frontend/public/our-doctors.js` — Added public doctor cards, initials avatars, department chips, and search/filter behavior.
- `CHANGELOG.md` — Documented the purpose of every file changed for this redesign.
