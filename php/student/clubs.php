<?php
/**
 * php/student/clubs.php
 * GET  action=list&q=    → active clubs (optional search by name or description)
 *                           + the student's membership for each
 * GET  action=dashboard  → numbers for the student dashboard
 * GET  action=announcements → published announcements of active clubs (club news)
 * POST action=request    → request to join a club (clubId)
 * POST action=cancel     → cancel a pending request (id = membership ID)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$user   = require_role('student');
$userId = (int) $user['UserID'];
$pdo    = db();
$action = request_action();

// ---------------------------------------------------------------------
// GET
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'announcements') {
        $stmt = $pdo->query(
            announcement_select_sql() . "
             WHERE a.Status = 'published' AND c.Status = 'active'
             ORDER BY a.PublishDate DESC, a.AnnouncementID DESC"
        );

        json_success(['announcements' => array_map('map_announcement', $stmt->fetchAll())]);
    }

    if ($action === 'dashboard') {
        $clubs = (int) $pdo->query("SELECT COUNT(*) FROM clubs WHERE Status = 'active'")->fetchColumn();

        $events = (int) $pdo->query(
            "SELECT COUNT(*) FROM events e JOIN clubs c ON c.ClubID = e.ClubID
             WHERE e.Status = 'upcoming' AND c.Status = 'active'"
        )->fetchColumn();

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM memberships WHERE UserID = ?');
        $stmt->execute([$userId]);
        $memberships = (int) $stmt->fetchColumn();

        $announcements = (int) $pdo->query(
            "SELECT COUNT(*) FROM announcements a JOIN clubs c ON c.ClubID = a.ClubID
             WHERE a.Status = 'published' AND c.Status = 'active'"
        )->fetchColumn();

        // Next 3 upcoming events (with my registration status).
        $stmt = $pdo->prepare(
            "SELECT e.*, c.ClubName,
                    (SELECT p.AttendanceStatus FROM participations p
                      WHERE p.EventID = e.EventID AND p.UserID = ?) AS MyStatus
             FROM events e JOIN clubs c ON c.ClubID = e.ClubID
             WHERE e.Status = 'upcoming' AND c.Status = 'active' AND e.EventDate >= ?
             ORDER BY e.EventDate ASC
             LIMIT 3"
        );
        $stmt->execute([$userId, date('Y-m-d 00:00:00')]);
        $upcoming = array_map('map_event', $stmt->fetchAll());

        // Latest 3 published announcements.
        $latest = array_map('map_announcement', $pdo->query(
            announcement_select_sql() . "
             WHERE a.Status = 'published' AND c.Status = 'active'
             ORDER BY a.PublishDate DESC, a.AnnouncementID DESC
             LIMIT 3"
        )->fetchAll());

        json_success([
            'upcoming'      => $upcoming,
            'latest'        => $latest,
            'user'          => map_user($user),
            'clubs'         => $clubs,
            'events'        => $events,
            'memberships'   => $memberships,
            'announcements' => $announcements,
        ]);
    }

    $stmt = $pdo->prepare(
        "SELECT c.*,
                (SELECT COUNT(*) FROM memberships m
                  WHERE m.ClubID = c.ClubID AND m.Status = 'approved') AS MemberCount,
                my.MembershipID AS MyMembershipID,
                my.Status       AS MyStatus
         FROM clubs c
         LEFT JOIN memberships my ON my.ClubID = c.ClubID AND my.UserID = ?
         WHERE c.Status = 'active'
           AND (? = '' OR c.ClubName LIKE ? OR c.Description LIKE ?)
         ORDER BY c.ClubName"
    );

    $q    = mb_substr(input_str('q', true), 0, 100);
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $stmt->execute([$userId, $q, $like, $like]);

    $clubs = array_map(function (array $row): array {
        $club = map_club($row);
        $club['membership'] = $row['MyMembershipID'] === null ? null : [
            'id'     => (int) $row['MyMembershipID'],
            'status' => $row['MyStatus'],
        ];
        return $club;
    }, $stmt->fetchAll());

    json_success(['clubs' => $clubs]);
}

// ---------------------------------------------------------------------
// POST
// ---------------------------------------------------------------------
if ($action === 'request') {
    $clubId = required_id('clubId');

    $stmt = $pdo->prepare("SELECT * FROM clubs WHERE ClubID = ? AND Status = 'active'");
    $stmt->execute([$clubId]);
    $club = $stmt->fetch();

    if (!$club) {
        json_error('This club is not available.', 404);
    }

    $stmt = $pdo->prepare('SELECT * FROM memberships WHERE UserID = ? AND ClubID = ?');
    $stmt->execute([$userId, $clubId]);
    $existing = $stmt->fetch();

    $today = date('Y-m-d');

    if ($existing) {
        if ($existing['Status'] === 'pending') {
            json_error('You already have a pending request for this club.', 409);
        }
        if ($existing['Status'] === 'approved') {
            json_error('You are already a member of this club.', 409);
        }

        // Rejected before → send the request again.
        $pdo->prepare("UPDATE memberships SET Status = 'pending', JoinDate = ? WHERE MembershipID = ?")
            ->execute([$today, $existing['MembershipID']]);
    } else {
        try {
            $pdo->prepare("INSERT INTO memberships (UserID, ClubID, JoinDate, Status) VALUES (?, ?, ?, 'pending')")
                ->execute([$userId, $clubId, $today]);
        } catch (PDOException $e) {
            if (is_duplicate_error($e)) {
                json_error('You already requested to join this club.', 409);
            }
            throw $e;
        }
    }

    log_activity("{$user['Name']} requested to join \"{$club['ClubName']}\"", $userId);
    json_success([], 'Membership request sent with Pending status.');
}

if ($action === 'cancel') {
    $id = required_id();

    $stmt = $pdo->prepare("DELETE FROM memberships WHERE MembershipID = ? AND UserID = ? AND Status = 'pending'");
    $stmt->execute([$id, $userId]);

    if ($stmt->rowCount() === 0) {
        json_error('Pending request not found.', 404);
    }

    json_success([], 'Membership request cancelled.');
}

json_error('Unknown action.', 400);
