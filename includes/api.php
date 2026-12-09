<?php
/**
 * includes/api.php
 * Loaded at the top of every PHP endpoint in php/ (AJAX / JSON API).
 *  - sends JSON + security headers
 *  - starts the secure session
 *  - loads the database connection, authentication and response helpers
 *  - provides small input helpers used by all endpoints
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

// ---------------------------------------------------------------------
// Headers
// ---------------------------------------------------------------------
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Never print PHP errors inside the JSON output.
ini_set('display_errors', '0');
error_reporting(E_ALL);

// Any uncaught error becomes a clean JSON error message.
set_exception_handler(function (Throwable $e): void {
    error_log('[club-management] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

    if ($e instanceof PDOException) {
        json_error('Database error. Please check the database connection and try again.', 500);
    }

    json_error('Unexpected server error.', 500);
});

// ---------------------------------------------------------------------
// Session (see includes/auth.php)
// ---------------------------------------------------------------------
start_secure_session();

// ---------------------------------------------------------------------
// Request helpers
// ---------------------------------------------------------------------

/** Allowed HTTP method(s) for the current endpoint. */
function require_method(string ...$methods): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if (!in_array($method, $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        json_error('Method not allowed.', 405);
    }

    // CSRF protection: every POST must come from our own pages and carry the
    // session token that php/auth/session.php gave to the page.
    if ($method === 'POST') {
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
            json_error('Invalid request.', 400);
        }

        if (!csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            json_error('Your security token has expired. Please reload the page and try again.', 403);
        }
    }
}

/** Action name sent as ?action= or in the POST body. */
function request_action(string $default = 'list'): string
{
    $action = $_POST['action'] ?? $_GET['action'] ?? $default;
    return is_string($action) ? trim($action) : $default;
}

/** Trimmed string from POST (or GET when $fromGet = true). */
function input_str(string $key, bool $fromGet = false): string
{
    $source = $fromGet ? $_GET : $_POST;
    $value  = $source[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** Positive integer from POST/GET, or null. */
function input_int(string $key, bool $fromGet = false): ?int
{
    $source = $fromGet ? $_GET : $_POST;
    $value  = $source[$key] ?? null;

    if ($value === null || $value === '' || !is_scalar($value)) {
        return null;
    }

    $int = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $int === false ? null : (int) $int;
}

/** Same as input_int() but stops with an error when missing. */
function required_id(string $key = 'id', bool $fromGet = false): int
{
    $id = input_int($key, $fromGet);

    if ($id === null) {
        json_error('A valid ID is required.', 422);
    }

    return $id;
}

// ---------------------------------------------------------------------
// Validation (procedural): each function adds "field => message" to $errors.
// The first error found for a field is kept.
// ---------------------------------------------------------------------

function add_error(array &$errors, string $field, string $message): void
{
    if (!isset($errors[$field])) {
        $errors[$field] = $message;
    }
}

function validate_required(array &$errors, string $field, string $value, string $label): void
{
    if ($value === '') {
        add_error($errors, $field, "$label is required.");
    }
}

function validate_max_length(array &$errors, string $field, string $value, int $max, string $label): void
{
    if ($value !== '' && mb_strlen($value) > $max) {
        add_error($errors, $field, "$label must be at most $max characters.");
    }
}

function validate_min_length(array &$errors, string $field, string $value, int $min, string $label): void
{
    if ($value !== '' && mb_strlen($value) < $min) {
        add_error($errors, $field, "$label must be at least $min characters.");
    }
}

function validate_email(array &$errors, string $field, string $value): void
{
    if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
        add_error($errors, $field, 'Enter a valid email address.');
    }
}

function validate_student_id(array &$errors, string $field, string $value): void
{
    if ($value !== '' && !preg_match('/^\d{6,12}$/', $value)) {
        add_error($errors, $field, 'Student ID must be 6–12 digits.');
    }
}

function validate_phone(array &$errors, string $field, string $value): void
{
    if ($value !== '' && !preg_match('/^[0-9+\-\s]{7,15}$/', $value)) {
        add_error($errors, $field, 'Enter a valid phone number.');
    }
}

function validate_in(array &$errors, string $field, string $value, array $allowed, string $label): void
{
    if (!in_array($value, $allowed, true)) {
        add_error($errors, $field, "$label is not valid.");
    }
}

function validate_date(array &$errors, string $field, string $value, string $label): void
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    if ($value !== '' && (!$date || $date->format('Y-m-d') !== $value)) {
        add_error($errors, $field, "$label must be a valid date.");
    }
}

function validate_time(array &$errors, string $field, string $value, string $label): void
{
    if ($value !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
        add_error($errors, $field, "$label must be a valid time.");
    }
}

/** Stops the request with HTTP 422 and the first message when there are errors. */
function stop_if_errors(array $errors): void
{
    if ($errors) {
        json_error(reset($errors), 422, $errors);
    }
}
