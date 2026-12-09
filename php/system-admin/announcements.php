<?php
/**
 * php/system-admin/announcements.php
 * GET  action=list    → all announcements + active clubs for the "Club" list
 * POST action=save    → publish (no id) or update (id) an announcement for any club
 * POST action=delete  → delete an announcement (id)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$admin   = require_role('system_admin');
$adminId = (int) $admin['UserID'];
$pdo     = db();
$action  = request_action();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $announcements = $pdo->query(
        announcement_select_sql() . ' ORDER BY a.PublishDate DESC, a.AnnouncementID DESC'
    )->fetchAll();

    $clubs = $pdo->query("SELECT * FROM clubs WHERE Status = 'active' ORDER BY ClubName")->fetchAll();

    json_success([
        'announcements' => array_map('map_announcement', $announcements),
        'clubs'         => array_map('map_club', $clubs),
    ]);
}

if ($action === 'save') {
    $id      = input_int('id');
    $clubId  = input_int('clubId');
    $title   = input_str('title');
    $content = input_str('content');
    $status  = input_str('status') ?: 'published';

    $errors = [];
    if ($clubId === null) {
        $errors['aClub'] = 'Select a club before publishing the announcement.';
    }
    validate_required($errors, 'aTitle', $title, 'Title');
    validate_max_length($errors, 'aTitle', $title, 150, 'Title');
    validate_required($errors, 'aContent', $content, 'Content');
    validate_max_length($errors, 'aContent', $content, 5000, 'Content');
    validate_in($errors, 'aStatus', $status, ANNOUNCEMENT_STATUSES, 'Status');
    stop_if_errors($errors);

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM clubs WHERE ClubID = ?');
    $stmt->execute([$clubId]);
    if ((int) $stmt->fetchColumn() === 0) {
        json_error('Club not found.', 404, ['aClub' => 'Club not found.']);
    }

    if ($id) {
        $stmt = $pdo->prepare('SELECT * FROM announcements WHERE AnnouncementID = ?');
        $stmt->execute([$id]);
        $item = $stmt->fetch();

        if (!$item) {
            json_error('Announcement not found.', 404);
        }

        // Publishing a draft / archived item sets today's publish date.
        $publishDate = ($status === 'published' && $item['Status'] !== 'published')
            ? date('Y-m-d')
            : $item['PublishDate'];

        $pdo->prepare(
            'UPDATE announcements SET ClubID = ?, Title = ?, Content = ?, Status = ?, PublishDate = ? WHERE AnnouncementID = ?'
        )->execute([$clubId, $title, $content, $status, $publishDate, $id]);

        json_success([], 'Announcement updated.');
    }

    $pdo->prepare(
        'INSERT INTO announcements (ClubID, AuthorID, Title, Content, PublishDate, Status)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$clubId, $adminId, $title, $content, date('Y-m-d'), $status]);

    $newId = (int) $pdo->lastInsertId();

    log_activity("Announcement \"$title\" " . ($status === 'published' ? 'published' : "saved as $status"), $adminId);
    json_success(['id' => $newId], $status === 'published' ? 'Announcement published successfully.' : 'Announcement saved as ' . $status . '.');
}

if ($action === 'delete') {
    $id = required_id();

    $stmt = $pdo->prepare('SELECT Title FROM announcements WHERE AnnouncementID = ?');
    $stmt->execute([$id]);
    $title = $stmt->fetchColumn();

    if ($title === false) {
        json_error('Announcement not found.', 404);
    }

    $pdo->prepare('DELETE FROM announcements WHERE AnnouncementID = ?')->execute([$id]);
    log_activity("Announcement \"$title\" deleted", $adminId);

    json_success([], 'Announcement deleted.');
}

json_error('Unknown action.', 400);
