<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/appointments.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('POST');
$user = require_role(['Administrator', 'Receptionist', 'Doctor']);

$sessionDoctorId = null;
if ($user['role'] === 'Doctor') {
    $sessionDoctorId = isset($user['doctor_id']) ? (int) $user['doctor_id'] : 0;
    if ($sessionDoctorId <= 0) {
        json_error('Account not linked to a doctor profile.', 403);
    }
}

verify_csrf();
$in = read_json_body();

$id     = isset($in['id']) ? filter_var($in['id'], FILTER_VALIDATE_INT) : false;
$status = isset($in['status']) ? trim((string) $in['status']) : '';

$errors = [];
if (($id === false) or ($id <= 0)) {
    $errors['id'] = 'Valid appointment ID is required.';
}

$allowedStatuses = ['Scheduled', 'Completed', 'Cancelled'];
if (($status === '') or !in_array($status, $allowedStatuses, true)) {
    $errors['status'] = 'Status must be Scheduled, Completed, or Cancelled.';
}

if (!empty($errors)) {
    json_error('Validation failed.', 422, $errors);
}

$conn = db_connect();

if (!mysqli_begin_transaction($conn)) {
    json_db_error($conn);
}

$getStmt = mysqli_prepare($conn, 'SELECT DoctorID, AppointmentDate FROM Appointment WHERE AppointmentID = ? FOR UPDATE');
if (!$getStmt) {
    json_db_error($conn, null);
}
mysqli_stmt_bind_param($getStmt, 'i', $id);
if (!mysqli_stmt_execute($getStmt)) {
    json_db_error($conn, $getStmt);
}
$getRes = mysqli_stmt_get_result($getStmt);
$appt = mysqli_fetch_assoc($getRes);
mysqli_stmt_free_result($getStmt);
mysqli_stmt_close($getStmt);

if (!$appt) {
    mysqli_rollback($conn);
    json_error('Appointment not found.', 404);
}

if (($user['role'] === 'Doctor') && ((int) $appt['DoctorID'] !== $sessionDoctorId)) {
    mysqli_rollback($conn);
    json_error('You can only update the status of your own appointments.', 403);
}

if ($status !== 'Completed') {
    if (appointment_has_medical_record($conn, (int) $id)) {
        mysqli_rollback($conn);
        json_error('This appointment already has a medical record and must stay Completed.', 409);
    }
}

$doctorId = (int) $appt['DoctorID'];
$doctorLock = mysqli_prepare($conn, 'SELECT DoctorID FROM Doctor WHERE DoctorID = ? FOR UPDATE');
if (!$doctorLock) {
    json_db_error($conn);
}
mysqli_stmt_bind_param($doctorLock, 'i', $doctorId);
if (!mysqli_stmt_execute($doctorLock)) {
    json_db_error($conn, $doctorLock);
}
$doctorResult = mysqli_stmt_get_result($doctorLock);
mysqli_free_result($doctorResult);
mysqli_stmt_close($doctorLock);

if ($status !== 'Cancelled') {
    $confSql = 'SELECT AppointmentID FROM Appointment
                WHERE DoctorID = ? AND AppointmentDate = ? AND Status <> \'Cancelled\' AND AppointmentID <> ?
                LIMIT 1';
    $confStmt = mysqli_prepare($conn, $confSql);
    if (!$confStmt) {
        json_db_error($conn, null);
    }
    $apptDate = $appt['AppointmentDate'];
    mysqli_stmt_bind_param($confStmt, 'isi', $doctorId, $apptDate, $id);
    if (!mysqli_stmt_execute($confStmt)) {
        json_db_error($conn, $confStmt);
    }
    $confRes = mysqli_stmt_get_result($confStmt);
    $conflict = mysqli_fetch_assoc($confRes);
    mysqli_stmt_free_result($confStmt);
    mysqli_stmt_close($confStmt);

    if ($conflict) {
        mysqli_rollback($conn);
        json_error('Schedule conflict: another active appointment already exists for this doctor at this time.', 409);
    }
}

$stmt = mysqli_prepare($conn, 'UPDATE Appointment SET Status = ? WHERE AppointmentID = ?');
if (!$stmt) {
    json_db_error($conn, null);
}
mysqli_stmt_bind_param($stmt, 'si', $status, $id);
if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}
mysqli_stmt_close($stmt);
if (!mysqli_commit($conn)) {
    json_db_error($conn);
}

json_success([
    'appointmentId' => (int) $id,
    'status'        => $status,
], 200);