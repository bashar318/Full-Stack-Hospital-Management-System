<?php
/**
 * One-time Password Seeder for Demo Accounts
 * Ported from Java PasswordSeeder.
 *
 * Usage (CLI):     php tools/seed_passwords.php
 * Usage (Browser): http://localhost/hospital-web/tools/seed_passwords.php
 * SECURITY: Delete this file from production hosting after running!
 */

require_once __DIR__ . '/../includes/db.php';

$conn = db_connect();

$demoAccounts = [
    'admin'        => 'Admin1234',
    'receptionist' => 'Recep1234',
    'doctor1'      => 'Doctor1234',
];

$stmt = mysqli_prepare(
    $conn,
    'UPDATE Users SET PasswordHash = ?, MustChangePassword = 0 WHERE Username = ?'
);

if (!$stmt) {
    die('Prepare failed: ' . mysqli_error($conn) . PHP_EOL);
}

header('Content-Type: text/plain; charset=utf-8');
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