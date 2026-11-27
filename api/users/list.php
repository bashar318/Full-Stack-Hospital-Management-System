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
$conn = db_connect();

$baseSql = 'SELECT u.UserID, u.Username, u.FullName, u.Role, u.DoctorID,
                   u.IsActive, u.MustChangePassword, u.CreatedAt,
                   d.FirstName AS DocFirstName, d.LastName AS DocLastName
            FROM Users u
            LEFT JOIN Doctor d ON u.DoctorID = d.DoctorID';

if ($q === '') {
    $rows = db_fetch_all($conn, $baseSql . ' ORDER BY u.UserID ASC');
} elseif (ctype_digit($q)) {
    $id   = (int)$q;
    $like = '%' . $q . '%';
    $rows = db_fetch_all(
        $conn,
        $baseSql . ' WHERE u.UserID = ? OR u.Username LIKE ? OR u.FullName LIKE ? ORDER BY u.UserID ASC',
        'iss',
        [$id, $like, $like]
    );
} else {
    $like = '%' . $q . '%';
    $rows = db_fetch_all(
        $conn,
        $baseSql . ' WHERE u.Username LIKE ? OR u.FullName LIKE ? ORDER BY u.UserID ASC',
        'ss',
        [$like, $like]
    );
}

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

json_success($data);