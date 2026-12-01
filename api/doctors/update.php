<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('POST');
$user = require_role(['Administrator']);
verify_csrf();
$in = read_json_body();

$id             = isset($in['id']) ? filter_var($in['id'], FILTER_VALIDATE_INT) : false;
$firstName      = isset($in['firstName']) ? trim((string) $in['firstName']) : '';
$lastName       = isset($in['lastName']) ? trim((string) $in['lastName']) : '';
$specialization = isset($in['specialization']) ? trim((string) $in['specialization']) : '';
$phone          = isset($in['phone']) && trim((string) $in['phone']) !== '' ? trim((string) $in['phone']) : null;
$email          = isset($in['email']) && trim((string) $in['email']) !== '' ? trim((string) $in['email']) : null;
$departmentId   = isset($in['departmentId']) ? filter_var($in['departmentId'], FILTER_VALIDATE_INT) : false;

$errors = [];

if (($id === false) or ($id <= 0)) {
    $errors['id'] = 'Valid doctor ID is required.';
}

if ($firstName === '') {
    $errors['firstName'] = 'First name is required.';
} elseif (mb_strlen($firstName) > 50) {
    $errors['firstName'] = 'First name must not exceed 50 characters.';
}

if ($lastName === '') {
    $errors['lastName'] = 'Last name is required.';
} elseif (mb_strlen($lastName) > 50) {
    $errors['lastName'] = 'Last name must not exceed 50 characters.';
}

if ($specialization === '') {
    $errors['specialization'] = 'Specialization is required.';
} elseif (mb_strlen($specialization) > 100) {
    $errors['specialization'] = 'Specialization must not exceed 100 characters.';
}

if ($phone !== null) {
    if ((mb_strlen($phone) > 25) or !preg_match('/^[0-9+\-\s()]{5,25}$/', $phone)) {
        $errors['phone'] = 'Phone number format is invalid.';
    }
}

if ($email !== null) {
    if ((mb_strlen($email) > 120) or !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Email address format is invalid.';
    }
}

if (($departmentId === false) or ($departmentId <= 0)) {
    $errors['departmentId'] = 'Valid department ID is required.';
}

if (!empty($errors)) {
    json_error('Validation failed.', 422, $errors);
}

$conn = db_connect();

$docStmt = mysqli_prepare($conn, 'SELECT DoctorID FROM Doctor WHERE DoctorID = ?');
if (!$docStmt) {
    json_db_error($conn, null);
}
mysqli_stmt_bind_param($docStmt, 'i', $id);
if (!mysqli_stmt_execute($docStmt)) {
    json_db_error($conn, $docStmt);
}
$docRes = mysqli_stmt_get_result($docStmt);
$docExists = mysqli_fetch_assoc($docRes);
mysqli_stmt_free_result($docStmt);
mysqli_stmt_close($docStmt);

if (!$docExists) {
    json_error('Doctor not found.', 404);
}

$deptStmt = mysqli_prepare($conn, 'SELECT DepartmentName FROM Department WHERE DepartmentID = ?');
if (!$deptStmt) {
    json_db_error($conn, null);
}
mysqli_stmt_bind_param($deptStmt, 'i', $departmentId);
if (!mysqli_stmt_execute($deptStmt)) {
    json_db_error($conn, $deptStmt);
}
$deptRes = mysqli_stmt_get_result($deptStmt);
$deptRow = mysqli_fetch_assoc($deptRes);
mysqli_stmt_free_result($deptStmt);
mysqli_stmt_close($deptStmt);

if (!$deptRow) {
    json_error('Validation failed.', 422, ['departmentId' => 'Referenced department does not exist.']);
}

$sql = 'UPDATE Doctor
        SET FirstName = ?, LastName = ?, Specialization = ?,
            Phone = ?, Email = ?, DepartmentID = ?
        WHERE DoctorID = ?';
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    json_db_error($conn, null);
}

mysqli_stmt_bind_param(
    $stmt,
    'sssssii',
    $firstName,
    $lastName,
    $specialization,
    $phone,
    $email,
    $departmentId,
    $id
);

if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}
mysqli_stmt_close($stmt);

json_success([
    'doctorId'       => (int) $id,
    'firstName'      => $firstName,
    'lastName'       => $lastName,
    'specialization' => $specialization,
    'phone'          => $phone,
    'email'          => $email,
    'departmentId'   => (int) $departmentId,
    'departmentName' => $deptRow['DepartmentName'],
], 200);