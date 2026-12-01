<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/validate.php';

require_method('POST');
$user = require_role(['Administrator', 'Receptionist']);
verify_csrf();
$in = read_json_body();

$firstName   = isset($in['firstName']) ? trim((string) $in['firstName']) : '';
$lastName    = isset($in['lastName']) ? trim((string) $in['lastName']) : '';
$dateOfBirth = isset($in['dateOfBirth']) ? trim((string) $in['dateOfBirth']) : '';
$gender      = isset($in['gender']) ? trim((string) $in['gender']) : '';
$phone       = isset($in['phone']) && trim((string) $in['phone']) !== '' ? trim((string) $in['phone']) : null;
$email       = isset($in['email']) && trim((string) $in['email']) !== '' ? trim((string) $in['email']) : null;
$address     = isset($in['address']) && trim((string) $in['address']) !== '' ? trim((string) $in['address']) : null;
$bloodType   = isset($in['bloodType']) && trim((string) $in['bloodType']) !== '' ? trim((string) $in['bloodType']) : null;

$errors = [];

if ($firstName === '') {
    $errors['firstName'] = 'First name is required.';
} elseif (mb_strlen($firstName) > 50) {
    $errors['firstName'] = 'First name must not exceed 50 characters.';
}

if ($lastName === '') {
    $errors['lastName'] = 'Last name is required.';
} elseif (mb_strlen($lastName) > 50) {
    $errors['lastName'] = 'Last name must not exceed 50 characters.';
}

if ($dateOfBirth === '') {
    $errors['dateOfBirth'] = 'Date of birth is required.';
} else {
    $dobObj = DateTime::createFromFormat('Y-m-d', $dateOfBirth);
    $dobErrors = DateTime::getLastErrors();
    $hasDateError = ($dobErrors !== false) && (($dobErrors['warning_count'] > 0) or ($dobErrors['error_count'] > 0));
    if (!$dobObj or $hasDateError or ($dobObj->format('Y-m-d') !== $dateOfBirth)) {
        $errors['dateOfBirth'] = 'Date of birth must be a valid date (YYYY-MM-DD).';
    } elseif ($dateOfBirth > date('Y-m-d')) {
        $errors['dateOfBirth'] = 'Date of birth cannot be in the future.';
    }
}

$allowedGenders = ['Male', 'Female', 'Other'];
if ($gender === '') {
    $errors['gender'] = 'Gender is required.';
} elseif (!in_array($gender, $allowedGenders, true)) {
    $errors['gender'] = 'Gender must be Male, Female, or Other.';
}

if ($phone !== null) {
    if ((mb_strlen($phone) > 25) or !preg_match('/^[0-9+\-\s()]{5,25}$/', $phone)) {
        $errors['phone'] = 'Phone number format is invalid.';
    }
}

if ($email !== null) {
    if ((mb_strlen($email) > 120) or !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Email address format is invalid.';
    }
}

if (($address !== null) && (mb_strlen($address) > 255)) {
    $errors['address'] = 'Address must not exceed 255 characters.';
}

$allowedBloodTypes = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
if (($bloodType !== null) && !in_array($bloodType, $allowedBloodTypes, true)) {
    $errors['bloodType'] = 'Invalid blood type.';
}

if (!empty($errors)) {
    json_error('Validation failed.', 422, $errors);
}

$conn = db_connect();
$sql = 'INSERT INTO Patient (FirstName, LastName, DateOfBirth, Gender, Phone, Email, Address, BloodType)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    json_db_error($conn, null);
}

mysqli_stmt_bind_param(
    $stmt,
    'ssssssss',
    $firstName,
    $lastName,
    $dateOfBirth,
    $gender,
    $phone,
    $email,
    $address,
    $bloodType
);

if (!mysqli_stmt_execute($stmt)) {
    json_db_error($conn, $stmt);
}

$newId = (int) mysqli_insert_id($conn);
mysqli_stmt_close($stmt);

json_success([
    'patientId'   => $newId,
    'firstName'   => $firstName,
    'lastName'    => $lastName,
    'dateOfBirth' => $dateOfBirth,
    'gender'      => $gender,
    'phone'       => $phone,
    'email'       => $email,
    'address'     => $address,
    'bloodType'   => $bloodType,
], 201);