<?php
/**
 * includes/header.php
 * Shared header for every HTML page.
 *
 * Each page has <header id="siteHeader"> and js/main.js loads this file with AJAX:
 *   includes/header.php?role=student | club_admin | system_admin | public
 *
 * It returns the header HTML (brand, role navigation, user name, logout).
 * For a role page it also checks the session on the server:
 *   not logged in → HTTP 401, wrong role → HTTP 403 (main.js then redirects).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');
ini_set('display_errors', '0');

start_secure_session();

/** HTML-escape helper. */
function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

const NAV_LINKS = [
    'student' => [
        'label' => 'Student',
        'links' => [
            'dashboard.html'     => 'Dashboard',
            'clubs.html'         => 'Clubs',
            'events.html'        => 'Events',
            'announcements.html' => 'Announcements',
            'memberships.html'   => 'My Memberships',
            'profile.html'       => 'Profile',
        ],
    ],
    'club_admin' => [
        'label' => 'Club Administrator',
        'links' => [
            'dashboard.html'     => 'Dashboard',
            'club-info.html'     => 'Club Info',
            'members.html'       => 'Members',
            'events.html'        => 'Events',
            'announcements.html' => 'Announcements',
        ],
    ],
    'system_admin' => [
        'label' => 'System Administrator',
        'links' => [
            'dashboard.html'        => 'Dashboard',
            'users.html'            => 'Users',
            'clubs.html'            => 'Clubs',
            'events.html'           => 'Events',
            'announcements.html'    => 'Announcements',
            'reports-settings.html' => 'Reports & Settings',
        ],
    ],
];

$role = is_string($_GET['role'] ?? null) ? $_GET['role'] : 'public';

try {
    $user = current_user();
} catch (PDOException $e) {
    error_log('[club-management] ' . $e->getMessage());
    http_response_code(500);
    echo '<div class="header-inner"><span class="brand">Club & Society<small>Database connection error</small></span></div>';
    exit;
}

// ---------------------------------------------------------------------
// Public pages: index, login, register
// ---------------------------------------------------------------------
if (!isset(NAV_LINKS[$role])) {
    ?>
<div class="header-inner">
<a class="brand" href="index.html">Club & Society<small>YIC Service Portal</small></a>
<nav class="main-nav public-nav">
<?php if ($user): ?>
<a href="<?= h(ROLE_HOME[$user['Role']]) ?>">My Dashboard</a>
<?php else: ?>
<a href="login.html">Login</a>
<a href="register.html">Register</a>
<?php endif; ?>
</nav>
</div>
<?php
    exit;
}

// ---------------------------------------------------------------------
// Role pages: server-side access check
// ---------------------------------------------------------------------
if (!$user) {
    http_response_code(401);
    exit;
}

if ($user['Role'] !== $role) {
    http_response_code(403);
    header('X-Redirect: ' . ROLE_HOME[$user['Role']]);
    exit;
}

$nav = NAV_LINKS[$role];
?>
<div class="header-inner">
<a class="brand" href="dashboard.html">Club & Society<small><?= h($nav['label']) ?></small></a>
<button class="nav-toggle" type="button" aria-expanded="false">Menu</button>
<nav class="main-nav">
<?php foreach ($nav['links'] as $file => $label): ?>
<a href="<?= h($file) ?>"><?= h($label) ?></a>
<?php endforeach; ?>
<span class="nav-user" title="<?= h($user['Email']) ?>"><?= h($user['Name']) ?></span>
<a class="logout-link" href="../login.html">Logout</a>
</nav>
</div>
