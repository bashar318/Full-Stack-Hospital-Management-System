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

$appointmentId = isset($in['appointmentId']) ? filter_var($in['appointmentId'], FILTER_VALIDATE_INT) : false;
$patientId     = isset($in['patientId']) ? filter_var($in['patientId'], FILTER_VALIDATE_INT) : null;
$bodyDoctorId  = isset($in['doctorId']) ? filter_var($in['doctorId'], FILTER_VALIDATE_INT) : false;
$recordDate    = isset($in['recordDate']) ? trim((string) $in['recordDate']) : '';

$symptoms  = isset($in['symptoms']) && trim((string) $in['symptoms']) !== '' ? trim((string) $in['symptoms']) : null;
$diagnosis = isset($in['diagnosis']) && trim((string) $in['diagnosis']) !== '' ? trim((string) $in['diagnosis']) : null;
$treatment = isset($in['treatment']) && trim((string) $in['treatment']) !== '' ? trim((string) $in['treatment']) : null;
$notes     = isset($in['notes']) && trim((string) $in['notes']) !== '' ? trim((string) $in['notes']) : null;

$errors = [];

if (($appointmentId === false) or ($appointmentId <= 0)) {
    $errors['appointmentId'] = 'Valid appointment ID is required.';
}

if (($patientId !== null) && (($patientId === false) or ($patientId <= 0))) {
    $errors['patientId'] = 'Valid patient ID is required when provided.';
}

if (isset($in['doctorId']) && (($bodyDoctorId === false) or ($bodyDoctorId <= 0))) {
    $errors['doctorId'] = 'Valid doctor ID is required when provided.';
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
if (!mysqli_begin_transaction($conn)) {
    json_db_error($conn);
}

$apptSql = 'SELECT a.AppointmentID, a.PatientID, a.DoctorID, a.AppointmentDate, a.Status,
                   CONCAT(p.FirstName, \' \', p.LastName) AS PatientName,
                   CONCAT(d.FirstName, \' \', d.LastName) AS DoctorName
            FROM Appointment a
            INNER JOIN Patient p ON a.PatientID = p.PatientID
            INNER JOIN Doctor d ON a.DoctorID = d.DoctorID
            WHERE a.AppointmentID = ?
            FOR UPDATE';
$apptStmt = mysqli_prepare($conn, $apptSql);
if (!$apptStmt) {
    json_db_error($conn, null);
}
mysqli_stmt_bind_param($apptStmt, 'i', $appointmentId);
if (!mysqli_stmt_execute($apptStmt)) {
    json_db_error($conn, $apptStmt);
}
$apptRes = mysqli_stmt_get_result($apptStmt);
$apptRow = mysqli_fetch_assoc($apptRes);
mysqli_stmt_free_result($apptStmt);
mysqli_stmt_close($apptStmt);

if (!$apptRow) {
    mysqli_rollback($conn);
    json_error('Validation failed.', 422, ['appointmentId' => 'Referenced appointment does not exist.']);
}

$apptPatientId = (int) $apptRow['PatientID'];
$apptDoctorId  = (int) $apptRow['DoctorID'];

if ($apptRow['Status'] !== 'Completed') {
    mysqli_rollback($conn);
    json_error('Medical records can only be created for completed appointments.', 422, [
        'appointmentId' => 'Complete the appointment before creating its medical record.'
    ]);
}

if ($user['role'] === 'Doctor') {
    if ($apptDoctorId !== $sessionDoctorId) {
        mysqli_rollback($conn);
        json_error('You can only create medical records for your own appointments.', 403);
    }
    $effectiveDoctorId = $sessionDoctorId;
} else {
    if (($bodyDoctorId !== false) && ((int) $bodyDoctorId !== $apptDoctorId)) {
        mysqli_rollback($conn);
        json_error('Validation failed.', 422, ['doctorId' => 'Doctor ID does not match the appointment doctor.']);
    }
    $effectiveDoctorId = $apptDoctorId;
}

if (($patientId !== null) && ((int) $patientId !== $apptPatientId)) {
    mysqli_rollback($conn);
    json_error('Validation failed.', 422, ['patientId' => 'Patient ID does not match the appointment patient.']);
}

$dupStmt = mysqli_prepare($conn, 'SELECT RecordID FROM MedicalRecord WHERE AppointmentID = ? LIMIT 1');
if (!$dupStmt) {
    json_db_error($conn, null);
}
mysqli_stmt_bind_param($dupStmt, 'i', $appointmentId);
if (!mysqli_stmt_execute($dupStmt)) {
    json_db_error($conn, $dupStmt);
}
$dupRes = mysqli_stmt_get_result($dupStmt);
$dupRow = mysqli_fetch_assoc($dupRes);
mysqli_stmt_free_result($dupStmt);
mysqli_stmt_close($dupStmt);

if ($dupRow) {
    mysqli_rollback($conn);
    json_error('A medical record already exists for this appointment.', 409);
}

$sql = 'INSERT INTO MedicalRecord (PatientID, DoctorID, AppointmentID, RecordDate, Symptoms, Diagnosis, Treatment, Notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    json_db_error($conn, null);
}

mysqli_stmt_bind_param(
    $stmt,
    'iiisssss',
    $apptPatientId,
    $effectiveDoctorId,
    $appointmentId,
    $recordDate,
    $symptoms,
    $diagnosis,
    $treatment,
    $notes
);

if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}

$newId = (int) mysqli_insert_id($conn);
mysqli_stmt_close($stmt);
if (!mysqli_commit($conn)) {
    json_db_error($conn);
}

json_success([
    'recordId'        => $newId,
    'patientId'       => $apptPatientId,
    'patientName'     => $apptRow['PatientName'],
    'doctorId'        => $effectiveDoctorId,
    'doctorName'      => $apptRow['DoctorName'],
    'appointmentId'   => (int) $appointmentId,
    'appointmentDate' => $apptRow['AppointmentDate'],
    'recordDate'      => $recordDate,
    'symptoms'        => $symptoms,
    'diagnosis'       => $diagnosis,
    'treatment'       => $treatment,
    'notes'           => $notes,
], 201);