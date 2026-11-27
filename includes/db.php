<?php
/**
 * Procedural MySQLi Database Connection and Prepared Statement Helpers
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/response.php';
require_once __DIR__ . '/messages.php';

// Disable mysqli automatic exception throwing so we handle errors explicitly via procedural checks
mysqli_report(MYSQLI_REPORT_OFF);

/**
 * Open and return a procedural MySQLi connection.
 *
 * @return mysqli
 */
function db_connect(): mysqli
{
    static $conn = null;
    if ($conn !== null) {
        return $conn;
    }

    $conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if (!$conn) {
        error_log('Database connection failed: ' . mysqli_connect_error());
        json_error(MSG_SERVER_ERROR, 500);
    }

    mysqli_set_charset($conn, 'utf8mb4');
    return $conn;
}

/**
 * Log database error internally, close statement if provided, and send safe JSON error.
 *
 * @param mysqli           $conn
 * @param mysqli_stmt|null $stmt
 */
function json_db_error(mysqli $conn, ?mysqli_stmt $stmt = null): void
{
    $errno = $stmt ? mysqli_stmt_errno($stmt) : mysqli_errno($conn);
    $error = $stmt ? mysqli_stmt_error($stmt) : mysqli_error($conn);

    if ($errno === 0) {
        $errno = mysqli_errno($conn);
        $error = mysqli_error($conn);
    }

    error_log("MySQL Error [$errno]: $error");

    if ($stmt) {
        mysqli_stmt_close($stmt);
    }

    $mapped = map_db_error($errno, $error);
    json_error($mapped['message'], $mapped['status']);
}

/**
 * Execute a prepared SELECT query and return all rows as associative arrays.
 *
 * @param mysqli $conn
 * @param string $sql
 * @param string $types  e.g., 'si' (empty string if no params)
 * @param array  $params
 * @return array
 */
function db_fetch_all(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        json_db_error($conn);
    }

    if ($types !== '' && !empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    if (!mysqli_stmt_execute($stmt)) {
        json_db_error($conn, $stmt);
    }

    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
        mysqli_free_result($result);
    }

    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Execute a prepared SELECT query and return a single row or null.
 *
 * @param mysqli $conn
 * @param string $sql
 * @param string $types
 * @param array  $params
 * @return array|null
 */
function db_fetch_one(mysqli $conn, string $sql, string $types = '', array $params = []): ?array
{
    $rows = db_fetch_all($conn, $sql, $types, $params);
    return $rows[0] ?? null;
}