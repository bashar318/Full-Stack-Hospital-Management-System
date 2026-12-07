<?php
/**
 * GET /api/public/departments.php
 * Public, read-only list of departments (no login required).
 * Phone is intentionally NOT returned.
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';

require_method('GET');

$conn = db_connect();
$rows = db_fetch_all(
    $conn,
    'SELECT DepartmentID, DepartmentName, Location
     FROM Department
     ORDER BY DepartmentName ASC'
);

$data = array_map(static function (array $row): array {
    return [
        'departmentId'   => (int)$row['DepartmentID'],
        'departmentName' => (string)$row['DepartmentName'],
        'location'       => $row['Location'] !== null ? (string)$row['Location'] : null,
    ];
}, $rows);

json_success($data);