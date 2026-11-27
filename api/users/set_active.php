<?php
/**
 * POST /api/users/set_active.php
 * Activate or deactivate a user account.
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

$in       = read_json_body();
$idRaw    = $in['id'] ?? $in['userId'] ?? null;
$isActive = $in['isActive'] ?? null;

$errors = [];
if ($err = validate_positive_int($idRaw, 'User ID')) {
    $errors['id'] = $err;
}
if (!is_bool($isActive) && $isActive !== 0 && $isActive !== 1 && $isActive !== '0' && $isActive !== '1') {
    $errors['isActive'] = 'Valid boolean isActive flag is required.';
}

if (!empty($errors)) {
    json_error(MSG_VALIDATION_FAILED, 422, $errors);
}

$targetId    = (int)$idRaw;
$activeFlag  = (bool)$isActive;
$activeInt   = $activeFlag ? 1 : 0;

if ($targetId === $admin['user_id'] && !$activeFlag) {
    json_error('You cannot deactivate your own account.', 409);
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

// Prevent deactivating the last active administrator
if ($target['Role'] === 'Administrator' && (bool)$target['IsActive'] && !$activeFlag) {
    $countRow = db_fetch_one(
        $conn,
        "SELECT COUNT(*) AS cnt FROM Users WHERE Role = 'Administrator' AND IsActive = 1"
    );
    if ((int)($countRow['cnt'] ?? 0) <= 1) {
        json_error('Cannot deactivate the last active administrator.', 409);
    }
}

$stmt = mysqli_prepare($conn, 'UPDATE Users SET IsActive = ? WHERE UserID = ?');
if (!$stmt) {
    json_db_error($conn);
}

mysqli_stmt_bind_param($stmt, 'ii', $activeInt, $targetId);
if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}
mysqli_stmt_close($stmt);

json_success([
    'userId'   => $targetId,
    'isActive' => $activeFlag,
]);