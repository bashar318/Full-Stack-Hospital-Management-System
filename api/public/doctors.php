<?php
/**
 * GET /api/public/doctors.php
 * Public, read-only list of doctors (no login required).
 * Exposes only non-sensitive fields: name, specialization, department.
 * Phone and email are intentionally NOT returned.
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';

require_method('GET');

$conn = db_connect();
$rows = db_fetch_all(
    $conn,
    'SELECT d.DoctorID, d.FirstName, d.LastName, d.Specialization, dept.DepartmentName
     FROM Doctor d
     INNER JOIN Department dept ON d.DepartmentID = dept.DepartmentID
     ORDER BY d.LastName ASC, d.FirstName ASC'
);

$data = array_map(static function (array $row): array {
    return [
        'doctorId'       => (int)$row['DoctorID'],
        'firstName'      => (string)$row['FirstName'],
        'lastName'       => (string)$row['LastName'],
        'specialization' => $row['Specialization'] !== null ? (string)$row['Specialization'] : '',
        'departmentName' => (string)$row['DepartmentName'],
    ];
}, $rows);

json_success($data);