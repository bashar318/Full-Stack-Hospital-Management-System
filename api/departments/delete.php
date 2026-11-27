<?php
/**
 * POST /api/departments/delete.php
 * Delete a department (blocked with 409 if doctors are assigned to it).
 * Allowed roles: Administrator only
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';
require_once __DIR__ . '/../../includes/messages.php';

require_method('POST');
require_role(['Administrator']);
verify_csrf();

$in    = read_json_body();
$idRaw = $in['id'] ?? $in['departmentId'] ?? null;

if ($err = validate_positive_int($idRaw, 'Department ID')) {
    json_error($err, 422, ['id' => $err]);
}
$id = (int)$idRaw;

$conn = db_connect();
$stmt = mysqli_prepare($conn, 'DELETE FROM Department WHERE DepartmentID = ?');
if (!$stmt) {
    json_db_error($conn);
}

mysqli_stmt_bind_param($stmt, 'i', $id);
if (!mysqli_stmt_execute($stmt)) {
    // Maps MySQL errno 1451 (FK restrict) to 409 Conflict
    json_db_error($conn, $stmt);
}

$affected = mysqli_stmt_affected_rows($stmt);
mysqli_stmt_close($stmt);

if ($affected === 0) {
    json_error(MSG_NOT_FOUND, 404);
}

json_success(null);