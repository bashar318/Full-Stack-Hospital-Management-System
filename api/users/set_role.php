<?php
/**
 * POST /api/users/set_role.php
 * Update a user's Role (and DoctorID link when applicable).
 * Allowed roles: Administrator only
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';
require_once __DIR__ . '/../../includes/messages.php';

require_method('POST');
$admin = require_role(['Administrator']);
verify_csrf();

$in     = read_json_body();
$idRaw  = $in['id'] ?? $in['userId'] ?? null;
$role   = clean_str($in['role'] ?? '');
$docRaw = $in['doctorId'] ?? null;

$errors = [];
if ($err = validate_positive_int($idRaw, 'User ID')) {
    $errors['id'] = $err;
}
if ($err = validate_enum($role, ['Administrator', 'Receptionist', 'Doctor'], 'Role')) {
    $errors['role'] = $err;
}

$doctorId = null;
if ($role === 'Doctor') {
    if ($err = validate_positive_int($docRaw, 'Doctor profile')) {
        $errors['doctorId'] = 'A valid Doctor profile is required for the Doctor role.';
    } else {
        $doctorId = (int)$docRaw;
    }
} elseif ($docRaw !== null && $docRaw !== '') {
    $errors['doctorId'] = 'Doctor profile must be cleared for non-Doctor roles.';
}

if (!empty($errors)) {
    json_error(MSG_VALIDATION_FAILED, 422, $errors);
}

$targetId = (int)$idRaw;
if ($targetId === $admin['user_id'] && $role !== 'Administrator') {
    json_error('You cannot remove your own Administrator role.', 409);
}

$conn   = db_connect();
$target = db_fetch_one(
    $conn,
    'SELECT UserID, Role, IsActive FROM Users WHERE UserID = ? LIMIT 1',
    'i',
    [$targetId]
);
if (!$target) {
    json_error(MSG_NOT_FOUND, 404);
}

// Prevent demoting the last active administrator
if ($target['Role'] === 'Administrator' && $role !== 'Administrator' && (bool)$target['IsActive']) {
    $countRow = db_fetch_one(
        $conn,
        "SELECT COUNT(*) AS cnt FROM Users WHERE Role = 'Administrator' AND IsActive = 1"
    );
    if ((int)($countRow['cnt'] ?? 0) <= 1) {
        json_error('Cannot demote the last active administrator.', 409);
    }
}

if ($doctorId !== null) {
    $docRow = db_fetch_one($conn, 'SELECT DoctorID FROM Doctor WHERE DoctorID = ? LIMIT 1', 'i', [$doctorId]);
    if (!$docRow) {
        json_error('Referenced doctor profile does not exist.', 422, ['doctorId' => 'Doctor does not exist.']);
    }
}

$stmt = mysqli_prepare($conn, 'UPDATE Users SET Role = ?, DoctorID = ? WHERE UserID = ?');
if (!$stmt) {
    json_db_error($conn);
}

mysqli_stmt_bind_param($stmt, 'sii', $role, $doctorId, $targetId);
if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}
mysqli_stmt_close($stmt);

json_success([
    'userId'   => $targetId,
    'role'     => $role,
    'doctorId' => $doctorId,
]);