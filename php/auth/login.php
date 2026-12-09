<?php
/**
 * php/auth/login.php
 * POST email, password, remember → logs the user in.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('POST');

$email    = mb_strtolower(input_str('email'));
$password = (string) ($_POST['password'] ?? '');
$remember = ($_POST['remember'] ?? '') === '1';

$errors = [];
validate_required($errors, 'email', $email, 'Email');
validate_email($errors, 'email', $email);
validate_required($errors, 'password', $password, 'Password');
stop_if_errors($errors);

$stmt = db()->prepare('SELECT * FROM users WHERE LOWER(Email) = ?');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['PasswordHash'])) {
    json_error('Invalid email or password.', 401);
}

if ($user['Status'] !== 'active') {
    json_error('This account is inactive. Contact the System Administrator.', 403);
}

// Upgrade the hash automatically if PHP's default algorithm changes.
if (password_needs_rehash($user['PasswordHash'], PASSWORD_DEFAULT)) {
    db()->prepare('UPDATE users SET PasswordHash = ? WHERE UserID = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), $user['UserID']]);
}

login_user($user, $remember);

json_success([
    'user'     => map_user($user),
    'redirect' => ROLE_HOME[$user['Role']] ?? 'login.html',
], 'Login successful.');
