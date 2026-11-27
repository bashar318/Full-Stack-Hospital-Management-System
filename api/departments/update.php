<?php
/**
 * POST /api/departments/update.php
 * Update an existing department.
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
$idRaw    = $in['id'] ?? $in['departmentId'] ?? null;
$name     = clean_str($in['departmentName'] ?? '');
$location = clean_str($in['location'] ?? '');
$phone    = clean_str($in['phone'] ?? '');

$errors = [];
if ($err = validate_positive_int($idRaw, 'Department ID')) {
    $errors['id'] = $err;
}
if ($err = validate_required_str($name, 'Department name', 2, 100)) {
    $errors['departmentName'] = $err;
}
if ($err = validate_optional_str($location, 'Location', 100)) {
    $errors['location'] = $err;
}
if ($err = validate_phone($phone, false)) {
    $errors['phone'] = $err;
}

if (!empty($errors)) {
    json_error(MSG_VALIDATION_FAILED, 422, $errors);
}

$id         = (int)$idRaw;
$locParam   = $location !== '' ? $location : null;
$phoneParam = $phone !== '' ? $phone : null;

$conn = db_connect();

// Verify record exists first so updating with unchanged values doesn't falsely look like 404
$existing = db_fetch_one(
    $conn,
    'SELECT DepartmentID FROM Department WHERE DepartmentID = ? LIMIT 1',
    'i',
    [$id]
);
if (!$existing) {
    json_error(MSG_NOT_FOUND, 404);
}

$stmt = mysqli_prepare(
    $conn,
    'UPDATE Department SET DepartmentName = ?, Location = ?, Phone = ? WHERE DepartmentID = ?'
);
if (!$stmt) {
    json_db_error($conn);
}

mysqli_stmt_bind_param($stmt, 'sssi', $name, $locParam, $phoneParam, $id);
if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}
mysqli_stmt_close($stmt);

json_success([
    'departmentId'   => $id,
    'departmentName' => $name,
    'location'       => $locParam,
    'phone'          => $phoneParam,
]);