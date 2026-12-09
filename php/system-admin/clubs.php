<?php
/**
 * php/system-admin/clubs.php
 * GET  action=list     → all clubs with their administrator
 * GET  action=managers → active club administrators (for the "assign" list)
 * POST action=save     → create (no id) or update (id) a club, assign administrator,
 *                        optional logo upload (multipart "logo")
 * POST action=approve  → approve a pending club
 * POST action=toggle   → activate / deactivate
 * POST action=delete   → delete club (memberships, events, registrations and
 *                         announcements are removed by FK cascade)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$admin   = require_role('system_admin');
$adminId = (int) $admin['UserID'];
$pdo     = db();
$action  = request_action();

function find_club(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM clubs WHERE ClubID = ?');
    $stmt->execute([$id]);
    $club = $stmt->fetch();

    if (!$club) {
        json_error('Club not found.', 404);
    }

    return $club;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'managers') {
        $rows = $pdo->query(
            "SELECT * FROM users WHERE Role = 'club_admin' AND Status = 'active' ORDER BY Name"
        )->fetchAll();

        json_success(['managers' => array_map('map_user', $rows)]);
    }

    $rows = $pdo->query(
        "SELECT c.*, u.Name AS ManagerName,
                (SELECT COUNT(*) FROM memberships m
                  WHERE m.ClubID = c.ClubID AND m.Status = 'approved') AS MemberCount
         FROM clubs c
         LEFT JOIN users u ON u.UserID = c.ManagerID
         ORDER BY c.CreatedAt DESC, c.ClubID DESC"
    )->fetchAll();

    json_success(['clubs' => array_map('map_club', $rows)]);
}

if ($action === 'save') {
    $id          = input_int('id');
    $name        = input_str('name');
    $description = input_str('description');
    $location    = input_str('location');
    $managerId   = input_int('managerId');
    $status      = input_str('status');

    $errors = [];
    validate_required($errors, 'clubName', $name, 'Club name');
    validate_max_length($errors, 'clubName', $name, 120, 'Club name');
    validate_required($errors, 'clubDescription', $description, 'Description');
    validate_max_length($errors, 'clubDescription', $description, 2000, 'Description');
    validate_required($errors, 'clubLocation', $location, 'Location');
    validate_max_length($errors, 'clubLocation', $location, 150, 'Location');
    validate_in($errors, 'clubStatus', $status, ['pending', 'active', 'inactive'], 'Status');
    stop_if_errors($errors);

    if ($managerId !== null) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE UserID = ? AND Role = 'club_admin' AND Status = 'active'");
        $stmt->execute([$managerId]);

        if ((int) $stmt->fetchColumn() === 0) {
            json_error('Choose an active club administrator.', 422, ['clubManager' => 'Choose an active club administrator.']);
        }
    }

    $check = $pdo->prepare('SELECT COUNT(*) FROM clubs WHERE LOWER(ClubName) = LOWER(?) AND ClubID <> ?');
    $check->execute([$name, $id ?? 0]);

    if ((int) $check->fetchColumn() > 0) {
        json_error('A club with this name already exists.', 409, ['clubName' => 'A club with this name already exists.']);
    }

    if ($id) {
        $club = find_club($pdo, $id);
        $logo = save_club_logo($club, $_FILES['logo'] ?? null);

        $pdo->prepare(
            'UPDATE clubs SET ClubName = ?, Description = ?, Location = ?, ManagerID = ?, Status = ?, Logo = ? WHERE ClubID = ?'
        )->execute([$name, $description, $location, $managerId, $status, $logo, $id]);

        log_activity("Club \"$name\" updated", $adminId);
        json_success([], 'Club updated.');
    }

    // The club and its logo are saved together: if the logo is invalid, nothing is saved.
    $pdo->beginTransaction();

    $pdo->prepare(
        'INSERT INTO clubs (ManagerID, ClubName, Description, Location, Logo, Status, CreatedAt)
         VALUES (?, ?, ?, ?, NULL, ?, ?)'
    )->execute([$managerId, $name, $description, $location, $status, date('Y-m-d H:i:s')]);

    $newId = (int) $pdo->lastInsertId();

    $logo = save_club_logo(['ClubID' => $newId, 'Logo' => null], $_FILES['logo'] ?? null);
    if ($logo) {
        $pdo->prepare('UPDATE clubs SET Logo = ? WHERE ClubID = ?')->execute([$logo, $newId]);
    }

    $pdo->commit();

    log_activity("Club \"$name\" created", $adminId);
    json_success(['id' => $newId], 'Club created.');
}

if ($action === 'approve') {
    $club = find_club($pdo, required_id());

    $pdo->prepare("UPDATE clubs SET Status = 'active' WHERE ClubID = ?")->execute([$club['ClubID']]);
    log_activity("Club \"{$club['ClubName']}\" approved", $adminId);

    json_success([], 'Club approved.');
}

if ($action === 'toggle') {
    $club   = find_club($pdo, required_id());
    $status = $club['Status'] === 'active' ? 'inactive' : 'active';

    $pdo->prepare('UPDATE clubs SET Status = ? WHERE ClubID = ?')->execute([$status, $club['ClubID']]);
    log_activity("Club \"{$club['ClubName']}\" $status", $adminId);

    json_success(['status' => $status], "Club $status.");
}

if ($action === 'delete') {
    $club = find_club($pdo, required_id());

    $pdo->beginTransaction();
    $pdo->prepare(
        'DELETE FROM participations WHERE EventID IN (SELECT EventID FROM events WHERE ClubID = ?)'
    )->execute([$club['ClubID']]);
    $pdo->prepare('DELETE FROM events WHERE ClubID = ?')->execute([$club['ClubID']]);
    $pdo->prepare('DELETE FROM memberships WHERE ClubID = ?')->execute([$club['ClubID']]);
    $pdo->prepare('DELETE FROM announcements WHERE ClubID = ?')->execute([$club['ClubID']]);
    $pdo->prepare('DELETE FROM clubs WHERE ClubID = ?')->execute([$club['ClubID']]);
    $pdo->commit();

    delete_club_logo($club['Logo']);

    log_activity("Club \"{$club['ClubName']}\" deleted", $adminId);
    json_success([], 'Club deleted.');
}

json_error('Unknown action.', 400);
