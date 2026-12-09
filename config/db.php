<?php
/**
 * config/db.php
 * MySQL connection using PDO.
 * Change the values below to match your XAMPP / WAMP / server settings.
 */

declare(strict_types=1);

const DB_HOST    = 'localhost';
const DB_PORT    = '3306';
const DB_NAME    = 'club_management';
const DB_USER    = 'root';
const DB_PASS    = '';
const DB_CHARSET = 'utf8mb4';

// Local time used for dates saved by PHP (join date, publish date, activity log…)
date_default_timezone_set('Asia/Riyadh');

/**
 * Returns one shared PDO connection for the whole request.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}
