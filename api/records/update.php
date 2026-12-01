<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('POST');
$user = require_role(['Administrator', 'Doctor']);

$sessionDoctorId = null;
if ($user['role'] === 'Doctor') {
    $sessionDoctorId = isset($user['doctor_id']) ? (int) $user['doctor_id'] : 0;
    if ($sessionDoctorId <= 0) {
        json_error('Account not linked to a doctor profile.', 403);
    }
}

verify_csrf();
$in = read_json_body();

$id         = isset($in['id']) ? filter_var($in['id'], FILTER_VALIDATE_INT) : false;
$recordDate = isset($in['recordDate']) ? trim((string) $in['recordDate']) : '';
$symptoms   = isset($in['symptoms']) && trim((string) $in['symptoms']) !== '' ? trim((string) $in['symptoms']) : null;
$diagnosis  = isset($in['diagnosis']) && trim((string) $in['diagnosis']) !== '' ? trim((string) $in['diagnosis']) : null;
$treatment  = isset($in['treatment']) && trim((string) $in['treatment']) !== '' ? trim((string) $in['treatment']) : null;
$notes      = isset($in['notes']) && trim((string) $in['notes']) !== '' ? trim((string) $in['notes']) : null;

$errors = [];

if (($id === false) or ($id <= 0)) {
    $errors['id'] = 'Valid medical record ID is required.';
}

if ($recordDate === '') {
    $errors['recordDate'] = 'Record date is required.';
} else {
    $rdObj = DateTime::createFromFormat('Y-m-d', $recordDate);
    $rdErrors = DateTime::getLastErrors();
    $hasDateError = ($rdErrors !== false) && (($rdErrors['warning_count'] > 0) or ($rdErrors['error_count'] > 0));
    if (!$rdObj or $hasDateError or ($rdObj->format('Y-m-d') !== $recordDate)) {
        $errors['recordDate'] = 'Record date must be a valid date (YYYY-MM-DD).';
    }
}

if (($symptoms !== null) && (mb_strlen($symptoms) > 5000)) {
    $errors['symptoms'] = 'Symptoms must not exceed 5000 characters.';
}

if (($diagnosis !== null) && (mb_strlen($diagnosis) > 5000)) {
    $errors['diagnosis'] = 'Diagnosis must not exceed 5000 characters.';
}

if (($treatment !== null) && (mb_strlen($treatment) > 5000)) {
    $errors['treatment'] = 'Treatment must not exceed 5000 characters.';
}

if (($notes !== null) && (mb_strlen($notes) > 5000)) {
    $errors['notes'] = 'Notes must not exceed 5000 characters.';
}

if (!empty($errors)) {
    json_error('Validation failed.', 422, $errors);
}

$conn = db_connect();

$getSql = 'SELECT r.RecordID, r.PatientID,
                  CONCAT(p.FirstName, \' \', p.LastName) AS PatientName,
                  r.DoctorID,
                  CONCAT(d.FirstName, \' \', d.LastName) AS DoctorName,
                  r.AppointmentID, a.AppointmentDate
           FROM MedicalRecord r
           INNER JOIN Patient p ON r.PatientID = p.PatientID
           INNER JOIN Doctor d ON r.DoctorID = d.DoctorID
           INNER JOIN Appointment a ON r.AppointmentID = a.AppointmentID
           WHERE r.RecordID = ?';
$getStmt = mysqli_prepare($conn, $getSql);
if (!$getStmt) {
    json_db_error($conn, null);
}
mysqli_stmt_bind_param($getStmt, 'i', $id);
if (!mysqli_stmt_execute($getStmt)) {
    json_db_error($conn, $getStmt);
}
$getRes = mysqli_stmt_get_result($getStmt);
$existing = mysqli_fetch_assoc($getRes);
mysqli_stmt_free_result($getStmt);
mysqli_stmt_close($getStmt);

if (!$existing) {
    json_error('Medical record not found.', 404);
}

if (($user['role'] === 'Doctor') && ((int) $existing['DoctorID'] !== $sessionDoctorId)) {
    json_error('You can only update your own medical records.', 403);
}

$sql = 'UPDATE MedicalRecord
        SET RecordDate = ?, Symptoms = ?, Diagnosis = ?, Treatment = ?, Notes = ?
        WHERE RecordID = ?';
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    json_db_error($conn, null);
}

mysqli_stmt_bind_param(
    $stmt,
    'sssssi',
    $recordDate,
    $symptoms,
    $diagnosis,
    $treatment,
    $notes,
    $id
);

if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}
mysqli_stmt_close($stmt);

json_success([
    'recordId'        => (int) $id,
    'patientId'       => (int) $existing['PatientID'],
    'patientName'     => $existing['PatientName'],
    'doctorId'        => (int) $existing['DoctorID'],
    'doctorName'      => $existing['DoctorName'],
    'appointmentId'   => (int) $existing['AppointmentID'],
    'appointmentDate' => $existing['AppointmentDate'],
    'recordDate'      => $recordDate,
    'symptoms'        => $symptoms,
    'diagnosis'       => $diagnosis,
    'treatment'       => $treatment,
    'notes'           => $notes,
], 200);