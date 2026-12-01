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

$patient     = isset($_GET['patient']) ? trim((string) $_GET['patient']) : '';
$appointment = isset($_GET['appointment']) ? trim((string) $_GET['appointment']) : '';
$q           = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

$appointmentFilterId = null;
if ($appointment !== '') {
    $validAppt = filter_var($appointment, FILTER_VALIDATE_INT);
    if (($validAppt === false) or ($validAppt <= 0)) {
        json_error('Validation failed.', 422, ['appointment' => 'Appointment filter must be a valid positive ID.']);
    }
    $appointmentFilterId = (int) $validAppt;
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
        INNER JOIN Appointment a ON r.AppointmentID = a.AppointmentID';

$where  = [];
$types  = '';
$params = [];

if ($user['role'] === 'Doctor') {
    $where[]  = 'r.DoctorID = ?';
    $types   .= 'i';
    $params[] = $sessionDoctorId;
}

if ($patient !== '') {
    $like = '%' . $patient . '%';
    if (ctype_digit($patient)) {
        $where[]  = '(r.PatientID = ? OR p.FirstName LIKE ? OR p.LastName LIKE ? OR CONCAT(p.FirstName, \' \', p.LastName) LIKE ?)';
        $types   .= 'isss';
        $params[] = (int) $patient;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    } else {
        $where[]  = '(p.FirstName LIKE ? OR p.LastName LIKE ? OR CONCAT(p.FirstName, \' \', p.LastName) LIKE ?)';
        $types   .= 'sss';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
}

if ($appointmentFilterId !== null) {
    $where[]  = 'r.AppointmentID = ?';
    $types   .= 'i';
    $params[] = $appointmentFilterId;
}

if ($q !== '') {
    $like = '%' . $q . '%';
    if (ctype_digit($q)) {
        $where[]  = '(r.RecordID = ? OR r.AppointmentID = ? OR p.FirstName LIKE ? OR p.LastName LIKE ?
                      OR CONCAT(p.FirstName, \' \', p.LastName) LIKE ? OR d.FirstName LIKE ? OR d.LastName LIKE ?
                      OR r.Symptoms LIKE ? OR r.Diagnosis LIKE ? OR r.Treatment LIKE ? OR r.Notes LIKE ?)';
        $types   .= 'iisssssssss';
        $numQ     = (int) $q;
        $params[] = $numQ;
        $params[] = $numQ;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    } else {
        $where[]  = '(p.FirstName LIKE ? OR p.LastName LIKE ? OR CONCAT(p.FirstName, \' \', p.LastName) LIKE ?
                      OR d.FirstName LIKE ? OR d.LastName LIKE ?
                      OR r.Symptoms LIKE ? OR r.Diagnosis LIKE ? OR r.Treatment LIKE ? OR r.Notes LIKE ?)';
        $types   .= 'sssssssss';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
}

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY r.RecordDate DESC, r.RecordID DESC';

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    json_db_error($conn, null);
}

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}

$result = mysqli_stmt_get_result($stmt);
if (!$result) {
    json_db_error($conn, $stmt);
}

$records = [];
while ($row = mysqli_fetch_assoc($result)) {
    $records[] = [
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
    ];
}

mysqli_stmt_free_result($stmt);
mysqli_stmt_close($stmt);

json_success($records, 200);