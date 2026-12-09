<?php
/**
 * POST /api/auth/login.php
 * Authenticate user credentials, apply database-backed throttling, and initialize session.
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

// The throttle transaction holds the username/IP row lock through credential verification.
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

$dummyPasswordHash = '$2y$10$bRiNk/AH8Ru/aTuUZfnsOOqac.YCOnaomk1ShaTeDbjzPCT2udi6O';
$passwordMatches = password_verify(
    $password,
    $user ? (string) $user['PasswordHash'] : $dummyPasswordHash
);
if (!$user || !$passwordMatches) {
    record_login_failure($username);
    json_error(MSG_INVALID_CREDENTIALS, 401);
}

// Reject inactive accounts without revealing whether the username exists.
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
$_SESSION['created_at']            = time();
$_SESSION['last_activity']         = $_SESSION['created_at'];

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