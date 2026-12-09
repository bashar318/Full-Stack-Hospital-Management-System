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

$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$options = read_list_options([
    'id' => 'p.PatientID',
    'name' => 'CONCAT(p.FirstName, \' \', p.LastName)',
    'firstName' => 'p.FirstName',
    'lastName' => 'p.LastName',
    'dateOfBirth' => 'p.DateOfBirth',
    'gender' => 'p.Gender',
    'bloodType' => 'p.BloodType',
    'phone' => 'p.Phone',
    'email' => 'p.Email',
], 'id');

$fromSql = ' FROM Patient p';
$where = [];
$types = '';
$params = [];

if ($user['role'] === 'Doctor') {
    $where[] = 'EXISTS (SELECT 1 FROM Appointment a WHERE a.PatientID = p.PatientID AND a.DoctorID = ?)';
    $types .= 'i';
    $params[] = $sessionDoctorId;
}

if ($q !== '') {
    $like = '%' . $q . '%';
    if (ctype_digit($q)) {
        $where[] = '(p.PatientID = ? OR p.FirstName LIKE ? OR p.LastName LIKE ? OR CONCAT(p.FirstName, \' \', p.LastName) LIKE ?)';
        $types .= 'isss';
        array_push($params, (int) $q, $like, $like, $like);
    } else {
        $where[] = '(p.FirstName LIKE ? OR p.LastName LIKE ? OR CONCAT(p.FirstName, \' \', p.LastName) LIKE ?)';
        $types .= 'sss';
        array_push($params, $like, $like, $like);
    }
}

$whereSql = empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);
$conn = db_connect();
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

$sql = 'SELECT p.PatientID, p.FirstName, p.LastName, p.DateOfBirth,
               p.Gender, p.Phone, p.Email, p.Address, p.BloodType'
    . $fromSql . $whereSql
    . ' ORDER BY ' . $options['sortColumn'] . ' ' . $options['direction'] . ', p.PatientID ASC';
$queryTypes = $types;
$queryParams = $params;
if ($options['paginate']) {
    $sql .= ' LIMIT ? OFFSET ?';
    $queryTypes .= 'ii';
    array_push($queryParams, $options['pageSize'], $options['offset']);
}

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    json_db_error($conn);
}
if ($queryParams) {
    mysqli_stmt_bind_param($stmt, $queryTypes, ...$queryParams);
}
if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}
$result = mysqli_stmt_get_result($stmt);
if (!$result) {
    json_db_error($conn, $stmt);
}

$patients = [];
while ($row = mysqli_fetch_assoc($result)) {
    $patients[] = [
        'patientId' => (int) $row['PatientID'],
        'firstName' => $row['FirstName'],
        'lastName' => $row['LastName'],
        'dateOfBirth' => $row['DateOfBirth'],
        'gender' => $row['Gender'],
        'phone' => $row['Phone'],
        'email' => $row['Email'],
        'address' => $row['Address'],
        'bloodType' => $row['BloodType'],
    ];
}

mysqli_free_result($result);
mysqli_stmt_close($stmt);
json_success($patients, 200, $meta);
