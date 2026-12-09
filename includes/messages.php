<?php
/**
 * Centralized user-facing messages and MySQL error code mappings.
 */

const MSG_INVALID_CREDENTIALS   = 'Invalid username or password.';
const MSG_ACCOUNT_INACTIVE      = 'Your account is inactive. Please contact an administrator.';
const MSG_UNAUTHORIZED          = 'Authentication required. Please log in.';
const MSG_SESSION_EXPIRED       = 'Your session has expired. Please log in again.';
const MSG_FORBIDDEN             = 'You do not have permission to perform this action.';
const MSG_PERMISSIONS_CHANGED   = 'Your permissions or account status changed. Please log in again.';
const MSG_MUST_CHANGE_PASSWORD  = 'You must change your password before accessing the system.';
const MSG_DOCTOR_NOT_LINKED     = 'Doctor account is not linked to a valid doctor profile.';
const MSG_CSRF_INVALID          = 'Invalid or missing security token. Please refresh and try again.';
const MSG_METHOD_NOT_ALLOWED    = 'HTTP method not allowed for this endpoint.';
const MSG_INVALID_JSON          = 'Invalid JSON payload.';
const MSG_VALIDATION_FAILED     = 'Validation failed. Please check your input.';
const MSG_NOT_FOUND             = 'The requested resource was not found.';
const MSG_TOO_MANY_ATTEMPTS     = 'Too many failed login attempts. Please try again later.';
const MSG_SERVER_ERROR          = 'An unexpected server error occurred.';

/**
 * Maps MySQL error numbers to HTTP status codes and user-friendly messages.
 *
 * @param int    $errno MySQL error number
 * @param string $error MySQL error text (used only to detect specific unique constraint names)
 * @return array{status: int, message: string}
 */
function map_db_error(int $errno, string $error = ''): array
{
    switch ($errno) {
        case 1062: // Duplicate entry
            $msg = 'A record with this unique value already exists.';
            if (stripos($error, 'Username') !== false) {
                $msg = 'This username is already taken.';
            } elseif (stripos($error, 'Email') !== false) {
                $msg = 'This email address is already registered.';
            } elseif (stripos($error, 'DepartmentName') !== false) {
                $msg = 'A department with this name already exists.';
            } elseif (stripos($error, 'AppointmentID') !== false) {
                $msg = 'A medical record already exists for this appointment.';
            } elseif (stripos($error, 'DoctorID') !== false) {
                $msg = 'This doctor profile is already linked to another user account.';
            }
            return ['status' => 409, 'message' => $msg];

        case 1451: // Cannot delete or update a parent row: a foreign key constraint fails
            if (stripos($error, 'fk_record_appointment') !== false) {
                return [
                    'status'  => 409,
                    'message' => 'This appointment has a medical record and cannot be deleted.'
                ];
            }
            return [
                'status'  => 409,
                'message' => 'Cannot delete: this record is referenced by other data in the system.'
            ];

        case 1452: // Cannot add or update a child row: a foreign key constraint fails
            return [
                'status'  => 422,
                'message' => 'Referenced department, doctor, patient, or appointment does not exist.'
            ];

        default:
            return [
                'status'  => 500,
                'message' => MSG_SERVER_ERROR
            ];
    }
}