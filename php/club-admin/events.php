<?php
/**
 * php/club-admin/events.php
 * GET  ?clubId=                     → events of a managed club
 * GET  action=registrations&id=     → registrations + attendance for one event
 * POST action=save                  → create (no id) or update (id) an event
 * POST action=cancel                → set status to cancelled
 * POST action=delete                → delete event (registrations are deleted by FK cascade)
 * POST action=attendance            → set attendance (id = participation ID, status)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$user   = require_role('club_admin');
$userId = (int) $user['UserID'];
$pdo    = db();
$action = request_action();

const EVENT_STATUSES      = ['upcoming', 'ongoing', 'completed', 'cancelled'];
const ATTENDANCE_STATUSES = ['registered', 'attended', 'absent'];

/** Loads an event and checks that its club is managed by this user. */
function managed_event(PDO $pdo, array $user, int $eventId): array
{
    $stmt = $pdo->prepare('SELECT * FROM events WHERE EventID = ?');
    $stmt->execute([$eventId]);
    $event = $stmt->fetch();

    if (!$event) {
        json_error('Event not found.', 404);
    }

    require_managed_club($user, (int) $event['ClubID']);
    return $event;
}

// ---------------------------------------------------------------------
// GET
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'registrations') {
        $event = managed_event($pdo, $user, required_id('id', true));

        $stmt = $pdo->prepare(
            'SELECT p.*, u.Name, u.StudentID FROM participations p
             JOIN users u ON u.UserID = p.UserID
             WHERE p.EventID = ?
             ORDER BY u.Name'
        );
        $stmt->execute([$event['EventID']]);

        json_success([
            'event'         => map_event($event),
            'registrations' => array_map('map_participation', $stmt->fetchAll()),
        ]);
    }

    $club = require_managed_club($user, required_id('clubId', true));

    $stmt = $pdo->prepare(event_select_sql() . ' WHERE e.ClubID = ? ORDER BY e.EventDate DESC');
    $stmt->execute([$club['ClubID']]);

    json_success(['events' => array_map('map_event', $stmt->fetchAll())]);
}

// ---------------------------------------------------------------------
// POST action=save
// ---------------------------------------------------------------------
if ($action === 'save') {
    $id          = input_int('id');
    $title       = input_str('title');
    $description = input_str('description');
    $date        = input_str('date');
    $time        = input_str('time');
    $location    = input_str('location');
    $capacityRaw = input_str('capacity');
    $status      = input_str('status') ?: 'upcoming';

    $errors = [];
    validate_required($errors, 'eventTitle', $title, 'Event title');
    validate_max_length($errors, 'eventTitle', $title, 150, 'Event title');
    validate_max_length($errors, 'eventDescription', $description, 2000, 'Description');
    validate_required($errors, 'eventDate', $date, 'Date');
    validate_date($errors, 'eventDate', $date, 'Date');
    validate_time($errors, 'eventTime', $time, 'Time');
    validate_required($errors, 'eventLocation', $location, 'Location');
    validate_max_length($errors, 'eventLocation', $location, 150, 'Location');
    validate_in($errors, 'eventStatus', $status, EVENT_STATUSES, 'Status');

    $capacity = null;
    if ($capacityRaw !== '') {
        if (!preg_match('/^\d+$/', $capacityRaw) || (int) $capacityRaw < 1) {
            $errors['eventCapacity'] = 'Capacity must be at least 1.';
        } else {
            $capacity = (int) $capacityRaw;
        }
    }

    stop_if_errors($errors);

    $eventDate = $date . ' ' . ($time !== '' ? $time : '00:00') . ':00';

    if ($id) {
        $event = managed_event($pdo, $user, $id);

        if ($capacity !== null) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM participations WHERE EventID = ?');
            $stmt->execute([$id]);
            $registered = (int) $stmt->fetchColumn();

            if ($capacity < $registered) {
                json_error(
                    "Capacity cannot be less than the $registered students already registered.",
                    422,
                    ['eventCapacity' => "At least $registered (already registered)."]
                );
            }
        }

        $pdo->prepare(
            'UPDATE events SET EventName = ?, Description = ?, EventDate = ?, Location = ?, Capacity = ?, Status = ?
             WHERE EventID = ?'
        )->execute([$title, $description, $eventDate, $location, $capacity, $status, $id]);

        log_activity("Event \"$title\" updated", $userId);
        json_success([], 'Event updated.');
    }

    $club = require_managed_club($user, required_id('clubId'));

    $pdo->prepare(
        'INSERT INTO events (ClubID, EventName, Description, EventDate, Location, Capacity, Status, CreatedAt)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$club['ClubID'], $title, $description, $eventDate, $location, $capacity, $status, date('Y-m-d H:i:s')]);

    $newId = (int) $pdo->lastInsertId();

    log_activity("Event \"$title\" created", $userId);
    json_success(['id' => $newId], 'Event added.');
}

// ---------------------------------------------------------------------
// POST action=cancel / delete
// ---------------------------------------------------------------------
if ($action === 'cancel') {
    $event = managed_event($pdo, $user, required_id());

    $pdo->prepare("UPDATE events SET Status = 'cancelled' WHERE EventID = ?")->execute([$event['EventID']]);
    log_activity("Event \"{$event['EventName']}\" cancelled", $userId);

    json_success([], 'Event cancelled.');
}

if ($action === 'delete') {
    $event = managed_event($pdo, $user, required_id());

    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM participations WHERE EventID = ?')->execute([$event['EventID']]);
    $pdo->prepare('DELETE FROM events WHERE EventID = ?')->execute([$event['EventID']]);
    $pdo->commit();

    log_activity("Event \"{$event['EventName']}\" deleted", $userId);
    json_success([], 'Event deleted.');
}

// ---------------------------------------------------------------------
// POST action=attendance
// ---------------------------------------------------------------------
if ($action === 'attendance') {
    $id     = required_id();
    $status = input_str('status');

    if (!in_array($status, ATTENDANCE_STATUSES, true)) {
        json_error('Invalid attendance status.', 422);
    }

    $stmt = $pdo->prepare('SELECT * FROM participations WHERE ParticipationID = ?');
    $stmt->execute([$id]);
    $participation = $stmt->fetch();

    if (!$participation) {
        json_error('Registration not found.', 404);
    }

    managed_event($pdo, $user, (int) $participation['EventID']);

    $pdo->prepare('UPDATE participations SET AttendanceStatus = ? WHERE ParticipationID = ?')->execute([$status, $id]);

    json_success([], 'Attendance saved.');
}

json_error('Unknown action.', 400);
