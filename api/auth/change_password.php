<?php
/**
 * POST /api/auth/change_password.php
 * Change the logged-in user's own password and clear MustChangePassword flag.
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';
require_once __DIR__ . '/../../includes/messages.php';

require_method('POST');

// Allow users who are forced to change their password
$user = require_login(true);
verify_csrf();

$in              = read_json_body();
$currentPassword = (string)($in['currentPassword'] ?? '');
$newPassword     = (string)($in['newPassword'] ?? '');

$errors = [];
if ($currentPassword === '') {
    $errors['currentPassword'] = 'Current password is required.';
}

$policyError = validate_password_policy($newPassword);
if ($policyError !== null) {
    $errors['newPassword'] = $policyError;
} elseif ($currentPassword === $newPassword) {
    $errors['newPassword'] = 'New password must be different from your current password.';
}

if (!empty($errors)) {
    json_error(MSG_VALIDATION_FAILED, 422, $errors);
}

$conn = db_connect();
$row  = db_fetch_one(
    $conn,
    'SELECT PasswordHash FROM Users WHERE UserID = ? LIMIT 1',
    'i',
    [$user['user_id']]
);

if (!$row || !password_verify($currentPassword, (string)$row['PasswordHash'])) {
    json_error('Current password is incorrect.', 422, [
        'currentPassword' => 'Current password is incorrect.'
    ]);
}

$newHash = password_hash($newPassword, PASSWORD_DEFAULT);

$stmt = mysqli_prepare(
    $conn,
    'UPDATE Users SET PasswordHash = ?, MustChangePassword = 0 WHERE UserID = ?'
);
if (!$stmt) {
    json_db_error($conn);
}

mysqli_stmt_bind_param($stmt, 'si', $newHash, $user['user_id']);
if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}
mysqli_stmt_close($stmt);

// Regenerate session ID and clear MustChangePassword flag in session
session_regenerate_id(true);
$_SESSION['must_change_password'] = false;

json_success(null);