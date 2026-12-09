<?php
/**
 * php/auth/logout.php
 * POST → ends the session.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('POST');

logout_user();

json_success(['redirect' => 'login.html'], 'Logged out.');
