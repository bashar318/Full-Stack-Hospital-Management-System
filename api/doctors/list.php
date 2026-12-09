<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('GET');
$user = require_role(['Administrator', 'Receptionist', 'Doctor']);

$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$options = read_list_options([
    'id' => 'd.DoctorID',
    'name' => 'CONCAT(d.FirstName, \' \', d.LastName)',
    'firstName' => 'd.FirstName',
    'lastName' => 'd.LastName',
    'specialization' => 'd.Specialization',
    'department' => 'dept.DepartmentName',
    'phone' => 'd.Phone',
    'email' => 'd.Email',
], 'id');

$conn = db_connect();
$fromSql = ' FROM Doctor d INNER JOIN Department dept ON d.DepartmentID = dept.DepartmentID';
$where = '';
$types = '';
$params = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    if (ctype_digit($q)) {
        $where = ' WHERE (d.DoctorID = ? OR d.FirstName LIKE ? OR d.LastName LIKE ? OR CONCAT(d.FirstName, \' \', d.LastName) LIKE ?)';
        $types = 'isss';
        $params = [(int) $q, $like, $like, $like];
    } else {
        $where = ' WHERE (d.FirstName LIKE ? OR d.LastName LIKE ? OR CONCAT(d.FirstName, \' \', d.LastName) LIKE ?)';
        $types = 'sss';
        $params = [$like, $like, $like];
    }
}

$meta = [];
if ($options['paginate']) {
    $countStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS Total' . $fromSql . $where);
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

$sql = 'SELECT d.DoctorID, d.FirstName, d.LastName, d.Specialization,
               d.Phone, d.Email, d.DepartmentID, dept.DepartmentName'
    . $fromSql . $where . ' ORDER BY ' . $options['sortColumn'] . ' ' . $options['direction'] . ', d.DoctorID ASC';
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

$doctors = [];
while ($row = mysqli_fetch_assoc($result)) {
    $doctors[] = [
        'doctorId'       => (int) $row['DoctorID'],
        'firstName'      => $row['FirstName'],
        'lastName'       => $row['LastName'],
        'specialization' => $row['Specialization'],
        'phone'          => $row['Phone'],
        'email'          => $row['Email'],
        'departmentId'   => (int) $row['DepartmentID'],
        'departmentName' => $row['DepartmentName'],
    ];
}

mysqli_stmt_free_result($stmt);
mysqli_stmt_close($stmt);

json_success($doctors, 200, $meta);