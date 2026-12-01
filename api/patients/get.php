<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('GET');
$user = require_role(['Administrator', 'Receptionist', 'Doctor']);

$sessionDoctorId = null;
if ($user['role'] === 'Doctor') {
    $sessionDoctorId = isset($user['doctor_id']) ? (int) $user['doctor_id'] : 0;
    if ($sessionDoctorId <= 0) {
        json_error('Account not linked to a doctor profile.', 403);
    }
}

$id = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : false;
if (($id === false) or ($id <= 0)) {
    json_error('Validation failed.', 422, ['id' => 'Valid patient ID is required.']);
}

$conn = db_connect();
if ($user['role'] === 'Doctor') {
    $sql = 'SELECT p.PatientID, p.FirstName, p.LastName, p.DateOfBirth,
                   p.Gender, p.Phone, p.Email, p.Address, p.BloodType
            FROM Patient p
            WHERE p.PatientID = ?
              AND EXISTS (SELECT 1 FROM Appointment a WHERE a.PatientID = p.PatientID AND a.DoctorID = ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        json_db_error($conn, null);
    }
    mysqli_stmt_bind_param($stmt, 'ii', $id, $sessionDoctorId);
} else {
    $sql = 'SELECT p.PatientID, p.FirstName, p.LastName, p.DateOfBirth,
                   p.Gender, p.Phone, p.Email, p.Address, p.BloodType
            FROM Patient p
            WHERE p.PatientID = ?';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        json_db_error($conn, null);
    }
    mysqli_stmt_bind_param($stmt, 'i', $id);
}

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
    json_error('Patient not found.', 404);
}

json_success([
    'patientId'   => (int) $row['PatientID'],
    'firstName'   => $row['FirstName'],
    'lastName'    => $row['LastName'],
    'dateOfBirth' => $row['DateOfBirth'],
    'gender'      => $row['Gender'],
    'phone'       => $row['Phone'],
    'email'       => $row['Email'],
    'address'     => $row['Address'],
    'bloodType'   => $row['BloodType'],
], 200);