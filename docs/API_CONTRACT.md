# SWER353 Hospital Management System — API Contract

All endpoints return JSON (`Content-Type: application/json; charset=utf-8`):
- **Success:** `{"success": true, "data": ...}`
- **Failure:** `{"success": false, "message": "...", "errors": {"field": "message"}}` (`errors` optional)
- **HTTP Status Codes:**
  - `200` OK
  - `201` Created
  - `400` Bad Request / Invalid JSON
  - `401` Unauthenticated / Session Invalidated
  - `403` Forbidden / CSRF Invalid / MustChangePassword Active
  - `404` Not Found
  - `405` Method Not Allowed
  - `409` Conflict (Duplicate unique value, FK restriction, or Appointment conflict)
  - `422` Validation Error / Invalid Reference
  - `429` Too Many Login Attempts
  - `500` Internal Server Error
- **CSRF Protection:** All authenticated `POST` requests must include the `X-CSRF-Token` header returned by `login.php` and `me.php`.

---

## 1. Authentication (`/api/auth/*`)

### `POST /api/auth/login.php`
- **Auth:** Public
- **Body:** `{"username": "admin", "password": "Admin1234"}`
- **Response (200):**
  ```json
  {
    "success": true,
    "data": {
      "user": {
        "userId": 1,
        "username": "admin",
        "fullName": "System Administrator",
        "role": "Administrator",
        "doctorId": null,
        "mustChangePassword": false
      },
      "csrfToken": "<64-char-hex>"
    }
  }
  ```
- **Errors:** `401` Invalid credentials or inactive account, `422` Validation failed, `429` Too many failed attempts

### `POST /api/auth/logout.php`
- **Auth:** Authenticated *(Requires `X-CSRF-Token`)*
- **Body:** `{}` *(optional)*
- **Response (200):** `{"success": true, "data": null}`

### `GET /api/auth/me.php`
- **Auth:** Authenticated
- **Response (200):** Same `user` object and `csrfToken` as `login.php`.
- **Errors:** `401` Not logged in or session invalidated

### `POST /api/auth/change_password.php`
- **Auth:** Authenticated *(Allowed even when `mustChangePassword` is `true`; requires `X-CSRF-Token`)*
- **Body:** `{"currentPassword": "...", "newPassword": "..."}`
- **Response (200):** `{"success": true, "data": null}`
- **Errors:** `401` Wrong current password, `422` Password policy violation (8–72 bytes, at least 1 letter and 1 digit)

---

## 2. Departments (`/api/departments/*`)

### `GET /api/departments/list.php`
- **Auth:** Administrator, Receptionist, Doctor
- **Query:** `?q=<id-or-name>` *(optional)*
- **Response (200):**
  ```json
  {
    "success": true,
    "data": [
      {
        "departmentId": 1,
        "departmentName": "Cardiology",
        "location": "Building A, Floor 2",
        "phone": "02-274-1001"
      }
    ]
  }
  ```

### `GET /api/departments/get.php`
- **Auth:** Administrator, Receptionist, Doctor
- **Query:** `?id=<departmentId>`
- **Response (200):** Single department object.
- **Errors:** `404` Department not found, `422` Invalid ID

### `POST /api/departments/create.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:** `{"departmentName": "Cardiology", "location": "Building A, Floor 2", "phone": "02-274-1001"}`
- **Response (201):** Created department object with `departmentId`.
- **Errors:** `403` Forbidden, `409` Duplicate department name, `422` Validation failed

### `POST /api/departments/update.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:** `{"id": 1, "departmentName": "Cardiology", "location": "Building A, Floor 2", "phone": "02-274-1001"}`
- **Response (200):** Updated department object.
- **Errors:** `403` Forbidden, `404` Department not found, `409` Duplicate department name, `422` Validation failed

### `POST /api/departments/delete.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:** `{"id": 1}`
- **Response (200):** `{"success": true, "data": {"departmentId": 1}}`
- **Errors:** `403` Forbidden, `404` Department not found, `409` Referenced by existing doctors

---

## 3. Patients (`/api/patients/*`)

### `GET /api/patients/list.php`
- **Auth:** Administrator, Receptionist, Doctor *(Doctor sees only patients with ≥1 appointment with their `DoctorID`)*
- **Query:** `?q=<id-or-name>` *(optional)*
- **Response (200):**
  ```json
  {
    "success": true,
    "data": [
      {
        "patientId": 1,
        "firstName": "Tariq",
        "lastName": "Zaidan",
        "dateOfBirth": "1973-02-02",
        "gender": "Male",
        "phone": "059-600-0001",
        "email": "patient1@example.test",
        "address": "Bethlehem, Palestine",
        "bloodType": "A+"
      }
    ]
  }
  ```

### `GET /api/patients/get.php`
- **Auth:** Administrator, Receptionist, Doctor *(Doctor restricted to own patients; returns `404` otherwise)*
- **Query:** `?id=<patientId>`
- **Response (200):**
  ```json
  {
    "success": true,
    "data": {
      "patientId": 1,
      "firstName": "Tariq",
      "lastName": "Zaidan",
      "dateOfBirth": "1973-02-02",
      "gender": "Male",
      "phone": "059-600-0001",
      "email": "patient1@example.test",
      "address": "Bethlehem, Palestine",
      "bloodType": "A+"
    }
  }
  ```
- **Errors:** `404` Patient not found, `422` Invalid ID

### `POST /api/patients/create.php`
- **Auth:** Administrator, Receptionist *(Requires `X-CSRF-Token`)*
- **Body:**
  ```json
  {
    "firstName": "Tariq",
    "lastName": "Zaidan",
    "dateOfBirth": "1973-02-02",
    "gender": "Male",
    "phone": "059-600-0001",
    "email": "patient1@example.test",
    "address": "Bethlehem, Palestine",
    "bloodType": "A+"
  }
  ```
- **Response (201):** Returns created patient object with `patientId`.
- **Errors:** `403` Forbidden, `409` Duplicate email, `422` Validation failed

### `POST /api/patients/update.php`
- **Auth:** Administrator, Receptionist *(Requires `X-CSRF-Token`)*
- **Body:**
  ```json
  {
    "id": 1,
    "firstName": "Tariq",
    "lastName": "Zaidan",
    "dateOfBirth": "1973-02-02",
    "gender": "Male",
    "phone": "059-600-0001",
    "email": "patient1@example.test",
    "address": "Bethlehem, Palestine",
    "bloodType": "A+"
  }
  ```
- **Response (200):** Returns updated patient object.
- **Errors:** `403` Forbidden, `404` Patient not found, `409` Duplicate email, `422` Validation failed

### `POST /api/patients/delete.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:** `{"id": 1}`
- **Response (200):**
  ```json
  {
    "success": true,
    "data": {
      "patientId": 1
    }
  }
  ```
- **Errors:** `403` Forbidden, `404` Patient not found, `409` Referenced by existing appointments

---

## 4. Doctors (`/api/doctors/*`)

### `GET /api/doctors/list.php`
- **Auth:** Administrator, Receptionist, Doctor
- **Query:** `?q=<id-or-name>` *(optional)*
- **Response (200):**
  ```json
  {
    "success": true,
    "data": [
      {
        "doctorId": 1,
        "firstName": "Ahmad",
        "lastName": "Khalil",
        "specialization": "Cardiology",
        "phone": "059-500-0001",
        "email": "doctor1@example.test",
        "departmentId": 1,
        "departmentName": "Cardiology"
      }
    ]
  }
  ```

### `GET /api/doctors/get.php`
- **Auth:** Administrator, Receptionist, Doctor
- **Query:** `?id=<doctorId>`
- **Response (200):**
  ```json
  {
    "success": true,
    "data": {
      "doctorId": 1,
      "firstName": "Ahmad",
      "lastName": "Khalil",
      "specialization": "Cardiology",
      "phone": "059-500-0001",
      "email": "doctor1@example.test",
      "departmentId": 1,
      "departmentName": "Cardiology"
    }
  }
  ```
- **Errors:** `404` Doctor not found, `422` Invalid ID

### `POST /api/doctors/create.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:**
  ```json
  {
    "firstName": "Ahmad",
    "lastName": "Khalil",
    "specialization": "Cardiology",
    "phone": "059-500-0001",
    "email": "doctor1@example.test",
    "departmentId": 1
  }
  ```
- **Response (201):** Returns created doctor object including `departmentName`.
- **Errors:** `403` Forbidden, `409` Duplicate email, `422` Validation failed or invalid `departmentId`

### `POST /api/doctors/update.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:**
  ```json
  {
    "id": 1,
    "firstName": "Ahmad",
    "lastName": "Khalil",
    "specialization": "Cardiology",
    "phone": "059-500-0001",
    "email": "doctor1@example.test",
    "departmentId": 1
  }
  ```
- **Response (200):** Returns updated doctor object including `departmentName`.
- **Errors:** `403` Forbidden, `404` Doctor not found, `409` Duplicate email, `422` Validation failed

### `POST /api/doctors/delete.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:** `{"id": 1}`
- **Response (200):**
  ```json
  {
    "success": true,
    "data": {
      "doctorId": 1
    }
  }
  ```
- **Errors:** `403` Forbidden, `404` Doctor not found, `409` Referenced by appointments, medical records, or a linked user account

---

## 5. Appointments (`/api/appointments/*`)

### `GET /api/appointments/list.php`
- **Auth:** Administrator, Receptionist, Doctor *(Doctor sees only own appointments)*
- **Query:** `?patient=<id-or-name>&doctor=<id-or-name>&dateFrom=YYYY-MM-DD&dateTo=YYYY-MM-DD&status=<Scheduled|Completed|Cancelled>` *(all optional)*
- **Response (200):**
  ```json
  {
    "success": true,
    "data": [
      {
        "appointmentId": 1,
        "patientId": 1,
        "patientName": "Tariq Zaidan",
        "doctorId": 1,
        "doctorName": "Ahmad Khalil",
        "appointmentDate": "2026-05-10 10:00:00",
        "reason": "Routine Checkup",
        "status": "Scheduled"
      }
    ]
  }
  ```
- **Errors:** `422` Invalid filter format

### `GET /api/appointments/get.php`
- **Auth:** Administrator, Receptionist, Doctor *(Doctor restricted to own appointments; `403` otherwise)*
- **Query:** `?id=<appointmentId>`
- **Response (200):**
  ```json
  {
    "success": true,
    "data": {
      "appointmentId": 1,
      "patientId": 1,
      "patientName": "Tariq Zaidan",
      "doctorId": 1,
      "doctorName": "Ahmad Khalil",
      "appointmentDate": "2026-05-10 10:00:00",
      "reason": "Routine Checkup",
      "status": "Scheduled"
    }
  }
  ```
- **Errors:** `403` Forbidden, `404` Appointment not found, `422` Invalid ID

### `POST /api/appointments/create.php`
- **Auth:** Administrator, Receptionist *(Requires `X-CSRF-Token`)*
- **Body:**
  ```json
  {
    "patientId": 1,
    "doctorId": 1,
    "appointmentDate": "2026-05-10 10:00:00",
    "reason": "Routine Checkup",
    "status": "Scheduled"
  }
  ```
- **Response (201):** Returns created appointment object joined with `patientName` and `doctorName`.
- **Errors:** `403` Forbidden, `409` Schedule conflict (same doctor and datetime with non-cancelled status), `422` Validation failed or missing patient/doctor

### `POST /api/appointments/update.php`
- **Auth:** Administrator, Receptionist *(Requires `X-CSRF-Token`)*
- **Body:**
  ```json
  {
    "id": 1,
    "patientId": 1,
    "doctorId": 1,
    "appointmentDate": "2026-05-10 11:00:00",
    "reason": "Follow-up",
    "status": "Scheduled"
  }
  ```
- **Response (200):** Returns updated appointment object.
- **Errors:** `403` Forbidden, `404` Appointment not found, `409` Schedule conflict, `422` Validation failed

### `POST /api/appointments/set_status.php`
- **Auth:** Administrator, Receptionist, Doctor *(Doctor restricted to own appointments; requires `X-CSRF-Token`)*
- **Body:**
  ```json
  {
    "id": 1,
    "status": "Completed"
  }
  ```
- **Response (200):**
  ```json
  {
    "success": true,
    "data": {
      "appointmentId": 1,
      "status": "Completed"
    }
  }
  ```
- **Errors:** `403` Forbidden, `404` Appointment not found, `409` Schedule conflict when re-activating a cancelled appointment, `422` Invalid status

### `POST /api/appointments/delete.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:** `{"id": 1}`
- **Response (200):**
  ```json
  {
    "success": true,
    "data": {
      "appointmentId": 1
    }
  }
  ```
- **Errors:** `403` Forbidden, `404` Appointment not found, `409` Referenced by an existing medical record

---

## 6. Medical Records (`/api/records/*`)

### `GET /api/records/list.php`
- **Auth:** Administrator, Doctor *(Receptionist forbidden `403`; Doctor sees only own records)*
- **Query:** `?patient=<id-or-name>&appointment=<appointmentId>&q=<search-text>` *(all optional)*
- **Response (200):**
  ```json
  {
    "success": true,
    "data": [
      {
        "recordId": 1,
        "patientId": 1,
        "patientName": "Tariq Zaidan",
        "doctorId": 1,
        "doctorName": "Ahmad Khalil",
        "appointmentId": 1,
        "appointmentDate": "2026-05-10 10:00:00",
        "recordDate": "2026-05-10",
        "symptoms": "Mild chest pain",
        "diagnosis": "Stable angina",
        "treatment": "Medication prescribed",
        "notes": "Follow up in 2 weeks"
      }
    ]
  }
  ```
- **Errors:** `403` Forbidden, `422` Invalid appointment filter

### `GET /api/records/get.php`
- **Auth:** Administrator, Doctor *(Receptionist forbidden `403`; Doctor restricted to own records)*
- **Query:** `?id=<recordId>`
- **Response (200):**
  ```json
  {
    "success": true,
    "data": {
      "recordId": 1,
      "patientId": 1,
      "patientName": "Tariq Zaidan",
      "doctorId": 1,
      "doctorName": "Ahmad Khalil",
      "appointmentId": 1,
      "appointmentDate": "2026-05-10 10:00:00",
      "recordDate": "2026-05-10",
      "symptoms": "Mild chest pain",
      "diagnosis": "Stable angina",
      "treatment": "Medication prescribed",
      "notes": "Follow up in 2 weeks"
    }
  }
  ```
- **Errors:** `403` Forbidden, `404` Medical record not found, `422` Invalid ID

### `POST /api/records/create.php`
- **Auth:** Administrator, Doctor *(Receptionist forbidden `403`; `DoctorID` enforced from session for doctors; requires `X-CSRF-Token`)*
- **Body:**
  ```json
  {
    "appointmentId": 1,
    "patientId": 1,
    "doctorId": 1,
    "recordDate": "2026-05-10",
    "symptoms": "Mild chest pain",
    "diagnosis": "Stable angina",
    "treatment": "Medication prescribed",
    "notes": "Follow up in 2 weeks"
  }
  ```
- **Response (201):** Returns created medical record object.
- **Errors:** `403` Forbidden or appointment belongs to another doctor, `409` Medical record already exists for this appointment, `422` Patient/Doctor ID does not match the appointment or validation failed

### `POST /api/records/update.php`
- **Auth:** Administrator, Doctor *(Receptionist forbidden `403`; Doctor restricted to own records; requires `X-CSRF-Token`)*
- **Body:**
  ```json
  {
    "id": 1,
    "recordDate": "2026-05-10",
    "symptoms": "Updated symptoms",
    "diagnosis": "Updated diagnosis",
    "treatment": "Updated treatment",
    "notes": "Updated notes"
  }
  ```
- **Response (200):** Returns updated medical record object.
- **Errors:** `403` Forbidden, `404` Medical record not found, `422` Validation failed

### `POST /api/records/delete.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:** `{"id": 1}`
- **Response (200):**
  ```json
  {
    "success": true,
    "data": {
      "recordId": 1
    }
  }
  ```
- **Errors:** `403` Forbidden, `404` Medical record not found

---

## 7. Users (`/api/users/*`)

### `GET /api/users/list.php`
- **Auth:** Administrator
- **Query:** `?q=<id-username-or-name>` *(optional)*
- **Response (200):** Array of user objects (`userId`, `username`, `fullName`, `role`, `doctorId`, `isActive`, `mustChangePassword`, `createdAt`). Never includes `PasswordHash`.

### `POST /api/users/create.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:** `{"username": "...", "fullName": "...", "role": "Doctor", "doctorId": 2, "password": "..."}`
- **Response (201):** Created user object (`mustChangePassword` set to `true`).
- **Errors:** `403` Forbidden, `409` Duplicate username or `doctorId` already linked, `422` Validation failed

### `POST /api/users/set_role.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:** `{"id": 2, "role": "Receptionist", "doctorId": null}`
- **Response (200):** Updated user object.
- **Errors:** `403` Forbidden, `404` User not found, `409` Cannot demote last active administrator or duplicate `doctorId`, `422` Validation failed

### `POST /api/users/set_active.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:** `{"id": 2, "isActive": false}`
- **Response (200):** Updated user object.
- **Errors:** `403` Forbidden, `404` User not found, `409` Cannot deactivate self or last active administrator

### `POST /api/users/reset_password.php`
- **Auth:** Administrator *(Requires `X-CSRF-Token`)*
- **Body:** `{"id": 2, "newPassword": "..."}`
- **Response (200):** `{"success": true, "data": null}` *(Sets `mustChangePassword = true`)*
- **Errors:** `403` Forbidden, `404` User not found, `422` Password policy violation

---

## 8. Public API (`/api/public/*`)

### `GET /api/public/doctors.php`
- **Auth:** Public *(GET only; non-GET returns `405`)*
- **Response (200):**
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

### `GET /api/public/departments.php`
- **Auth:** Public *(GET only; non-GET returns `405`)*
- **Response (200):**
  ```json
  {
    "success": true,
    "data": [
      {
        "departmentId": 1,
        "departmentName": "Cardiology",
        "location": "Building A, Floor 2"
      }
    ]
  }
  ```