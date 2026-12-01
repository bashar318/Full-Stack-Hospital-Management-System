<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('POST');
$user = require_role(['Administrator']);
verify_csrf();
$in = read_json_body();

$id = isset($in['id']) ? filter_var($in['id'], FILTER_VALIDATE_INT) : false;
if (($id === false) or ($id <= 0)) {
    json_error('Validation failed.', 422, ['id' => 'Valid appointment ID is required.']);
}

$conn = db_connect();
$stmt = mysqli_prepare($conn, 'DELETE FROM Appointment WHERE AppointmentID = ?');
if (!$stmt) {
    json_db_error($conn, null);
}

mysqli_stmt_bind_param($stmt, 'i', $id);

if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}

$affected = mysqli_stmt_affected_rows($stmt);
mysqli_stmt_close($stmt);

if ($affected === 0) {
    json_error('Appointment not found.', 404);
}

json_success(['appointmentId' => (int) $id], 200);