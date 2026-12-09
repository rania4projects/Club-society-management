<?php
/**
 * php/student/memberships.php
 * GET  action=list   → the student's memberships (all statuses)
 * POST action=leave  → leave an approved club (id = membership ID)
 * POST action=cancel → cancel a pending request (id = membership ID)
 * (Requesting again is handled by php/student/clubs.php action=request.)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$user   = require_role('student');
$userId = (int) $user['UserID'];
$pdo    = db();
$action = request_action();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare(
        'SELECT m.*, c.ClubName, c.Status AS ClubStatus
         FROM memberships m
         JOIN clubs c ON c.ClubID = m.ClubID
         WHERE m.UserID = ?
         ORDER BY m.JoinDate DESC, m.MembershipID DESC'
    );
    $stmt->execute([$userId]);

    $list = array_map(function (array $row): array {
        $item = map_membership($row);
        $item['clubStatus'] = $row['ClubStatus'];
        return $item;
    }, $stmt->fetchAll());

    json_success(['memberships' => $list]);
}

if ($action === 'leave' || $action === 'cancel') {
    $id     = required_id();
    $status = $action === 'leave' ? 'approved' : 'pending';

    $stmt = $pdo->prepare(
        'SELECT m.*, c.ClubName FROM memberships m JOIN clubs c ON c.ClubID = m.ClubID
         WHERE m.MembershipID = ? AND m.UserID = ? AND m.Status = ?'
    );
    $stmt->execute([$id, $userId, $status]);
    $membership = $stmt->fetch();

    if (!$membership) {
        json_error('Membership not found.', 404);
    }

    $pdo->prepare('DELETE FROM memberships WHERE MembershipID = ?')->execute([$id]);

    if ($action === 'leave') {
        log_activity("{$user['Name']} left \"{$membership['ClubName']}\"", $userId);
    }

    json_success([], $action === 'leave' ? 'Membership removed.' : 'Membership request cancelled.');
}

json_error('Unknown action.', 400);
