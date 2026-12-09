<?php
/**
 * JSON Response and HTTP Request Helpers
 */

require_once __DIR__ . '/messages.php';

/**
 * Send a successful JSON response and terminate execution.
 *
 * @param mixed $data
 * @param int   $statusCode
 */
function json_success($data = null, int $statusCode = 200, array $meta = []): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    $payload = [
        'success' => true,
        'data'    => $data
    ];
    if (!empty($meta)) {
        $payload['meta'] = $meta;
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send an error JSON response and terminate execution.
 *
 * @param string $message
 * @param int    $statusCode
 * @param array  $errors Optional field-level validation errors
 */
function json_error(string $message, int $statusCode = 400, array $errors = []): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    $payload = [
        'success' => false,
        'message' => $message
    ];
    if (!empty($errors)) {
        $payload['errors'] = $errors;
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Enforce the expected HTTP method (e.g., 'GET' or 'POST').
 *
 * @param string $expectedMethod
 */
function require_method(string $expectedMethod): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (strtoupper($method) !== strtoupper($expectedMethod)) {
        header('Allow: ' . strtoupper($expectedMethod));
        json_error(MSG_METHOD_NOT_ALLOWED, 405);
    }
}

/**
 * Parse and validate JSON from the request body.
 *
 * @return array
 */
function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        json_error(MSG_INVALID_JSON, 400);
    }

    return $data;
}