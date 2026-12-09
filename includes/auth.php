<?php
/**
 * Session Security, Authentication, RBAC Authorization, CSRF, and Login Throttling
 * Ported from Java AccessControl, SessionManager, and AuthService throttling.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/response.php';
require_once __DIR__ . '/messages.php';

/**
 * Start a hardened PHP session if not already active.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = is_https_request();

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function is_https_request(): bool
{
    $forwardedProto = explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''), 2)[0];

    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || strtolower(trim($forwardedProto)) === 'https';
}

function get_client_ip(): string
{
    $remoteAddress = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if (filter_var($remoteAddress, FILTER_VALIDATE_IP) === false) {
        return '0.0.0.0';
    }

    if (is_private_proxy_ip($remoteAddress)) {
        $forwardedFor = explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''), 2)[0];
        $forwardedFor = trim($forwardedFor);
        if (filter_var($forwardedFor, FILTER_VALIDATE_IP) !== false) {
            return $forwardedFor;
        }
    }

    return $remoteAddress;
}

function is_private_proxy_ip(string $address): bool
{
    $packedAddress = inet_pton($address);
    if ($packedAddress === false) {
        return false;
    }

    if (strlen($packedAddress) === 4) {
        $firstOctet = ord($packedAddress[0]);
        $secondOctet = ord($packedAddress[1]);

        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false
            || $firstOctet === 127
            || ($firstOctet === 169 && $secondOctet === 254)
            || ($firstOctet === 100 && $secondOctet >= 64 && $secondOctet <= 127);
    }

    $mappedIpv4Prefix = str_repeat("\0", 10) . "\xff\xff";
    if (substr($packedAddress, 0, 12) === $mappedIpv4Prefix) {
        $mappedAddress = inet_ntop(substr($packedAddress, 12));
        return $mappedAddress !== false && is_private_proxy_ip($mappedAddress);
    }

    return ($packedAddress === str_repeat("\0", 15) . "\1")
        || ((ord($packedAddress[0]) & 0xfe) === 0xfc)
        || (ord($packedAddress[0]) === 0xfe && (ord($packedAddress[1]) & 0xc0) === 0x80);
}

function login_attempt_key(string $username): string
{
    return hash('sha256', strtolower($username) . '|' . get_client_ip());
}

function session_is_expired(array $session, ?int $now = null): bool
{
    $createdAt = filter_var($session['created_at'] ?? null, FILTER_VALIDATE_INT);
    $lastActivity = filter_var($session['last_activity'] ?? null, FILTER_VALIDATE_INT);
    $now = $now ?? time();

    if ($createdAt === false || $lastActivity === false || $createdAt <= 0 || $lastActivity <= 0) {
        return true;
    }

    if ($createdAt > $now || $lastActivity > $now) {
        return true;
    }

    return $lastActivity < $createdAt
        || ($now - $lastActivity) >= (30 * 60)
        || ($now - $createdAt) >= (8 * 60 * 60);
}

/**
 * Destroy session completely and clear session cookie.
 */
function destroy_session(): void
{
    start_secure_session();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Get or generate the per-session CSRF token.
 */
function get_csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify the X-CSRF-Token header on state-changing requests.
 */
function verify_csrf(): void
{
    start_secure_session();
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $headerToken  = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    if ($sessionToken === '' || $headerToken === '' || !hash_equals($sessionToken, $headerToken)) {
        json_error(MSG_CSRF_INVALID, 403);
    }
}

/**
 * Require an authenticated, active user and re-verify DB state on every request.
 *
 * @param bool $allowMustChangePassword Set true only for change_password, logout, and me endpoints.
 * @return array Authenticated user context: ['user_id', 'username', 'full_name', 'role', 'doctor_id', 'must_change_password']
 */
function require_login(bool $allowMustChangePassword = false): array
{
    start_secure_session();

    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        json_error(MSG_UNAUTHORIZED, 401);
    }

    if (session_is_expired($_SESSION)) {
        destroy_session();
        json_error(MSG_SESSION_EXPIRED, 401);
    }
    $_SESSION['last_activity'] = time();

    $userId        = (int)$_SESSION['user_id'];
    $sessionRole   = (string)$_SESSION['role'];
    $sessionDocId  = $_SESSION['doctor_id'] !== null ? (int)$_SESSION['doctor_id'] : null;

    // Re-load user from DB on every protected request to detect deactivation or role/doctor changes immediately
    $conn = db_connect();
    $row  = db_fetch_one(
        $conn,
        'SELECT UserID, Username, FullName, Role, DoctorID, IsActive, MustChangePassword
         FROM Users
         WHERE UserID = ?
         LIMIT 1',
        'i',
        [$userId]
    );

    if (!$row || !(bool)$row['IsActive']) {
        destroy_session();
        json_error(MSG_UNAUTHORIZED, 401);
    }

    $dbRole  = (string)$row['Role'];
    $dbDocId = $row['DoctorID'] !== null ? (int)$row['DoctorID'] : null;

    if ($dbRole !== $sessionRole || $dbDocId !== $sessionDocId) {
        destroy_session();
        json_error(MSG_PERMISSIONS_CHANGED, 401);
    }

    $mustChange = (bool)$row['MustChangePassword'];
    $_SESSION['must_change_password'] = $mustChange;

    if ($mustChange && !$allowMustChangePassword) {
        json_error(MSG_MUST_CHANGE_PASSWORD, 403);
    }

    return [
        'user_id'              => (int)$row['UserID'],
        'username'             => (string)$row['Username'],
        'full_name'            => (string)$row['FullName'],
        'role'                 => $dbRole,
        'doctor_id'            => $dbDocId,
        'must_change_password' => $mustChange,
    ];
}

/**
 * Require the authenticated user to hold one of the allowed roles.
 *
 * @param array $allowedRoles e.g. ['Administrator', 'Receptionist']
 * @return array Authenticated user context
 */
function require_role(array $allowedRoles): array
{
    $user = require_login(false);

    if (!in_array($user['role'], $allowedRoles, true)) {
        json_error(MSG_FORBIDDEN, 403);
    }

    // If the user is a Doctor, ensure they are properly linked to a Doctor profile
    if ($user['role'] === 'Doctor' && $user['doctor_id'] === null) {
        json_error(MSG_DOCTOR_NOT_LINKED, 403);
    }

    return $user;
}

/**
 * Require the authenticated user to be a Doctor with a valid linked DoctorID.
 *
 * @return int The DoctorID from the verified session
 */
function require_doctor_id(): int
{
    $user = require_role(['Doctor']);
    return (int)$user['doctor_id'];
}

/**
 * Lock this username/IP pair while checking credentials so simultaneous failures count once each.
 */
function check_login_throttle(string $username): void
{
    $conn = db_connect();
    if (!mysqli_begin_transaction($conn)) {
        json_db_error($conn);
    }

    $cleanup = mysqli_prepare(
        $conn,
        'DELETE FROM LoginAttempts
         WHERE LastAttemptAt < DATE_SUB(NOW(), INTERVAL 1 DAY)
           AND (LockedUntil IS NULL OR LockedUntil <= NOW())'
    );
    if (!$cleanup) {
        json_db_error($conn);
    }
    if (!mysqli_stmt_execute($cleanup)) {
        json_db_error($conn, $cleanup);
    }
    mysqli_stmt_close($cleanup);

    $key = login_attempt_key($username);
    $insert = mysqli_prepare(
        $conn,
        'INSERT IGNORE INTO LoginAttempts (AttemptKey, FailureCount, LockedUntil, LastAttemptAt)
         VALUES (?, 0, NULL, NOW())'
    );
    if (!$insert) {
        json_db_error($conn);
    }
    mysqli_stmt_bind_param($insert, 's', $key);
    if (!mysqli_stmt_execute($insert)) {
        json_db_error($conn, $insert);
    }
    mysqli_stmt_close($insert);

    $select = mysqli_prepare(
        $conn,
        'SELECT FailureCount, LockedUntil, (LockedUntil > NOW()) AS IsLocked
         FROM LoginAttempts
         WHERE AttemptKey = ?
         FOR UPDATE'
    );
    if (!$select) {
        json_db_error($conn);
    }
    mysqli_stmt_bind_param($select, 's', $key);
    if (!mysqli_stmt_execute($select)) {
        json_db_error($conn, $select);
    }
    $result = mysqli_stmt_get_result($select);
    $attempt = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    mysqli_stmt_close($select);

    if (!$attempt) {
        json_db_error($conn);
    }
    if ((int) $attempt['IsLocked'] === 1) {
        mysqli_commit($conn);
        json_error(MSG_TOO_MANY_ATTEMPTS, 429);
    }

    if ($attempt['LockedUntil'] !== null) {
        $reset = mysqli_prepare(
            $conn,
            'UPDATE LoginAttempts
             SET FailureCount = 0, LockedUntil = NULL
             WHERE AttemptKey = ?'
        );
        if (!$reset) {
            json_db_error($conn);
        }
        mysqli_stmt_bind_param($reset, 's', $key);
        if (!mysqli_stmt_execute($reset)) {
            json_db_error($conn, $reset);
        }
        mysqli_stmt_close($reset);
    }
}

/**
 * Record a failed login attempt and lock temporarily after 5 failures.
 */
function record_login_failure(string $username): void
{
    $key = login_attempt_key($username);
    $conn = db_connect();
    $select = mysqli_prepare($conn, 'SELECT FailureCount FROM LoginAttempts WHERE AttemptKey = ? FOR UPDATE');
    if (!$select) {
        json_db_error($conn);
    }
    mysqli_stmt_bind_param($select, 's', $key);
    if (!mysqli_stmt_execute($select)) {
        json_db_error($conn, $select);
    }
    $result = mysqli_stmt_get_result($select);
    $attempt = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    mysqli_stmt_close($select);

    if (!$attempt) {
        json_db_error($conn);
    }

    $failureCount = (int) $attempt['FailureCount'] + 1;
    $update = mysqli_prepare(
        $conn,
        'UPDATE LoginAttempts
         SET FailureCount = ?, LockedUntil = IF(? >= 5, DATE_ADD(NOW(), INTERVAL 5 MINUTE), NULL),
             LastAttemptAt = NOW()
         WHERE AttemptKey = ?'
    );
    if (!$update) {
        json_db_error($conn);
    }
    mysqli_stmt_bind_param($update, 'iis', $failureCount, $failureCount, $key);
    if (!mysqli_stmt_execute($update)) {
        json_db_error($conn, $update);
    }
    mysqli_stmt_close($update);
    mysqli_commit($conn);
}

/**
 * Clear login failure counter upon successful authentication.
 */
function clear_login_failures(string $username): void
{
    $key = login_attempt_key($username);
    $conn = db_connect();
    $stmt = mysqli_prepare($conn, 'DELETE FROM LoginAttempts WHERE AttemptKey = ?');
    if (!$stmt) {
        json_db_error($conn);
    }
    mysqli_stmt_bind_param($stmt, 's', $key);
    if (!mysqli_stmt_execute($stmt)) {
        json_db_error($conn, $stmt);
    }
    mysqli_stmt_close($stmt);
    mysqli_commit($conn);
}