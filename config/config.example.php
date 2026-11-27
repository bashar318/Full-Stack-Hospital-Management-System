<?php
/**
 * Database and Application Configuration Template
 * Copy this file to config/config.php and fill in your actual credentials.
 * NEVER commit config/config.php to version control.
 */

$hostName = $_SERVER['HTTP_HOST'] ?? 'localhost';
$isLocal  = in_array($hostName, ['localhost', '127.0.0.1'], true)
            || str_starts_with($hostName, 'localhost:')
            || str_starts_with($hostName, '127.0.0.1:');

if ($isLocal) {
    // Local XAMPP Environment
    define('APP_ENV', 'local');
    define('DB_HOST', '127.0.0.1');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'HospitalDB');
    define('DB_PORT', 3306);
} else {
    // Hosted InfinityFree Environment (Get these values from your InfinityFree Control Panel)
    define('APP_ENV', 'production');
    define('DB_HOST', 'sqlXXX.infinityfree.com');
    define('DB_USER', 'if0_XXXXXXXX');
    define('DB_PASS', 'YOUR_HOSTED_DB_PASSWORD');
    define('DB_NAME', 'if0_XXXXXXXX_hospital');
    define('DB_PORT', 3306);
}