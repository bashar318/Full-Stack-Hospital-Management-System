<?php
/**
 * GET /api/departments/list.php?q=
 * List or search departments by exact ID or partial DepartmentName.
 * Allowed roles: Administrator, Receptionist, Doctor
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('GET');
require_role(['Administrator', 'Receptionist', 'Doctor']);

$q = clean_str($_GET['q'] ?? '');
$options = read_list_options([
    'id' => 'DepartmentID',
    'name' => 'DepartmentName',
    'location' => 'Location',
    'phone' => 'Phone',
], 'name');
$where = '';
$types = '';
$params = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    if (ctype_digit($q)) {
        $where = ' WHERE DepartmentID = ? OR DepartmentName LIKE ?';
        $types = 'is';
        $params = [(int) $q, $like];
    } else {
        $where = ' WHERE DepartmentName LIKE ?';
        $types = 's';
        $params = [$like];
    }
}

$conn = db_connect();
$meta = [];
if ($options['paginate']) {
    $countStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS Total FROM Department' . $where);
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

$sql = 'SELECT DepartmentID, DepartmentName, Location, Phone FROM Department'
    . $where . ' ORDER BY ' . $options['sortColumn'] . ' ' . $options['direction'] . ', DepartmentID ASC';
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
$rows = [];
while ($row = mysqli_fetch_assoc($result)) {
    $rows[] = $row;
}
mysqli_free_result($result);
mysqli_stmt_close($stmt);

$data = array_map(static function (array $row): array {
    return [
        'departmentId'   => (int)$row['DepartmentID'],
        'departmentName' => (string)$row['DepartmentName'],
        'location'       => $row['Location'] !== null ? (string)$row['Location'] : null,
        'phone'          => $row['Phone'] !== null ? (string)$row['Phone'] : null,
    ];
}, $rows);

json_success($data, 200, $meta);