<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('GET');
$user = require_role(['Administrator', 'Receptionist', 'Doctor']);

$sessionDoctorId = null;
if ($user['role'] === 'Doctor') {$sessionDoctorId = isset($user['doctor_id']) ? (int)$user['doctor_id'] : 0;
    if ($sessionDoctorId <= 0) {
        json_error('Account not linked to a doctor profile.', 403);
    }
}

$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

$conn = db_connect();$sql = 'SELECT p.PatientID, p.FirstName, p.LastName, p.DateOfBirth,
               p.Gender, p.Phone, p.Email, p.Address, p.BloodType
        FROM Patient p';

$where  = [];
$types  = '';$params = [];

if ($user['role'] === 'Doctor') {
    $where[]  = 'EXISTS (SELECT 1 FROM Appointment a WHERE a.PatientID = p.PatientID AND a.DoctorID = ?)';$types   .= 'i';
    $params[] =$sessionDoctorId;
}

if ($q !== '') {
    $like = '\%' .$q . '%';
    if (ctype_digit($q)) {$where[]  = '(p.PatientID = ? OR p.FirstName LIKE ? OR p.LastName LIKE ? OR CONCAT(p.FirstName, \' \', p.LastName) LIKE ?)';
        $types   .= 'isss';
        $params[] = (int)$q;
        $params[] =$like;
        $params[] =$like;
        $params[] =$like;
    } else {
        $where[]  = '(p.FirstName LIKE ? OR p.LastName LIKE ? OR CONCAT(p.FirstName, \' \', p.LastName) LIKE ?)';
        $types   .= 'sss';
        $params[] =$like;
        $params[] =$like;
        $params[] =$like;
    }
}

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY p.PatientID ASC';

$stmt = mysqli_prepare($conn,$sql);
if (!$stmt) {
    json_db_error($conn, null);
}

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn,$stmt);
}

$result = mysqli_stmt_get_result($stmt);
if (!$result) {
    json_db_error($conn,$stmt);
}

$patients = [];
while ($row = mysqli_fetch_assoc($result)) {$patients[] = [
        'patientId'   => (int) $row['PatientID'],
        'firstName'   => $row['FirstName'],
        'lastName'    => $row['LastName'],
        'dateOfBirth' => $row['DateOfBirth'],
        'gender'      => $row['Gender'],
        'phone'       => $row['Phone'],
        'email'       => $row['Email'],
        'address'     => $row['Address'],
        'bloodType'   => $row['BloodType'],
    ];
}

mysqli_stmt_free_result($stmt);
mysqli_stmt_close($stmt);

json_success($patients, 200);