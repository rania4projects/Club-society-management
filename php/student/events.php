<?php
/**
 * php/student/events.php
 * GET  action=list     → events of active clubs (not cancelled) + my registration
 * POST action=register → register for an event (id = event ID), within capacity
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$user   = require_role('student');
$userId = (int) $user['UserID'];
$pdo    = db();
$action = request_action();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $sql = "SELECT e.*, c.ClubName,
                   (SELECT COUNT(*) FROM participations p WHERE p.EventID = e.EventID) AS RegCount,
                   (SELECT COUNT(*) FROM participations p WHERE p.EventID = e.EventID
                        AND p.AttendanceStatus = 'attended') AS AttendedCount,
                   (SELECT p2.AttendanceStatus FROM participations p2
                        WHERE p2.EventID = e.EventID AND p2.UserID = ?) AS MyStatus
            FROM events e
            JOIN clubs c ON c.ClubID = e.ClubID
            WHERE c.Status = 'active' AND e.Status <> 'cancelled'
            ORDER BY e.EventDate ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId]);

    json_success([
        'events'              => array_map('map_event', $stmt->fetchAll()),
        'registrationEnabled' => event_registration_enabled(),
    ]);
}

if ($action === 'register') {
    $eventId = required_id();

    if (!event_registration_enabled()) {
        json_error('Event registration is currently disabled.', 403);
    }

    $pdo->beginTransaction();

    try {
        // Lock the event row so two students cannot take the last seat at the same time.
        $stmt = $pdo->prepare(
            "SELECT e.*, c.Status AS ClubStatus FROM events e
             JOIN clubs c ON c.ClubID = e.ClubID
             WHERE e.EventID = ? FOR UPDATE"
        );
        $stmt->execute([$eventId]);
        $event = $stmt->fetch();

        if (!$event || $event['ClubStatus'] !== 'active') {
            $pdo->rollBack();
            json_error('Event not found.', 404);
        }

        if ($event['Status'] !== 'upcoming') {
            $pdo->rollBack();
            json_error('Registration is only available for upcoming events.', 409);
        }

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM participations WHERE EventID = ? AND UserID = ?');
        $stmt->execute([$eventId, $userId]);

        if ((int) $stmt->fetchColumn() > 0) {
            $pdo->rollBack();
            json_error('You are already registered for this event.', 409);
        }

        if ($event['Capacity'] !== null) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM participations WHERE EventID = ?');
            $stmt->execute([$eventId]);

            if ((int) $stmt->fetchColumn() >= (int) $event['Capacity']) {
                $pdo->rollBack();
                json_error('This event is full.', 409);
            }
        }

        $pdo->prepare(
            "INSERT INTO participations (EventID, UserID, RegistrationDate, AttendanceStatus)
             VALUES (?, ?, ?, 'registered')"
        )->execute([$eventId, $userId, date('Y-m-d')]);

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (is_duplicate_error($e)) {
            json_error('You are already registered for this event.', 409);
        }
        throw $e;
    }

    log_activity("{$user['Name']} registered for \"{$event['EventName']}\"", $userId);
    json_success([], 'You are registered for this event.');
}

json_error('Unknown action.', 400);
