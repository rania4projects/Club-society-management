<?php
/**
 * php/student/profile.php
 * GET  → current student's profile
 * POST action=update   → update name, email, student ID and phone
 * POST action=password → change password (currentPassword, newPassword, confirmNewPassword)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$user = require_role('student');
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_success(['user' => map_user($user)]);
}

if (request_action('update') === 'password') {
    $current = (string) ($_POST['currentPassword'] ?? '');
    $new     = (string) ($_POST['newPassword'] ?? '');
    $confirm = (string) ($_POST['confirmNewPassword'] ?? '');

    $errors = [];
    validate_required($errors, 'currentPassword', $current, 'Current password');
    validate_required($errors, 'newPassword', $new, 'New password');
    validate_min_length($errors, 'newPassword', $new, 6, 'New password');
    validate_max_length($errors, 'newPassword', $new, 72, 'New password');

    if ($new !== $confirm) {
        $errors['confirmNewPassword'] = 'Passwords do not match.';
    }

    stop_if_errors($errors);

    if (!password_verify($current, $user['PasswordHash'])) {
        json_error('Current password is incorrect.', 422, ['currentPassword' => 'Current password is incorrect.']);
    }

    $pdo->prepare('UPDATE users SET PasswordHash = ? WHERE UserID = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), $user['UserID']]);

    // New session ID after a password change.
    session_regenerate_id(true);
    log_activity("{$user['Name']} changed their password", (int) $user['UserID']);

    json_success([], 'Password changed successfully.');
}

$name      = input_str('fullName');
$email     = mb_strtolower(input_str('email'));
$studentId = input_str('studentId');
$phone     = input_str('phone');

$errors = [];
validate_required($errors, 'fullName', $name, 'Full name');
validate_max_length($errors, 'fullName', $name, 100, 'Full name');
validate_required($errors, 'email', $email, 'Email');
validate_email($errors, 'email', $email);
validate_max_length($errors, 'email', $email, 150, 'Email');
validate_required($errors, 'studentId', $studentId, 'Student ID');
validate_student_id($errors, 'studentId', $studentId);
validate_required($errors, 'phone', $phone, 'Phone number');
validate_phone($errors, 'phone', $phone);
stop_if_errors($errors);

$check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE LOWER(Email) = ? AND UserID <> ?');
$check->execute([$email, $user['UserID']]);

if ((int) $check->fetchColumn() > 0) {
    json_error('This email is already used.', 409, ['email' => 'This email is already used.']);
}

$pdo->prepare('UPDATE users SET Name = ?, Email = ?, StudentID = ?, Phone = ? WHERE UserID = ?')
    ->execute([$name, $email, $studentId, $phone, $user['UserID']]);

$stmt = $pdo->prepare('SELECT * FROM users WHERE UserID = ?');
$stmt->execute([$user['UserID']]);

json_success(['user' => map_user($stmt->fetch())], 'Profile updated successfully.');
