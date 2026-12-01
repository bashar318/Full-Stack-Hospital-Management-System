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
    json_error('Validation failed.', 422, ['id' => 'Valid appointment ID is required.']);
}

$conn = db_connect();
$sql = 'SELECT a.AppointmentID, a.PatientID,
               CONCAT(p.FirstName, \' \', p.LastName) AS PatientName,
               a.DoctorID,
               CONCAT(d.FirstName, \' \', d.LastName) AS DoctorName,
               a.AppointmentDate, a.Reason, a.Status
        FROM Appointment a
        INNER JOIN Patient p ON a.PatientID = p.PatientID
        INNER JOIN Doctor d ON a.DoctorID = d.DoctorID
        WHERE a.AppointmentID = ?';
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
    json_error('Appointment not found.', 404);
}

if (($user['role'] === 'Doctor') && ((int) $row['DoctorID'] !== $sessionDoctorId)) {
    json_error('You do not have permission to view this appointment.', 403);
}

json_success([
    'appointmentId'   => (int) $row['AppointmentID'],
    'patientId'       => (int) $row['PatientID'],
    'patientName'     => $row['PatientName'],
    'doctorId'        => (int) $row['DoctorID'],
    'doctorName'      => $row['DoctorName'],
    'appointmentDate' => $row['AppointmentDate'],
    'reason'          => $row['Reason'],
    'status'          => $row['Status'],
], 200);