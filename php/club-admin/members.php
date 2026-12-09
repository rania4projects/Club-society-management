<?php
/**
 * php/club-admin/members.php
 * GET  ?clubId=        → membership requests + members of a managed club
 * POST action=approve  → approve a request (id = membership ID)
 * POST action=reject   → reject a request
 * POST action=remove   → remove an approved member
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$user   = require_role('club_admin');
$pdo    = db();
$action = request_action();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $club = require_managed_club($user, required_id('clubId', true));

    $stmt = $pdo->prepare(
        "SELECT m.*, u.Name, u.StudentID, u.Email
         FROM memberships m
         JOIN users u ON u.UserID = m.UserID
         WHERE m.ClubID = ?
         ORDER BY FIELD(m.Status, 'pending', 'approved', 'rejected'), m.JoinDate DESC"
    );
    $stmt->execute([$club['ClubID']]);

    json_success(['members' => array_map('map_membership', $stmt->fetchAll())]);
}

if (in_array($action, ['approve', 'reject', 'remove'], true)) {
    $id = required_id();

    $stmt = $pdo->prepare(
        'SELECT m.*, u.Name, c.ClubName FROM memberships m
         JOIN users u ON u.UserID = m.UserID
         JOIN clubs c ON c.ClubID = m.ClubID
         WHERE m.MembershipID = ?'
    );
    $stmt->execute([$id]);
    $membership = $stmt->fetch();

    if (!$membership) {
        json_error('Membership not found.', 404);
    }

    require_managed_club($user, (int) $membership['ClubID']);

    if ($action === 'remove') {
        $pdo->prepare('DELETE FROM memberships WHERE MembershipID = ?')->execute([$id]);
        log_activity("{$membership['Name']} removed from \"{$membership['ClubName']}\"", (int) $user['UserID']);
        json_success([], 'Member removed.');
    }

    $status = $action === 'approve' ? 'approved' : 'rejected';

    $pdo->prepare('UPDATE memberships SET Status = ? WHERE MembershipID = ?')->execute([$status, $id]);
    log_activity("Membership of {$membership['Name']} in \"{$membership['ClubName']}\" $status", (int) $user['UserID']);

    json_success([], $action === 'approve' ? 'Membership approved.' : 'Membership rejected.');
}

json_error('Unknown action.', 400);
