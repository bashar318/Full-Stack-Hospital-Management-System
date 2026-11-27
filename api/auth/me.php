<?php
/**
 * GET /api/auth/me.php
 * Return the currently authenticated user profile and CSRF token (or 401 if not logged in).
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';

require_method('GET');

// Pass true so users with MustChangePassword=true can still fetch their profile & CSRF token to change password
$user      = require_login(true);
$csrfToken = get_csrf_token();

json_success([
    'user' => [
        'userId'             => $user['user_id'],
        'username'           => $user['username'],
        'fullName'           => $user['full_name'],
        'role'               => $user['role'],
        'doctorId'           => $user['doctor_id'],
        'mustChangePassword' => $user['must_change_password'],
    ],
    'csrfToken' => $csrfToken,
]);