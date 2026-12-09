<?php
/**
 * includes/footer.php
 * Shared footer for every HTML page.
 * Each page has <footer id="siteFooter"> and js/main.js loads this file with AJAX.
 */

declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');

date_default_timezone_set('Asia/Riyadh');
?>
Club & Society Management System · © <?= date('Y') ?>
