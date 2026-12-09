<?php
/**
 * includes/auth.php
 * Sessions + role-based access control.
 */

declare(strict_types=1);

const ROLES = ['student', 'club_admin', 'system_admin'];

const ROLE_HOME = [
    'student'      => 'student/dashboard.html',
    'club_admin'   => 'club-admin/dashboard.html',
    'system_admin' => 'system-admin/dashboard.html',
];

const SESSION_TIMEOUT  = 30 * 60;           // 30 minutes of inactivity
const REMEMBER_SECONDS = 30 * 24 * 60 * 60; // "Remember me" = 30 days

/** Starts the session with secure cookie settings (once per request). */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string) REMEMBER_SECONDS);

    session_name('CLUBSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Strict',
    ]);

    session_start();
}

// ---------------------------------------------------------------------
// CSRF protection
// ---------------------------------------------------------------------

/** Returns this session's CSRF token (creates one if needed). */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/** True when the token sent by the page matches the session token. */
function csrf_valid(?string $token): bool
{
    return is_string($token)
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/** Saves the logged-in user in the session. */
function login_user(array $user, bool $remember): void
{
    session_regenerate_id(true);

    $_SESSION['user_id']       = (int) $user['UserID'];
    $_SESSION['role']          = $user['Role'];
    $_SESSION['remember']      = $remember;
    $_SESSION['last_activity'] = time();

    // New login = new CSRF token.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    // "Remember me" keeps the session cookie for 30 days, otherwise until the browser closes.
    $params = session_get_cookie_params();
    setcookie(session_name(), session_id(), [
        'expires'  => $remember ? time() + REMEMBER_SECONDS : 0,
        'path'     => $params['path'],
        'secure'   => $params['secure'],
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

/**
 * Logs the user out: clears all session data and gives the browser a new
 * session ID (the old one cannot be reused). The session stays open so the
 * next page still gets a fresh CSRF token.
 */
function logout_user(): void
{
    $_SESSION = [];

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/**
 * Returns the logged-in user row (fresh from the database) or null.
 * Handles the 30-minute inactivity timeout and inactive accounts.
 */
function current_user(): ?array
{
    static $cached = false;

    if ($cached !== false) {
        return $cached;
    }

    $userId = $_SESSION['user_id'] ?? null;

    if (!$userId) {
        return $cached = null;
    }

    $remember = !empty($_SESSION['remember']);
    $last     = (int) ($_SESSION['last_activity'] ?? 0);

    if (!$remember && time() - $last > SESSION_TIMEOUT) {
        logout_user();
        return $cached = null;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE UserID = ?');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user || $user['Status'] !== 'active') {
        logout_user();
        return $cached = null;
    }

    $_SESSION['last_activity'] = time();
    $_SESSION['role']          = $user['Role'];

    return $cached = $user;
}

/** Stops with 401 when nobody is logged in. */
function require_login(): array
{
    $user = current_user();

    if (!$user) {
        json_error('Your session has ended. Please log in again.', 401);
    }

    return $user;
}

/** Stops with 403 when the user does not have one of the given roles. */
function require_role(string ...$roles): array
{
    $user = require_login();

    if (!in_array($user['Role'], $roles, true)) {
        json_error('You do not have permission to perform this action.', 403);
    }

    return $user;
}

/**
 * Club administrators may only work on clubs assigned to them.
 * Returns the club row or stops with 403/404.
 */
function require_managed_club(array $user, int $clubId): array
{
    $stmt = db()->prepare('SELECT * FROM clubs WHERE ClubID = :clubId');
    $stmt->bindValue(':clubId', $clubId, PDO::PARAM_INT);
    $stmt->execute();
    $club = $stmt->fetch();

    if (!$club) {
        json_error('Club not found.', 404);
    }

    if ((int) $club['ManagerID'] !== (int) $user['UserID']) {
        json_error('You can only manage clubs assigned to you.', 403);
    }

    return $club;
}
