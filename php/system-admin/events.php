<?php
/**
 * php/system-admin/events.php
 * GET → all events with club name, registrations and attendance numbers
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET');

require_role('system_admin');

$rows = db()->query(event_select_sql() . ' ORDER BY e.EventDate DESC')->fetchAll();

json_success(['events' => array_map('map_event', $rows)]);
