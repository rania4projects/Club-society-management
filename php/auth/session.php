<?php
/**
 * php/auth/session.php
 * GET → returns the logged-in user (or user = null) and the CSRF token
 *       that the page must send with every POST request
 * (used by js/main.js to check login, role and session timeout on every page).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET');

$user = current_user();

if (!$user) {
    json_success(['user' => null, 'redirect' => 'login.html', 'csrfToken' => csrf_token()]);
}

json_success([
    'csrfToken' => csrf_token(),
    'user'     => map_user($user),
    'redirect' => ROLE_HOME[$user['Role']] ?? 'login.html',
]);
