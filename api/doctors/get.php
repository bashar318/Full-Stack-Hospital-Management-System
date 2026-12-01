<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('GET');
$user = require_role(['Administrator', 'Receptionist', 'Doctor']);

$id = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : false;
if (($id === false) or ($id <= 0)) {
    json_error('Validation failed.', 422, ['id' => 'Valid doctor ID is required.']);
}

$conn = db_connect();
$sql = 'SELECT d.DoctorID, d.FirstName, d.LastName, d.Specialization,
               d.Phone, d.Email, d.DepartmentID, dept.DepartmentName
        FROM Doctor d
        INNER JOIN Department dept ON d.DepartmentID = dept.DepartmentID
        WHERE d.DoctorID = ?';
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    json_db_error($conn, null);
}

mysqli_stmt_bind_param($stmt, 'i', $id);
if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}

$result = mysqli_stmt_get_result($stmt);
if (!$result) {
    json_db_error($conn, $stmt);
}

$row = mysqli_fetch_assoc($result);
mysqli_stmt_free_result($stmt);
mysqli_stmt_close($stmt);

if (!$row) {
    json_error('Doctor not found.', 404);
}

json_success([
    'doctorId'       => (int) $row['DoctorID'],
    'firstName'      => $row['FirstName'],
    'lastName'       => $row['LastName'],
    'specialization' => $row['Specialization'],
    'phone'          => $row['Phone'],
    'email'          => $row['Email'],
    'departmentId'   => (int) $row['DepartmentID'],
    'departmentName' => $row['DepartmentName'],
], 200);