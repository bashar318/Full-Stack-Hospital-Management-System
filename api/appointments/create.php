<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('POST');
$user = require_role(['Administrator', 'Receptionist']);
verify_csrf();
$in = read_json_body();

$patientId       = isset($in['patientId']) ? filter_var($in['patientId'], FILTER_VALIDATE_INT) : false;
$doctorId        = isset($in['doctorId']) ? filter_var($in['doctorId'], FILTER_VALIDATE_INT) : false;
$appointmentDate = isset($in['appointmentDate']) ? trim((string) $in['appointmentDate']) : '';
$reason          = isset($in['reason']) && trim((string) $in['reason']) !== '' ? trim((string) $in['reason']) : null;
$status          = isset($in['status']) && trim((string) $in['status']) !== '' ? trim((string) $in['status']) : 'Scheduled';

$errors = [];

if (($patientId === false) or ($patientId <= 0)) {
    $errors['patientId'] = 'Valid patient ID is required.';
}

if (($doctorId === false) or ($doctorId <= 0)) {
    $errors['doctorId'] = 'Valid doctor ID is required.';
}

$normalizedDateTime = null;
if ($appointmentDate === '') {
    $errors['appointmentDate'] = 'Appointment date and time are required.';
} else {
    $formats = ['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'];
    foreach ($formats as $fmt) {
        $dt = DateTime::createFromFormat($fmt, $appointmentDate);
        $dtErrors = DateTime::getLastErrors();
        $hasErr = ($dtErrors !== false) && (($dtErrors['warning_count'] > 0) or ($dtErrors['error_count'] > 0));
        if ($dt && !$hasErr && ($dt->format($fmt) === $appointmentDate)) {
            $normalizedDateTime = $dt->format('Y-m-d H:i:s');
            break;
        }
    }
    if ($normalizedDateTime === null) {
        $errors['appointmentDate'] = 'Appointment date must be a valid datetime (YYYY-MM-DD HH:MM:SS).';
    }
}

if (($reason !== null) && (mb_strlen($reason) > 255)) {
    $errors['reason'] = 'Reason must not exceed 255 characters.';
}

$allowedStatuses = ['Scheduled', 'Completed', 'Cancelled'];
if (!in_array($status, $allowedStatuses, true)) {
    $errors['status'] = 'Status must be Scheduled, Completed, or Cancelled.';
}

if (!empty($errors)) {
    json_error('Validation failed.', 422, $errors);
}

$conn = db_connect();

$patStmt = mysqli_prepare($conn, 'SELECT CONCAT(FirstName, \' \', LastName) AS PatientName FROM Patient WHERE PatientID = ?');
if (!$patStmt) {
    json_db_error($conn, null);
}
mysqli_stmt_bind_param($patStmt, 'i', $patientId);
if (!mysqli_stmt_execute($patStmt)) {
    json_db_error($conn, $patStmt);
}
$patRes = mysqli_stmt_get_result($patStmt);
$patRow = mysqli_fetch_assoc($patRes);
mysqli_stmt_free_result($patStmt);
mysqli_stmt_close($patStmt);

if (!$patRow) {
    json_error('Validation failed.', 422, ['patientId' => 'Referenced patient does not exist.']);
}

$docStmt = mysqli_prepare($conn, 'SELECT CONCAT(FirstName, \' \', LastName) AS DoctorName FROM Doctor WHERE DoctorID = ?');
if (!$docStmt) {
    json_db_error($conn, null);
}
mysqli_stmt_bind_param($docStmt, 'i', $doctorId);
if (!mysqli_stmt_execute($docStmt)) {
    json_db_error($conn, $docStmt);
}
$docRes = mysqli_stmt_get_result($docStmt);
$docRow = mysqli_fetch_assoc($docRes);
mysqli_stmt_free_result($docStmt);
mysqli_stmt_close($docStmt);

if (!$docRow) {
    json_error('Validation failed.', 422, ['doctorId' => 'Referenced doctor does not exist.']);
}

if (!mysqli_begin_transaction($conn)) {
    json_db_error($conn);
}

$lockStmt = mysqli_prepare($conn, 'SELECT DoctorID FROM Doctor WHERE DoctorID = ? FOR UPDATE');
if (!$lockStmt) {
    json_db_error($conn);
}
mysqli_stmt_bind_param($lockStmt, 'i', $doctorId);
if (!mysqli_stmt_execute($lockStmt)) {
    json_db_error($conn, $lockStmt);
}
$lockResult = mysqli_stmt_get_result($lockStmt);
$lockedDoctor = mysqli_fetch_assoc($lockResult);
mysqli_free_result($lockResult);
mysqli_stmt_close($lockStmt);
if (!$lockedDoctor) {
    mysqli_rollback($conn);
    json_error('Validation failed.', 422, ['doctorId' => 'Referenced doctor does not exist.']);
}

if ($status !== 'Cancelled') {
    $confSql = 'SELECT AppointmentID FROM Appointment
                WHERE DoctorID = ? AND AppointmentDate = ? AND Status <> \'Cancelled\'
                LIMIT 1';
    $confStmt = mysqli_prepare($conn, $confSql);
    if (!$confStmt) {
        json_db_error($conn, null);
    }
    mysqli_stmt_bind_param($confStmt, 'is', $doctorId, $normalizedDateTime);
    if (!mysqli_stmt_execute($confStmt)) {
        json_db_error($conn, $confStmt);
    }
    $confRes = mysqli_stmt_get_result($confStmt);
    $conflict = mysqli_fetch_assoc($confRes);
    mysqli_stmt_free_result($confStmt);
    mysqli_stmt_close($confStmt);

    if ($conflict) {
        mysqli_rollback($conn);
        json_error('Schedule conflict: this doctor already has an active appointment at the selected date and time.', 409);
    }
}

$sql = 'INSERT INTO Appointment (PatientID, DoctorID, AppointmentDate, Reason, Status)
        VALUES (?, ?, ?, ?, ?)';
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    json_db_error($conn, null);
}

mysqli_stmt_bind_param(
    $stmt,
    'iisss',
    $patientId,
    $doctorId,
    $normalizedDateTime,
    $reason,
    $status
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
    'appointmentId'   => $newId,
    'patientId'       => (int) $patientId,
    'patientName'     => $patRow['PatientName'],
    'doctorId'        => (int) $doctorId,
    'doctorName'      => $docRow['DoctorName'],
    'appointmentDate' => $normalizedDateTime,
    'reason'          => $reason,
    'status'          => $status,
], 201);