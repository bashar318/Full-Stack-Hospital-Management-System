<?php
/**
 * GET /api/departments/get.php?id=
 * Retrieve a single department by ID.
 * Allowed roles: Administrator, Receptionist, Doctor
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';
require_once __DIR__ . '/../../includes/messages.php';

require_method('GET');
require_role(['Administrator', 'Receptionist', 'Doctor']);

$idParam = $_GET['id'] ?? '';
if (validate_positive_int($idParam, 'Department ID') !== null) {
    json_error('Valid department ID is required.', 400);
}
$id = (int)$idParam;

$conn = db_connect();
$row  = db_fetch_one(
    $conn,
    'SELECT DepartmentID, DepartmentName, Location, Phone
     FROM Department
     WHERE DepartmentID = ?
     LIMIT 1',
    'i',
    [$id]
);

if (!$row) {
    json_error(MSG_NOT_FOUND, 404);
}

json_success([
    'departmentId'   => (int)$row['DepartmentID'],
    'departmentName' => (string)$row['DepartmentName'],
    'location'       => $row['Location'] !== null ? (string)$row['Location'] : null,
    'phone'          => $row['Phone'] !== null ? (string)$row['Phone'] : null,
]);