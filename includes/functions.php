<?php
/**
 * includes/functions.php
 * Shared helpers: JSON output, activity log, settings
 * and helpers that convert database rows to the JSON format used by the JavaScript.
 */

declare(strict_types=1);

// ---------------------------------------------------------------------
// JSON responses (every endpoint finishes with one of these)
// ---------------------------------------------------------------------

/** Sends a success response and stops. */
function json_success(array $data = [], string $message = ''): void
{
    http_response_code(200);
    echo json_encode(
        ['success' => true, 'message' => $message, 'data' => $data],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

/** Sends an error response and stops. */
function json_error(string $message, int $status = 400, array $errors = []): void
{
    // Undo any unfinished database transaction.
    if (function_exists('db')) {
        try {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
        } catch (Throwable $e) {
            // No database connection – nothing to roll back.
        }
    }

    http_response_code($status);
    echo json_encode(
        ['success' => false, 'message' => $message, 'errors' => (object) $errors],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

const ANNOUNCEMENT_STATUSES = ['published', 'draft', 'archived'];

// ---------------------------------------------------------------------
// Activity log + settings
// ---------------------------------------------------------------------

function log_activity(string $text, ?int $userId = null): void
{
    $stmt = db()->prepare('INSERT INTO activity_log (UserID, Description, CreatedAt) VALUES (?, ?, ?)');
    $stmt->execute([$userId, mb_substr($text, 0, 255), date('Y-m-d H:i:s')]);
}

function get_setting(string $key, string $default = ''): string
{
    $stmt = db()->prepare('SELECT SettingValue FROM settings WHERE SettingKey = ?');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return $value === false ? $default : (string) $value;
}

function set_setting(string $key, string $value): void
{
    $pdo = db();
    $stmt = $pdo->prepare('UPDATE settings SET SettingValue = ? WHERE SettingKey = ?');
    $stmt->execute([$value, $key]);

    if ($stmt->rowCount() === 0) {
        $exists = $pdo->prepare('SELECT COUNT(*) FROM settings WHERE SettingKey = ?');
        $exists->execute([$key]);

        if ((int) $exists->fetchColumn() === 0) {
            $pdo->prepare('INSERT INTO settings (SettingKey, SettingValue) VALUES (?, ?)')
                ->execute([$key, $value]);
        }
    }
}

function event_registration_enabled(): bool
{
    return get_setting('event_registration', '1') === '1';
}

/** True when the error is a UNIQUE / duplicate key violation. */
function is_duplicate_error(PDOException $e): bool
{
    return $e->getCode() === '23000' && stripos($e->getMessage(), 'Duplicate') !== false
        || stripos($e->getMessage(), 'UNIQUE constraint failed') !== false;
}

// ---------------------------------------------------------------------
// Club logo upload (used by club administrators and the system administrator)
// ---------------------------------------------------------------------
const LOGO_MAX_BYTES = 2 * 1024 * 1024; // 2 MB
const LOGO_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
];

/**
 * Saves an uploaded logo for a club and returns the path to store in clubs.Logo.
 * Returns the current logo path when no file was sent. Stops with a JSON error
 * when the file is not a valid image.
 */
function save_club_logo(array $club, ?array $file): ?string
{
    $current = $club['Logo'] ?? null;

    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return $current;
    }

    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        json_error('Logo must be an image under 2 MB.', 422, ['logo' => 'Logo must be under 2 MB.']);
    }

    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        json_error('Logo upload failed. Please try again.', 422, ['logo' => 'Logo upload failed.']);
    }

    if ($file['size'] > LOGO_MAX_BYTES) {
        json_error('Logo must be an image under 2 MB.', 422, ['logo' => 'Logo must be under 2 MB.']);
    }

    // Check the real file content, not the name or the browser's type.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);

    if (!isset(LOGO_TYPES[$mime]) || @getimagesize($file['tmp_name']) === false) {
        json_error('Logo must be a JPG, PNG, GIF or WEBP image.', 422, ['logo' => 'Invalid image type.']);
    }

    $dir = __DIR__ . '/../uploads/club-logos/';

    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        json_error('Upload folder is not writable.', 500);
    }

    $fileName = sprintf('club_%d_%s.%s', (int) $club['ClubID'], bin2hex(random_bytes(6)), LOGO_TYPES[$mime]);

    if (!move_uploaded_file($file['tmp_name'], $dir . $fileName)) {
        json_error('Could not save the logo.', 500);
    }

    delete_club_logo($current);

    return 'uploads/club-logos/' . $fileName;
}

/** Deletes a logo file (only files inside uploads/club-logos/). */
function delete_club_logo(?string $path): void
{
    if (!$path || !str_starts_with($path, 'uploads/club-logos/')) {
        return;
    }

    $file = __DIR__ . '/../uploads/club-logos/' . basename($path);

    if (is_file($file)) {
        @unlink($file);
    }
}

// ---------------------------------------------------------------------
// Row → JSON helpers (keep the same field names the JavaScript uses)
// ---------------------------------------------------------------------

function nullable_int($value): ?int
{
    return $value === null || $value === '' ? null : (int) $value;
}

function map_user(array $row): array
{
    return [
        'id'        => (int) $row['UserID'],
        'name'      => $row['Name'],
        'email'     => $row['Email'],
        'studentId' => $row['StudentID'] ?? '',
        'phone'     => $row['Phone'] ?? '',
        'role'      => $row['Role'],
        'status'    => $row['Status'],
        'createdAt' => isset($row['CreatedAt']) ? substr((string) $row['CreatedAt'], 0, 10) : '',
    ];
}

function map_club(array $row): array
{
    return [
        'id'          => (int) $row['ClubID'],
        'managerId'   => nullable_int($row['ManagerID'] ?? null),
        'managerName' => $row['ManagerName'] ?? null,
        'name'        => $row['ClubName'],
        'description' => $row['Description'] ?? '',
        'location'    => $row['Location'] ?? '',
        'logo'        => $row['Logo'] ?? '',
        'status'      => $row['Status'],
        'createdAt'   => isset($row['CreatedAt']) ? substr((string) $row['CreatedAt'], 0, 10) : '',
        'memberCount' => isset($row['MemberCount']) ? (int) $row['MemberCount'] : 0,
    ];
}

function map_membership(array $row): array
{
    return [
        'id'        => (int) $row['MembershipID'],
        'userId'    => (int) $row['UserID'],
        'clubId'    => (int) $row['ClubID'],
        'clubName'  => $row['ClubName'] ?? '',
        'userName'  => $row['Name'] ?? '',
        'studentId' => $row['StudentID'] ?? '',
        'joinDate'  => (string) $row['JoinDate'],
        'status'    => $row['Status'],
    ];
}

function map_event(array $row): array
{
    $dateTime = new DateTime((string) $row['EventDate']);
    $time     = $dateTime->format('H:i');

    return [
        'id'            => (int) $row['EventID'],
        'clubId'        => (int) $row['ClubID'],
        'clubName'      => $row['ClubName'] ?? '',
        'title'         => $row['EventName'],
        'description'   => $row['Description'] ?? '',
        'date'          => $dateTime->format('Y-m-d'),
        'time'          => $time === '00:00' ? '' : $time,
        'location'      => $row['Location'] ?? '',
        'capacity'      => nullable_int($row['Capacity'] ?? null),
        'status'        => $row['Status'],
        'registrations' => isset($row['RegCount']) ? (int) $row['RegCount'] : 0,
        'attended'      => isset($row['AttendedCount']) ? (int) $row['AttendedCount'] : 0,
        'myStatus'      => $row['MyStatus'] ?? null,
        'createdAt'     => isset($row['CreatedAt']) ? substr((string) $row['CreatedAt'], 0, 10) : '',
    ];
}

function map_announcement(array $row): array
{
    return [
        'id'          => (int) $row['AnnouncementID'],
        'clubId'      => (int) $row['ClubID'],
        'clubName'    => $row['ClubName'] ?? '',
        'authorId'    => nullable_int($row['AuthorID'] ?? null),
        'authorName'  => $row['AuthorName'] ?? '',
        'title'       => $row['Title'],
        'content'     => $row['Content'],
        'publishDate' => (string) $row['PublishDate'],
        'status'      => $row['Status'],
    ];
}

function map_participation(array $row): array
{
    return [
        'id'               => (int) $row['ParticipationID'],
        'eventId'          => (int) $row['EventID'],
        'userId'           => (int) $row['UserID'],
        'userName'         => $row['Name'] ?? '',
        'studentId'        => $row['StudentID'] ?? '',
        'registrationDate' => (string) $row['RegistrationDate'],
        'attendanceStatus' => $row['AttendanceStatus'],
    ];
}

/** Event list SQL shared by several endpoints (registration counts included). */
function event_select_sql(): string
{
    return "SELECT e.*, c.ClubName,
                   (SELECT COUNT(*) FROM participations p WHERE p.EventID = e.EventID) AS RegCount,
                   (SELECT COUNT(*) FROM participations p WHERE p.EventID = e.EventID
                        AND p.AttendanceStatus = 'attended') AS AttendedCount
            FROM events e
            JOIN clubs c ON c.ClubID = e.ClubID";
}

/** Announcement list SQL shared by several endpoints. */
function announcement_select_sql(): string
{
    return "SELECT a.*, c.ClubName, u.Name AS AuthorName
            FROM announcements a
            JOIN clubs c ON c.ClubID = a.ClubID
            LEFT JOIN users u ON u.UserID = a.AuthorID";
}
