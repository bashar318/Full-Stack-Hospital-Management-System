<?php
/**
 * POST /api/auth/logout.php
 * Destroy the current session and log out the user.
 */

require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auth.php';

require_method('POST');

// Allow logout even if MustChangePassword is true; verify CSRF if session is active
start_secure_session();
if (!empty($_SESSION['user_id'])) {
    verify_csrf();
}

destroy_session();
json_success(null);