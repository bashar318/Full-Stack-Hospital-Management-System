<?php
/**
 * POST /api/users/create.php
 * Create a new system user and set MustChangePassword = 1.
 * Allowed roles: Administrator only
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';
require_once __DIR__ . '/../../includes/messages.php';

require_method('POST');
require_role(['Administrator']);
verify_csrf();

$in       = read_json_body();
$username = clean_str($in['username'] ?? '');
$fullName = clean_str($in['fullName'] ?? '');
$role     = clean_str($in['role'] ?? '');
$password = (string)($in['password'] ?? '');
$docRaw   = $in['doctorId'] ?? null;

$errors = [];
if ($err = validate_required_str($username, 'Username', 3, 50)) {
    $errors['username'] = $err;
} elseif (!preg_match('/^[A-Za-z0-9_.-]+$/', $username)) {
    $errors['username'] = 'Username may contain only letters, numbers, dots, hyphens, and underscores.';
}

if ($err = validate_required_str($fullName, 'Full name', 2, 120)) {
    $errors['fullName'] = $err;
}

if ($err = validate_enum($role, ['Administrator', 'Receptionist', 'Doctor'], 'Role')) {
    $errors['role'] = $err;
}

if ($err = validate_password_policy($password)) {
    $errors['password'] = $err;
}

$doctorId = null;
if ($role === 'Doctor') {
    if ($err = validate_positive_int($docRaw, 'Doctor profile')) {
        $errors['doctorId'] = 'A valid Doctor profile is required for the Doctor role.';
    } else {
        $doctorId = (int)$docRaw;
    }
} elseif ($docRaw !== null && $docRaw !== '') {
    $errors['doctorId'] = 'Doctor profile must only be assigned to users with the Doctor role.';
}

if (!empty($errors)) {
    json_error(MSG_VALIDATION_FAILED, 422, $errors);
}

$conn = db_connect();

if ($doctorId !== null) {
    $docRow = db_fetch_one($conn, 'SELECT DoctorID FROM Doctor WHERE DoctorID = ? LIMIT 1', 'i', [$doctorId]);
    if (!$docRow) {
        json_error('Referenced doctor profile does not exist.', 422, ['doctorId' => 'Doctor does not exist.']);
    }
}

$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = mysqli_prepare(
    $conn,
    'INSERT INTO Users (Username, PasswordHash, FullName, Role, DoctorID, IsActive, MustChangePassword)
     VALUES (?, ?, ?, ?, ?, 1, 1)'
);
if (!$stmt) {
    json_db_error($conn);
}

mysqli_stmt_bind_param($stmt, 'ssssi', $username, $hash, $fullName, $role, $doctorId);
if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt); // Maps duplicate Username or DoctorID (1062) -> 409
}

$newId = (int)mysqli_insert_id($conn);
mysqli_stmt_close($stmt);

json_success([
    'userId'             => $newId,
    'username'           => $username,
    'fullName'           => $fullName,
    'role'               => $role,
    'doctorId'           => $doctorId,
    'isActive'           => true,
    'mustChangePassword' => true,
], 201);