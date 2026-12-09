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

$patient  = isset($_GET['patient']) ? trim((string) $_GET['patient']) : '';
$doctor   = isset($_GET['doctor']) ? trim((string) $_GET['doctor']) : '';
$dateFrom = isset($_GET['dateFrom']) ? trim((string) $_GET['dateFrom']) : '';
$dateTo   = isset($_GET['dateTo']) ? trim((string) $_GET['dateTo']) : '';
$status   = isset($_GET['status']) ? trim((string) $_GET['status']) : '';
$q        = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$options  = read_list_options([
    'id' => 'a.AppointmentID',
    'patient' => 'p.LastName',
    'doctor' => 'd.LastName',
    'date' => 'a.AppointmentDate',
    'reason' => 'a.Reason',
    'status' => 'a.Status',
], 'date', 25, 'desc');

$errors = [];

if ($dateFrom !== '') {
    $dfObj = DateTime::createFromFormat('Y-m-d', $dateFrom);
    if (!$dfObj or ($dfObj->format('Y-m-d') !== $dateFrom)) {
        $errors['dateFrom'] = 'dateFrom must be a valid date (YYYY-MM-DD).';
    }
}

if ($dateTo !== '') {
    $dtObj = DateTime::createFromFormat('Y-m-d', $dateTo);
    if (!$dtObj or ($dtObj->format('Y-m-d') !== $dateTo)) {
        $errors['dateTo'] = 'dateTo must be a valid date (YYYY-MM-DD).';
    }
}

$allowedStatuses = ['Scheduled', 'Completed', 'Cancelled'];
if (($status !== '') && !in_array($status, $allowedStatuses, true)) {
    $errors['status'] = 'Status must be Scheduled, Completed, or Cancelled.';
}

if (!empty($errors)) {
    json_error('Validation failed.', 422, $errors);
}

$conn = db_connect();
$where  = [];
$types  = '';
$params = [];

if ($user['role'] === 'Doctor') {
    $where[]  = 'a.DoctorID = ?';
    $types   .= 'i';
    $params[] = $sessionDoctorId;
}

if ($patient !== '') {
    $like = '%' . $patient . '%';
    if (ctype_digit($patient)) {
        $where[]  = '(a.PatientID = ? OR p.FirstName LIKE ? OR p.LastName LIKE ? OR CONCAT(p.FirstName, \' \', p.LastName) LIKE ?)';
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

if ($doctor !== '') {
    $like = '%' . $doctor . '%';
    if (ctype_digit($doctor)) {
        $where[]  = '(a.DoctorID = ? OR d.FirstName LIKE ? OR d.LastName LIKE ? OR CONCAT(d.FirstName, \' \', d.LastName) LIKE ?)';
        $types   .= 'isss';
        $params[] = (int) $doctor;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    } else {
        $where[]  = '(d.FirstName LIKE ? OR d.LastName LIKE ? OR CONCAT(d.FirstName, \' \', d.LastName) LIKE ?)';
        $types   .= 'sss';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
}

if ($dateFrom !== '') {
    $where[]  = 'a.AppointmentDate >= ?';
    $types   .= 's';
    $params[] = $dateFrom . ' 00:00:00';
}

if ($dateTo !== '') {
    $where[]  = 'a.AppointmentDate <= ?';
    $types   .= 's';
    $params[] = $dateTo . ' 23:59:59';
}

if ($status !== '') {
    $where[]  = 'a.Status = ?';
    $types   .= 's';
    $params[] = $status;
}

if ($q !== '') {
    $like = '%' . $q . '%';
    if (ctype_digit($q)) {
        $where[] = '(a.AppointmentID = ? OR a.PatientID = ? OR a.DoctorID = ? OR p.FirstName LIKE ? OR p.LastName LIKE ?
                    OR CONCAT(p.FirstName, \' \', p.LastName) LIKE ? OR d.FirstName LIKE ? OR d.LastName LIKE ?
                    OR CONCAT(d.FirstName, \' \', d.LastName) LIKE ? OR a.Reason LIKE ?)';
        $types .= 'iiisssssss';
        $number = (int) $q;
        array_push($params, $number, $number, $number, $like, $like, $like, $like, $like, $like, $like);
    } else {
        $where[] = '(p.FirstName LIKE ? OR p.LastName LIKE ? OR CONCAT(p.FirstName, \' \', p.LastName) LIKE ?
                    OR d.FirstName LIKE ? OR d.LastName LIKE ? OR CONCAT(d.FirstName, \' \', d.LastName) LIKE ? OR a.Reason LIKE ?)';
        $types .= 'sssssss';
        array_push($params, $like, $like, $like, $like, $like, $like, $like);
    }
}

$whereSql = empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);
$fromSql = ' FROM Appointment a
             INNER JOIN Patient p ON a.PatientID = p.PatientID
             INNER JOIN Doctor d ON a.DoctorID = d.DoctorID';
$meta = [];
if ($options['paginate']) {
    $countStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS Total' . $fromSql . $whereSql);
    if (!$countStmt) {
        json_db_error($conn);
    }
    if ($params) {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    if (!mysqli_stmt_execute($countStmt)) {
        json_db_error($conn, $countStmt);
    }
    $countResult = mysqli_stmt_get_result($countStmt);
    $total = (int) mysqli_fetch_assoc($countResult)['Total'];
    mysqli_free_result($countResult);
    mysqli_stmt_close($countStmt);
    $meta = [
        'page' => $options['page'],
        'pageSize' => $options['pageSize'],
        'total' => $total,
        'pages' => (int) ceil($total / $options['pageSize']),
    ];
}

$sql = 'SELECT a.AppointmentID, a.PatientID,
               CONCAT(p.FirstName, \' \', p.LastName) AS PatientName,
               a.DoctorID,
               CONCAT(d.FirstName, \' \', d.LastName) AS DoctorName,
               a.AppointmentDate, a.Reason, a.Status'
    . $fromSql . $whereSql . ' ORDER BY ' . $options['sortColumn'] . ' ' . $options['direction'] . ', a.AppointmentID ' . $options['direction'];
$queryTypes = $types;
$queryParams = $params;
if ($options['paginate']) {
    $sql .= ' LIMIT ? OFFSET ?';
    $queryTypes .= 'ii';
    array_push($queryParams, $options['pageSize'], $options['offset']);
}

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    json_db_error($conn, null);
}

if (!empty($queryParams)) {
    mysqli_stmt_bind_param($stmt, $queryTypes, ...$queryParams);
}

if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}

$result = mysqli_stmt_get_result($stmt);
if (!$result) {
    json_db_error($conn, $stmt);
}

$appointments = [];
while ($row = mysqli_fetch_assoc($result)) {
    $appointments[] = [
        'appointmentId'   => (int) $row['AppointmentID'],
        'patientId'       => (int) $row['PatientID'],
        'patientName'     => $row['PatientName'],
        'doctorId'        => (int) $row['DoctorID'],
        'doctorName'      => $row['DoctorName'],
        'appointmentDate' => $row['AppointmentDate'],
        'reason'          => $row['Reason'],
        'status'          => $row['Status'],
    ];
}

mysqli_stmt_free_result($stmt);
mysqli_stmt_close($stmt);

json_success($appointments, 200, $meta);