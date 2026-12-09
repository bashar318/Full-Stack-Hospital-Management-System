<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/appointments.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('POST');
$user = require_role(['Administrator', 'Receptionist']);
verify_csrf();
$in = read_json_body();

$id              = isset($in['id']) ? filter_var($in['id'], FILTER_VALIDATE_INT) : false;
$patientId       = isset($in['patientId']) ? filter_var($in['patientId'], FILTER_VALIDATE_INT) : false;
$doctorId        = isset($in['doctorId']) ? filter_var($in['doctorId'], FILTER_VALIDATE_INT) : false;
$appointmentDate = isset($in['appointmentDate']) ? trim((string) $in['appointmentDate']) : '';
$reason          = isset($in['reason']) && trim((string) $in['reason']) !== '' ? trim((string) $in['reason']) : null;
$statusInput     = isset($in['status']) && trim((string) $in['status']) !== '' ? trim((string) $in['status']) : null;

$errors = [];

if (($id === false) or ($id <= 0)) {
    $errors['id'] = 'Valid appointment ID is required.';
}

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
if (($statusInput !== null) && !in_array($statusInput, $allowedStatuses, true)) {
    $errors['status'] = 'Status must be Scheduled, Completed, or Cancelled.';
}

if (!empty($errors)) {
    json_error('Validation failed.', 422, $errors);
}

$conn = db_connect();

if (!mysqli_begin_transaction($conn)) {
    json_db_error($conn);
}

$existStmt = mysqli_prepare(
    $conn,
    'SELECT PatientID, DoctorID, Status FROM Appointment WHERE AppointmentID = ? FOR UPDATE'
);
if (!$existStmt) {
    json_db_error($conn, null);
}
mysqli_stmt_bind_param($existStmt, 'i', $id);
if (!mysqli_stmt_execute($existStmt)) {
    json_db_error($conn, $existStmt);
}
$existRes = mysqli_stmt_get_result($existStmt);
$existRow = mysqli_fetch_assoc($existRes);
mysqli_stmt_free_result($existStmt);
mysqli_stmt_close($existStmt);

if (!$existRow) {
    mysqli_rollback($conn);
    json_error('Appointment not found.', 404);
}

$effectiveStatus = $statusInput !== null ? $statusInput : $existRow['Status'];

if ($effectiveStatus !== 'Completed') {
    if (appointment_has_medical_record($conn, (int) $id)) {
        mysqli_rollback($conn);
        json_error('This appointment already has a medical record and must stay Completed.', 409);
    }
}

if (
    (int) $existRow['PatientID'] !== (int) $patientId
    || (int) $existRow['DoctorID'] !== (int) $doctorId
) {
    if (appointment_has_medical_record($conn, (int) $id)) {
        mysqli_rollback($conn);
        json_error(
            'Cannot change the patient or doctor for an appointment that has a medical record.',
            409
        );
    }
}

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

// Lock both doctor rows in a stable order so concurrent bookings cannot pass the conflict check together.
$doctorLockStmt = mysqli_prepare(
    $conn,
    'SELECT DoctorID FROM Doctor WHERE DoctorID IN (?, ?) ORDER BY DoctorID FOR UPDATE'
);
if (!$doctorLockStmt) {
    json_db_error($conn);
}
mysqli_stmt_bind_param($doctorLockStmt, 'ii', $existRow['DoctorID'], $doctorId);
if (!mysqli_stmt_execute($doctorLockStmt)) {
    json_db_error($conn, $doctorLockStmt);
}
$doctorLockResult = mysqli_stmt_get_result($doctorLockStmt);
mysqli_free_result($doctorLockResult);
mysqli_stmt_close($doctorLockStmt);

if ($effectiveStatus !== 'Cancelled') {
    $confSql = 'SELECT AppointmentID FROM Appointment
                WHERE DoctorID = ? AND AppointmentDate = ? AND Status <> \'Cancelled\' AND AppointmentID <> ?
                LIMIT 1';
    $confStmt = mysqli_prepare($conn, $confSql);
    if (!$confStmt) {
        json_db_error($conn, null);
    }
    mysqli_stmt_bind_param($confStmt, 'isi', $doctorId, $normalizedDateTime, $id);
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

$sql = 'UPDATE Appointment
        SET PatientID = ?, DoctorID = ?, AppointmentDate = ?, Reason = ?, Status = ?
        WHERE AppointmentID = ?';
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    json_db_error($conn, null);
}

mysqli_stmt_bind_param(
    $stmt,
    'iisssi',
    $patientId,
    $doctorId,
    $normalizedDateTime,
    $reason,
    $effectiveStatus,
    $id
);

if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}
mysqli_stmt_close($stmt);
if (!mysqli_commit($conn)) {
    json_db_error($conn);
}

json_success([
    'appointmentId'   => (int) $id,
    'patientId'       => (int) $patientId,
    'patientName'     => $patRow['PatientName'],
    'doctorId'        => (int) $doctorId,
    'doctorName'      => $docRow['DoctorName'],
    'appointmentDate' => $normalizedDateTime,
    'reason'          => $reason,
    'status'          => $effectiveStatus,
], 200);