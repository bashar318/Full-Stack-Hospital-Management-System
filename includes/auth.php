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

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
               || (($_SERVER['SERVER_PORT'] ?? null) == 443);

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
 * Check if login attempts for username + IP are currently throttled (5 failures -> 5 min lockout).
 */
function check_login_throttle(string $username): void
{
    start_secure_session();
    $key = hash('sha256', strtolower($username) . '|' . ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    $attempts = $_SESSION['login_attempts'][$key] ?? ['count' => 0, 'locked_until' => 0];

    if ($attempts['locked_until'] > time()) {
        json_error(MSG_TOO_MANY_ATTEMPTS, 429);
    }
}

/**
 * Record a failed login attempt and lock temporarily after 5 failures.
 */
function record_login_failure(string $username): void
{
    start_secure_session();
    $key = hash('sha256', strtolower($username) . '|' . ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    $attempts = $_SESSION['login_attempts'][$key] ?? ['count' => 0, 'locked_until' => 0];

    if ($attempts['locked_until'] > 0 && $attempts['locked_until'] <= time()) {
        $attempts = ['count' => 0, 'locked_until' => 0];
    }

    $attempts['count']++;
    if ($attempts['count'] >= 5) {
        $attempts['locked_until'] = time() + 300; // 5 minutes lockout
    }

    $_SESSION['login_attempts'][$key] = $attempts;
}

/**
 * Clear login failure counter upon successful authentication.
 */
function clear_login_failures(string $username): void
{
    start_secure_session();
    $key = hash('sha256', strtolower($username) . '|' . ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    unset($_SESSION['login_attempts'][$key]);
}