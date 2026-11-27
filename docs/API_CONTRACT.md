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