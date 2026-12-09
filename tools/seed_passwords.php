<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This utility can only be run from the command line.');
}

/**
 * One-time Password Seeder for Demo Accounts
 * Ported from Java PasswordSeeder.
 *
 * Usage (CLI):     Set HMS_SEED_ADMIN_PASSWORD, HMS_SEED_RECEPTIONIST_PASSWORD,
 *                  and HMS_SEED_DOCTOR_PASSWORD, then run php tools/seed_passwords.php.
 * SECURITY: Delete this file from production hosting after running!
 */

$passwordVariables = [
    'admin'        => 'HMS_SEED_ADMIN_PASSWORD',
    'receptionist' => 'HMS_SEED_RECEPTIONIST_PASSWORD',
    'doctor1'      => 'HMS_SEED_DOCTOR_PASSWORD',
];
$demoAccounts = [];

foreach ($passwordVariables as $username => $variable) {
    $password = getenv($variable);
    if ($password === false || $password === '') {
        exit("Set the {$variable} environment variable before running this utility.\n");
    }
    $demoAccounts[$username] = $password;
}

require_once __DIR__ . '/../includes/db.php';

$conn = db_connect();

$stmt = mysqli_prepare(
    $conn,
    'UPDATE Users SET PasswordHash = ?, MustChangePassword = 0 WHERE Username = ?'
);

if (!$stmt) {
    die('Prepare failed: ' . mysqli_error($conn) . PHP_EOL);
}

echo "Seeding demo user passwords...\n\n";

foreach ($demoAccounts as $username => $plainPassword) {
    $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
    mysqli_stmt_bind_param($stmt, 'ss', $hash, $username);

    if (!mysqli_stmt_execute($stmt)) {
        echo "[ERROR] Failed for '$username': " . mysqli_stmt_error($stmt) . "\n";
        continue;
    }

    $affected = mysqli_stmt_affected_rows($stmt);
    echo "[OK] User '$username' updated (affected rows: $affected).\n";
}

mysqli_stmt_close($stmt);
mysqli_close($conn);

echo "\nDone! Remember to delete tools/seed_passwords.php before deploying to production.\n";