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

$q    = clean_str($_GET['q'] ?? '');
$conn = db_connect();

if ($q === '') {
    $rows = db_fetch_all(
        $conn,
        'SELECT DepartmentID, DepartmentName, Location, Phone
         FROM Department
         ORDER BY DepartmentName ASC'
    );
} elseif (ctype_digit($q)) {
    $id   = (int)$q;
    $like = '%' . $q . '%';
    $rows = db_fetch_all(
        $conn,
        'SELECT DepartmentID, DepartmentName, Location, Phone
         FROM Department
         WHERE DepartmentID = ? OR DepartmentName LIKE ?
         ORDER BY DepartmentName ASC',
        'is',
        [$id, $like]
    );
} else {
    $like = '%' . $q . '%';
    $rows = db_fetch_all(
        $conn,
        'SELECT DepartmentID, DepartmentName, Location, Phone
         FROM Department
         WHERE DepartmentName LIKE ?
         ORDER BY DepartmentName ASC',
        's',
        [$like]
    );
}

$data = array_map(static function (array $row): array {
    return [
        'departmentId'   => (int)$row['DepartmentID'],
        'departmentName' => (string)$row['DepartmentName'],
        'location'       => $row['Location'] !== null ? (string)$row['Location'] : null,
        'phone'          => $row['Phone'] !== null ? (string)$row['Phone'] : null,
    ];
}, $rows);

json_success($data);