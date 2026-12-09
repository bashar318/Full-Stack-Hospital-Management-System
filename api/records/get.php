<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('GET');
$user = require_role(['Administrator', 'Doctor']);

$sessionDoctorId = null;
if ($user['role'] === 'Doctor') {
    $sessionDoctorId = isset($user['doctor_id']) ? (int) $user['doctor_id'] : 0;
    if ($sessionDoctorId <= 0) {
        json_error('Account not linked to a doctor profile.', 403);
    }
}

$id = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : false;
if (($id === false) or ($id <= 0)) {
    json_error('Validation failed.', 422, ['id' => 'Valid medical record ID is required.']);
}

$conn = db_connect();
$sql = 'SELECT r.RecordID, r.PatientID,
               CONCAT(p.FirstName, \' \', p.LastName) AS PatientName,
               r.DoctorID,
               CONCAT(d.FirstName, \' \', d.LastName) AS DoctorName,
               r.AppointmentID, a.AppointmentDate,
               r.RecordDate, r.Symptoms, r.Diagnosis, r.Treatment, r.Notes
        FROM MedicalRecord r
        INNER JOIN Patient p ON r.PatientID = p.PatientID
        INNER JOIN Doctor d ON r.DoctorID = d.DoctorID
        INNER JOIN Appointment a ON r.AppointmentID = a.AppointmentID
        WHERE r.RecordID = ?';
if ($user['role'] === 'Doctor') {
    $sql .= ' AND r.DoctorID = ?';
}
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    json_db_error($conn, null);
}

if ($user['role'] === 'Doctor') {
    mysqli_stmt_bind_param($stmt, 'ii', $id, $sessionDoctorId);
} else {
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

if (!$row && $user['role'] === 'Doctor') {
    $existsStmt = mysqli_prepare($conn, 'SELECT 1 FROM MedicalRecord WHERE RecordID = ? LIMIT 1');
    if (!$existsStmt) {
        json_db_error($conn, null);
    }
    mysqli_stmt_bind_param($existsStmt, 'i', $id);
    if (!mysqli_stmt_execute($existsStmt)) {
        json_db_error($conn, $existsStmt);
    }
    $existsResult = mysqli_stmt_get_result($existsStmt);
    if (!$existsResult) {
        json_db_error($conn, $existsStmt);
    }
    $recordExists = mysqli_fetch_assoc($existsResult) !== null;
    mysqli_stmt_free_result($existsStmt);
    mysqli_stmt_close($existsStmt);
    if ($recordExists) {
        json_error('You do not have permission to view this medical record.', 403);
    }
}

if (!$row) {
    json_error('Medical record not found.', 404);
}

json_success([
    'recordId'        => (int) $row['RecordID'],
    'patientId'       => (int) $row['PatientID'],
    'patientName'     => $row['PatientName'],
    'doctorId'        => (int) $row['DoctorID'],
    'doctorName'      => $row['DoctorName'],
    'appointmentId'   => (int) $row['AppointmentID'],
    'appointmentDate' => $row['AppointmentDate'],
    'recordDate'      => $row['RecordDate'],
    'symptoms'        => $row['Symptoms'],
    'diagnosis'       => $row['Diagnosis'],
    'treatment'       => $row['Treatment'],
    'notes'           => $row['Notes'],
], 200);