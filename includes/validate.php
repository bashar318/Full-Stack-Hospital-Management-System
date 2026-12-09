<?php
/**
 * Input Validation Helpers and Password Policy
 * Ported from Java ValidationUtil and PasswordPolicy.
 */

/**
 * Trim string safely (returns empty string if null/non-scalar).
 */
function clean_str($value): string
{
    if (!is_scalar($value)) {
        return '';
    }
    return trim((string)$value);
}

/**
 * Validate a required string with min and max length (UTF-8 character count).
 */
function validate_required_str(string $value, string $label, int $minLen = 1, int $maxLen = 255): ?string
{
    $len = mb_strlen($value, 'UTF-8');
    if ($len === 0) {
        return "$label is required.";
    }
    if ($len < $minLen) {
        return "$label must be at least $minLen characters.";
    }
    if ($len > $maxLen) {
        return "$label must not exceed $maxLen characters.";
    }
    return null;
}

/**
 * Validate an optional string with max length.
 */
function validate_optional_str(string $value, string $label, int $maxLen = 255): ?string
{
    if ($value === '') {
        return null;
    }
    if (mb_strlen($value, 'UTF-8') > $maxLen) {
        return "$label must not exceed $maxLen characters.";
    }
    return null;
}

/**
 * Validate email format (required or optional).
 */
function validate_email(string $value, bool $required = false, int $maxLen = 120): ?string
{
    if ($value === '') {
        return $required ? 'Email is required.' : null;
    }
    if (mb_strlen($value, 'UTF-8') > $maxLen) {
        return "Email must not exceed $maxLen characters.";
    }
    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
        return 'Invalid email address format.';
    }
    return null;
}

/**
 * Validate phone format (digits, spaces, +, -, parentheses; 7 to 25 chars).
 */
function validate_phone(string $value, bool $required = false): ?string
{
    if ($value === '') {
        return $required ? 'Phone number is required.' : null;
    }
    if (!preg_match('/^[0-9+\-\s()]{7,25}$/', $value)) {
        return 'Phone number must be 7-25 characters and contain only digits, spaces, +, -, or parentheses.';
    }
    return null;
}

/**
 * Validate a positive integer ID.
 */
function validate_positive_int($value, string $label): ?string
{
    if (filter_var($value, FILTER_VALIDATE_INT) === false || (int)$value <= 0) {
        return "Valid $label is required.";
    }
    return null;
}

/**
 * Validate a value against an allowed list (ENUM).
 */
function validate_enum(string $value, array $allowed, string $label, bool $required = true): ?string
{
    if ($value === '') {
        return $required ? "$label is required." : null;
    }
    if (!in_array($value, $allowed, true)) {
        return "Invalid $label. Allowed values: " . implode(', ', $allowed) . '.';
    }
    return null;
}

/**
 * Validate a YYYY-MM-DD date string (and optionally reject future dates).
 */
function validate_date(string $value, string $label, bool $notFuture = false): ?string
{
    if ($value === '') {
        return "$label is required.";
    }
    $dt = DateTime::createFromFormat('Y-m-d', $value);
    if (!$dt || $dt->format('Y-m-d') !== $value) {
        return "$label must be a valid date (YYYY-MM-DD).";
    }
    if ($notFuture) {
        $today = new DateTime('today');
        if ($dt > $today) {
            return "$label cannot be in the future.";
        }
    }
    return null;
}

/**
 * Validate a YYYY-MM-DD HH:MM:SS (or YYYY-MM-DDTHH:MM) datetime string.
 */
function validate_datetime(string $value, string $label): ?string
{
    if ($value === '') {
        return "$label is required.";
    }
    $normalized = str_replace('T', ' ', $value);
    if (strlen($normalized) === 16) {
        $normalized .= ':00';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $normalized);
    if (!$dt || $dt->format('Y-m-d H:i:s') !== $normalized) {
        return "$label must be a valid date and time (YYYY-MM-DD HH:MM).";
    }
    return null;
}

/**
 * Normalize datetime input to MySQL 'Y-m-d H:i:s' format.
 */
function normalize_datetime(string $value): string
{
    $normalized = str_replace('T', ' ', trim($value));
    if (strlen($normalized) === 16) {
        $normalized .= ':00';
    }
    return $normalized;
}

/**
 * Validate optional list sorting and pagination parameters.
 *
 * Sort columns are supplied by each endpoint and are never taken from the request.
 */
function read_list_options(
    array $sortColumns,
    string $defaultSort,
    int $defaultPageSize = 25,
    string $defaultDirection = 'asc'
): array {
    $pageProvided = isset($_GET['page']) || isset($_GET['pageSize']);
    $page = isset($_GET['page']) ? filter_var($_GET['page'], FILTER_VALIDATE_INT) : 1;
    $pageSize = isset($_GET['pageSize']) ? filter_var($_GET['pageSize'], FILTER_VALIDATE_INT) : $defaultPageSize;
    $sort = isset($_GET['sort']) ? trim((string) $_GET['sort']) : $defaultSort;
    $direction = isset($_GET['direction'])
        ? strtolower(trim((string) $_GET['direction']))
        : strtolower($defaultDirection);

    $errors = [];
    if ($page === false || $page < 1) {
        $errors['page'] = 'Page must be a positive integer.';
    }
    if ($pageSize === false || $pageSize < 1 || $pageSize > 100) {
        $errors['pageSize'] = 'Page size must be between 1 and 100.';
    }
    if (!array_key_exists($sort, $sortColumns)) {
        $errors['sort'] = 'Unsupported sort column.';
    }
    if (!in_array($direction, ['asc', 'desc'], true)) {
        $errors['direction'] = 'Sort direction must be asc or desc.';
    }
    if (!empty($errors)) {
        json_error('Invalid list options.', 422, $errors);
    }

    return [
        'page' => (int) $page,
        'pageSize' => (int) $pageSize,
        'offset' => ((int) $page - 1) * (int) $pageSize,
        'sortColumn' => $sortColumns[$sort],
        'sort' => $sort,
        'direction' => strtoupper($direction),
        'paginate' => $pageProvided,
    ];
}

/**
 * Validate password policy:
 * - At least 8 characters
 * - At most 72 bytes (UTF-8; BCrypt truncates beyond 72 bytes)
 * - At least one letter and one digit
 */
function validate_password_policy(string $password): ?string
{
    if ($password === '') {
        return 'Password is required.';
    }

    if (mb_strlen($password, 'UTF-8') < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (strlen($password) > 72) {
        return 'Password must not exceed 72 bytes.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must contain at least one letter and one digit.';
    }
    return null;
}