<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('GET');
$user = require_role(['Administrator', 'Receptionist', 'Doctor']);

$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

$conn = db_connect();
$baseSql = 'SELECT d.DoctorID, d.FirstName, d.LastName, d.Specialization,
                   d.Phone, d.Email, d.DepartmentID, dept.DepartmentName
            FROM Doctor d
            INNER JOIN Department dept ON d.DepartmentID = dept.DepartmentID';

if ($q !== '') {
    $like = '%' . $q . '%';
    if (ctype_digit($q)) {
        $sql = $baseSql . ' WHERE (d.DoctorID = ? OR d.FirstName LIKE ? OR d.LastName LIKE ? OR CONCAT(d.FirstName, \' \', d.LastName) LIKE ?)
                            ORDER BY d.DoctorID ASC';
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            json_db_error($conn, null);
        }
        $searchId = (int) $q;
        mysqli_stmt_bind_param($stmt, 'isss', $searchId, $like, $like, $like);
    } else {
        $sql = $baseSql . ' WHERE (d.FirstName LIKE ? OR d.LastName LIKE ? OR CONCAT(d.FirstName, \' \', d.LastName) LIKE ?)
                            ORDER BY d.DoctorID ASC';
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            json_db_error($conn, null);
        }
        mysqli_stmt_bind_param($stmt, 'sss', $like, $like, $like);
    }
} else {
    $sql = $baseSql . ' ORDER BY d.DoctorID ASC';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        json_db_error($conn, null);
    }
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

json_success($doctors, 200);