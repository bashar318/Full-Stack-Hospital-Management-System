<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/appointments.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('POST');
$user = require_role(['Administrator']);
verify_csrf();
$in = read_json_body();

$id = isset($in['id']) ? filter_var($in['id'], FILTER_VALIDATE_INT) : false;
if (($id === false) or ($id <= 0)) {
    json_error('Validation failed.', 422, ['id' => 'Valid appointment ID is required.']);
}

$conn = db_connect();

if (!mysqli_begin_transaction($conn)) {
    json_db_error($conn);
}

$lockStmt = mysqli_prepare($conn, 'SELECT AppointmentID FROM Appointment WHERE AppointmentID = ? FOR UPDATE');
if (!$lockStmt) {
    json_db_error($conn);
}
mysqli_stmt_bind_param($lockStmt, 'i', $id);
if (!mysqli_stmt_execute($lockStmt)) {
    json_db_error($conn, $lockStmt);
}
$lockResult = mysqli_stmt_get_result($lockStmt);
$appointment = mysqli_fetch_assoc($lockResult);
mysqli_free_result($lockResult);
mysqli_stmt_close($lockStmt);

if (!$appointment) {
    mysqli_rollback($conn);
    json_error('Appointment not found.', 404);
}

if (appointment_has_medical_record($conn, (int) $id)) {
    mysqli_rollback($conn);
    json_error('This appointment has a medical record and cannot be deleted.', 409);
}

$stmt = mysqli_prepare($conn, 'DELETE FROM Appointment WHERE AppointmentID = ?');
if (!$stmt) {
    json_db_error($conn, null);
}

mysqli_stmt_bind_param($stmt, 'i', $id);

if (!mysqli_stmt_execute($stmt)) {
    mysqli_rollback($conn);
    json_db_error($conn, $stmt);
}

$affected = mysqli_stmt_affected_rows($stmt);
mysqli_stmt_close($stmt);

if ($affected === 0) {
    mysqli_rollback($conn);
    json_error('Appointment not found.', 404);
}

if (!mysqli_commit($conn)) {
    json_db_error($conn);
}

json_success(['appointmentId' => (int) $id], 200);