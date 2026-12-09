<?php
/**
 * GET /api/users/list.php?q=
 * List or search system users (never returns PasswordHash).
 * Allowed roles: Administrator only
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('GET');
require_role(['Administrator']);

$q    = clean_str($_GET['q'] ?? '');
$options = read_list_options([
    'id' => 'u.UserID',
    'username' => 'u.Username',
    'fullName' => 'u.FullName',
    'role' => 'u.Role',
    'doctorId' => 'u.DoctorID',
    'status' => 'u.IsActive',
    'createdAt' => 'u.CreatedAt',
], 'id');
$conn = db_connect();

$fromSql = ' FROM Users u LEFT JOIN Doctor d ON u.DoctorID = d.DoctorID';
$where = '';
$types = '';
$params = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    if (ctype_digit($q)) {
        $where = ' WHERE u.UserID = ? OR u.Username LIKE ? OR u.FullName LIKE ?';
        $types = 'iss';
        $params = [(int) $q, $like, $like];
    } else {
        $where = ' WHERE u.Username LIKE ? OR u.FullName LIKE ?';
        $types = 'ss';
        $params = [$like, $like];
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

$sql = 'SELECT u.UserID, u.Username, u.FullName, u.Role, u.DoctorID,
               u.IsActive, u.MustChangePassword, u.CreatedAt,
               d.FirstName AS DocFirstName, d.LastName AS DocLastName'
    . $fromSql . $where . ' ORDER BY ' . $options['sortColumn'] . ' ' . $options['direction'] . ', u.UserID ASC';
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
    $doctorName = null;
    if ($row['DoctorID'] !== null && $row['DocFirstName'] !== null) {
        $doctorName = trim($row['DocFirstName'] . ' ' . $row['DocLastName']);
    }

    return [
        'userId'             => (int)$row['UserID'],
        'username'           => (string)$row['Username'],
        'fullName'           => (string)$row['FullName'],
        'role'               => (string)$row['Role'],
        'doctorId'           => $row['DoctorID'] !== null ? (int)$row['DoctorID'] : null,
        'doctorName'         => $doctorName,
        'isActive'           => (bool)$row['IsActive'],
        'mustChangePassword' => (bool)$row['MustChangePassword'],
        'createdAt'          => (string)$row['CreatedAt'],
    ];
}, $rows);

json_success($data, 200, $meta);