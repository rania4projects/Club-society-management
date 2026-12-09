<?php
/**
 * php/system-admin/reports.php
 * GET  action=dashboard → dashboard numbers + recent activities
 * GET  action=report    → system report (metric / value rows)
 * GET  action=settings  → current system settings
 * POST action=settings  → save system settings (eventRegistration = 1 / 0)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$admin  = require_role('system_admin');
$pdo    = db();
$action = request_action('dashboard');

$count = fn (string $sql): int => (int) $pdo->query($sql)->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'dashboard') {
        $activities = $pdo->query(
            'SELECT ActivityID, Description, CreatedAt FROM activity_log ORDER BY CreatedAt DESC, ActivityID DESC LIMIT 10'
        )->fetchAll();

        json_success([
            'users'        => $count('SELECT COUNT(*) FROM users'),
            'clubs'        => $count('SELECT COUNT(*) FROM clubs'),
            'pendingClubs' => $count("SELECT COUNT(*) FROM clubs WHERE Status = 'pending'"),
            'events'       => $count("SELECT COUNT(*) FROM events WHERE Status = 'upcoming'"),
            'activities'   => array_map(fn (array $row): array => [
                'id'   => (int) $row['ActivityID'],
                'date' => substr((string) $row['CreatedAt'], 0, 16),
                'text' => $row['Description'],
            ], $activities),
        ]);
    }

    if ($action === 'report') {
        $rows = [
            ['Total users',                 $count('SELECT COUNT(*) FROM users')],
            ['Students',                    $count("SELECT COUNT(*) FROM users WHERE Role = 'student'")],
            ['Club administrators',         $count("SELECT COUNT(*) FROM users WHERE Role = 'club_admin'")],
            ['System administrators',       $count("SELECT COUNT(*) FROM users WHERE Role = 'system_admin'")],
            ['Total clubs',                 $count('SELECT COUNT(*) FROM clubs')],
            ['Active clubs',                $count("SELECT COUNT(*) FROM clubs WHERE Status = 'active'")],
            ['Pending clubs',               $count("SELECT COUNT(*) FROM clubs WHERE Status = 'pending'")],
            ['Approved memberships',        $count("SELECT COUNT(*) FROM memberships WHERE Status = 'approved'")],
            ['Pending membership requests', $count("SELECT COUNT(*) FROM memberships WHERE Status = 'pending'")],
            ['Events',                      $count('SELECT COUNT(*) FROM events')],
            ['Upcoming events',             $count("SELECT COUNT(*) FROM events WHERE Status = 'upcoming'")],
            ['Event registrations',         $count('SELECT COUNT(*) FROM participations')],
            ['Attended registrations',      $count("SELECT COUNT(*) FROM participations WHERE AttendanceStatus = 'attended'")],
            ['Announcements',               $count('SELECT COUNT(*) FROM announcements')],
        ];

        log_activity('System report generated', (int) $admin['UserID']);
        json_success(['rows' => $rows, 'generatedAt' => date('Y-m-d H:i')], 'Report generated successfully.');
    }

    if ($action === 'settings') {
        json_success(['eventRegistration' => event_registration_enabled()]);
    }

    json_error('Unknown action.', 400);
}

if ($action === 'settings') {
    $enabled = ($_POST['eventRegistration'] ?? '') === '1';

    set_setting('event_registration', $enabled ? '1' : '0');
    log_activity('Event registration ' . ($enabled ? 'enabled' : 'disabled'), (int) $admin['UserID']);

    json_success(['eventRegistration' => $enabled], 'Settings saved successfully.');
}

json_error('Unknown action.', 400);
