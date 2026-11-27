<?php
/**
 * POST /api/auth/login.php
 * Authenticate user credentials, check active status, throttle failures, and initialize session.
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';
require_once __DIR__ . '/../../includes/messages.php';

require_method('POST');

$in       = read_json_body();
$username = clean_str($in['username'] ?? '');
$password = (string)($in['password'] ?? '');

if ($username === '' || $password === '') {
    json_error(MSG_INVALID_CREDENTIALS, 401);
}

// 1. Check login throttling before querying DB
check_login_throttle($username);

$conn = db_connect();
$user = db_fetch_one(
    $conn,
    'SELECT UserID, Username, PasswordHash, FullName, Role, DoctorID, IsActive, MustChangePassword
     FROM Users
     WHERE Username = ?
     LIMIT 1',
    's',
    [$username]
);

// 2. Verify user exists and password matches (using constant-time password_verify)
if (!$user || !password_verify($password, (string)$user['PasswordHash'])) {
    record_login_failure($username);
    json_error(MSG_INVALID_CREDENTIALS, 401);
}

// 3. Reject inactive accounts (generic message or clear inactive check without leaking details to unauthenticated guesses)
if (!(bool)$user['IsActive']) {
    record_login_failure($username);
    json_error(MSG_INVALID_CREDENTIALS, 401);
}

// 4. Success: clear failure counter, regenerate session ID to prevent session fixation
clear_login_failures($username);
start_secure_session();
session_regenerate_id(true);

$doctorId   = $user['DoctorID'] !== null ? (int)$user['DoctorID'] : null;
$mustChange = (bool)$user['MustChangePassword'];

$_SESSION['user_id']              = (int)$user['UserID'];
$_SESSION['role']                 = (string)$user['Role'];
$_SESSION['doctor_id']            = $doctorId;
$_SESSION['must_change_password'] = $mustChange;

// Generate fresh CSRF token for this authenticated session
unset($_SESSION['csrf_token']);
$csrfToken = get_csrf_token();

json_success([
    'user' => [
        'userId'             => (int)$user['UserID'],
        'username'           => (string)$user['Username'],
        'fullName'           => (string)$user['FullName'],
        'role'               => (string)$user['Role'],
        'doctorId'           => $doctorId,
        'mustChangePassword' => $mustChange,
    ],
    'csrfToken' => $csrfToken,
]);