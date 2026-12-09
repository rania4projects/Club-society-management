<?php
/**
 * php/club-admin/club.php
 * GET  action=list                → clubs assigned to the logged-in club administrator
 * GET  action=dashboard&clubId=   → numbers for the club administrator dashboard
 * POST action=update              → edit club information + optional logo upload
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$user   = require_role('club_admin');
$userId = (int) $user['UserID'];
$pdo    = db();
$action = request_action();

// ---------------------------------------------------------------------
// GET
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'dashboard') {
        $club   = require_managed_club($user, required_id('clubId', true));
        $clubId = (int) $club['ClubID'];

        $count = function (string $sql) use ($pdo, $clubId): int {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$clubId]);
            return (int) $stmt->fetchColumn();
        };

        json_success([
            'club'          => map_club($club),
            'members'       => $count("SELECT COUNT(*) FROM memberships WHERE ClubID = ? AND Status = 'approved'"),
            'pending'       => $count("SELECT COUNT(*) FROM memberships WHERE ClubID = ? AND Status = 'pending'"),
            'events'        => $count('SELECT COUNT(*) FROM events WHERE ClubID = ?'),
            'announcements' => $count('SELECT COUNT(*) FROM announcements WHERE ClubID = ?'),
        ]);
    }

    $stmt = $pdo->prepare('SELECT * FROM clubs WHERE ManagerID = ? ORDER BY ClubName');
    $stmt->execute([$userId]);

    json_success(['clubs' => array_map('map_club', $stmt->fetchAll())]);
}

// ---------------------------------------------------------------------
// POST action=update
// ---------------------------------------------------------------------
if ($action === 'update') {
    $club   = require_managed_club($user, required_id('clubId'));
    $clubId = (int) $club['ClubID'];

    $name        = input_str('name');
    $description = input_str('description');
    $location    = input_str('location');

    $errors = [];
    validate_required($errors, 'clubName', $name, 'Club name');
    validate_max_length($errors, 'clubName', $name, 120, 'Club name');
    validate_required($errors, 'description', $description, 'Description');
    validate_max_length($errors, 'description', $description, 2000, 'Description');
    validate_required($errors, 'location', $location, 'Location');
    validate_max_length($errors, 'location', $location, 150, 'Location');
    stop_if_errors($errors);

    $check = $pdo->prepare('SELECT COUNT(*) FROM clubs WHERE LOWER(ClubName) = LOWER(?) AND ClubID <> ?');
    $check->execute([$name, $clubId]);

    if ((int) $check->fetchColumn() > 0) {
        json_error('Another club already uses this name.', 409, ['clubName' => 'Another club already uses this name.']);
    }

    // Optional logo upload (see includes/functions.php).
    $logoPath = save_club_logo($club, $_FILES['logo'] ?? null);

    $pdo->prepare('UPDATE clubs SET ClubName = ?, Description = ?, Location = ?, Logo = ? WHERE ClubID = ?')
        ->execute([$name, $description, $location, $logoPath, $clubId]);

    log_activity("Club \"$name\" updated", $userId);

    $stmt = $pdo->prepare('SELECT * FROM clubs WHERE ClubID = ?');
    $stmt->execute([$clubId]);

    json_success(['club' => map_club($stmt->fetch())], 'Club information saved successfully.');
}

json_error('Unknown action.', 400);
