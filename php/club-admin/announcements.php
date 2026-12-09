<?php
/**
 * php/club-admin/announcements.php
 * GET  ?clubId=        → announcements of a managed club
 * POST action=save     → publish (no id) or update (id) an announcement / activity update
 * POST action=delete   → delete an announcement (id)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$user   = require_role('club_admin');
$userId = (int) $user['UserID'];
$pdo    = db();
$action = request_action();

/** Loads an announcement that belongs to a club managed by this user. */
function managed_announcement(PDO $pdo, array $user, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM announcements WHERE AnnouncementID = ?');
    $stmt->execute([$id]);
    $item = $stmt->fetch();

    if (!$item) {
        json_error('Announcement not found.', 404);
    }

    require_managed_club($user, (int) $item['ClubID']);
    return $item;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $club = require_managed_club($user, required_id('clubId', true));

    $stmt = $pdo->prepare(
        announcement_select_sql() . ' WHERE a.ClubID = ? ORDER BY a.PublishDate DESC, a.AnnouncementID DESC'
    );
    $stmt->execute([$club['ClubID']]);

    json_success(['announcements' => array_map('map_announcement', $stmt->fetchAll())]);
}

if ($action === 'save') {
    $id      = input_int('id');
    $title   = input_str('title');
    $content = input_str('content');
    $status  = input_str('status') ?: 'published';

    $errors = [];
    validate_required($errors, 'aTitle', $title, 'Title');
    validate_max_length($errors, 'aTitle', $title, 150, 'Title');
    validate_required($errors, 'aContent', $content, 'Content');
    validate_max_length($errors, 'aContent', $content, 5000, 'Content');
    validate_in($errors, 'aStatus', $status, ANNOUNCEMENT_STATUSES, 'Status');
    stop_if_errors($errors);

    if ($id) {
        $item   = managed_announcement($pdo, $user, $id);
        $clubId = input_int('clubId') ?? (int) $item['ClubID'];
        require_managed_club($user, $clubId);

        // Publishing a draft / archived item sets today's publish date.
        $publishDate = ($status === 'published' && $item['Status'] !== 'published')
            ? date('Y-m-d')
            : $item['PublishDate'];

        $pdo->prepare(
            'UPDATE announcements SET Title = ?, Content = ?, ClubID = ?, Status = ?, PublishDate = ? WHERE AnnouncementID = ?'
        )->execute([$title, $content, $clubId, $status, $publishDate, $id]);

        json_success([], 'Announcement updated.');
    }

    $club = require_managed_club($user, required_id('clubId'));

    $pdo->prepare(
        'INSERT INTO announcements (ClubID, AuthorID, Title, Content, PublishDate, Status)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$club['ClubID'], $userId, $title, $content, date('Y-m-d'), $status]);

    $newId = (int) $pdo->lastInsertId();

    log_activity("Announcement \"$title\" " . ($status === 'published' ? 'published' : "saved as $status"), $userId);
    json_success(['id' => $newId], $status === 'published' ? 'Announcement published successfully.' : 'Announcement saved as ' . $status . '.');
}

if ($action === 'delete') {
    $item = managed_announcement($pdo, $user, required_id());

    $pdo->prepare('DELETE FROM announcements WHERE AnnouncementID = ?')->execute([$item['AnnouncementID']]);
    log_activity("Announcement \"{$item['Title']}\" deleted", $userId);

    json_success([], 'Announcement deleted.');
}

json_error('Unknown action.', 400);
