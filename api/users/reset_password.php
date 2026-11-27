<?php
/**
 * POST /api/users/reset_password.php
 * Admin password reset: sets new password hash and forces MustChangePassword = 1.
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

$in          = read_json_body();
$idRaw       = $in['id'] ?? $in['userId'] ?? null;
$newPassword = (string)($in['newPassword'] ?? '');

$errors = [];
if ($err = validate_positive_int($idRaw, 'User ID')) {
    $errors['id'] = $err;
}
if ($err = validate_password_policy($newPassword)) {
    $errors['newPassword'] = $err;
}

if (!empty($errors)) {
    json_error(MSG_VALIDATION_FAILED, 422, $errors);
}

$targetId = (int)$idRaw;
$conn     = db_connect();

$target = db_fetch_one($conn, 'SELECT UserID FROM Users WHERE UserID = ? LIMIT 1', 'i', [$targetId]);
if (!$target) {
    json_error(MSG_NOT_FOUND, 404);
}

$newHash = password_hash($newPassword, PASSWORD_DEFAULT);

$stmt = mysqli_prepare($conn, 'UPDATE Users SET PasswordHash = ?, MustChangePassword = 1 WHERE UserID = ?');
if (!$stmt) {
    json_db_error($conn);
}

mysqli_stmt_bind_param($stmt, 'si', $newHash, $targetId);
if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}
mysqli_stmt_close($stmt);

json_success(null);