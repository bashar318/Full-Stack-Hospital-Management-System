<?php
/**
 * POST /api/departments/create.php
 * Create a new department.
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
$name     = clean_str($in['departmentName'] ?? '');
$location = clean_str($in['location'] ?? '');
$phone    = clean_str($in['phone'] ?? '');

$errors = [];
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

$locParam   = $location !== '' ? $location : null;
$phoneParam = $phone !== '' ? $phone : null;

$conn = db_connect();
$stmt = mysqli_prepare(
    $conn,
    'INSERT INTO Department (DepartmentName, Location, Phone) VALUES (?, ?, ?)'
);
if (!$stmt) {
    json_db_error($conn);
}

mysqli_stmt_bind_param($stmt, 'sss', $name, $locParam, $phoneParam);
if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}

$newId = mysqli_insert_id($conn);
mysqli_stmt_close($stmt);

json_success([
    'departmentId'   => (int)$newId,
    'departmentName' => $name,
    'location'       => $locParam,
    'phone'          => $phoneParam,
], 201);