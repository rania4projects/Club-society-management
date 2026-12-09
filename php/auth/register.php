<?php
/**
 * php/auth/register.php
 * POST fullName, email, studentId, phone, password, confirmPassword
 * Creates a new student account and logs it in.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('POST');

$name      = input_str('fullName');
$email     = mb_strtolower(input_str('email'));
$studentId = input_str('studentId');
$phone     = input_str('phone');
$password  = (string) ($_POST['password'] ?? '');
$confirm   = (string) ($_POST['confirmPassword'] ?? '');

$errors = [];
validate_required($errors, 'fullName', $name, 'Full name');
validate_max_length($errors, 'fullName', $name, 100, 'Full name');
validate_required($errors, 'registerEmail', $email, 'Email');
validate_email($errors, 'registerEmail', $email);
validate_max_length($errors, 'registerEmail', $email, 150, 'Email');
validate_required($errors, 'studentId', $studentId, 'Student ID');
validate_student_id($errors, 'studentId', $studentId);
validate_required($errors, 'phone', $phone, 'Phone number');
validate_phone($errors, 'phone', $phone);
validate_required($errors, 'password', $password, 'Password');
validate_min_length($errors, 'password', $password, 6, 'Password');
validate_max_length($errors, 'password', $password, 72, 'Password');

if ($password !== $confirm) {
    $errors['confirmPassword'] = 'Passwords do not match.';
}

stop_if_errors($errors);

$pdo = db();

$check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE LOWER(Email) = ?');
$check->execute([$email]);

if ((int) $check->fetchColumn() > 0) {
    json_error('This email is already registered.', 409, ['registerEmail' => 'This email is already registered.']);
}

try {
    $stmt = $pdo->prepare(
        "INSERT INTO users (Name, Email, PasswordHash, StudentID, Phone, Role, Status, CreatedAt)
         VALUES (?, ?, ?, ?, ?, 'student', 'active', ?)"
    );
    $stmt->execute([
        $name,
        $email,
        password_hash($password, PASSWORD_DEFAULT),
        $studentId,
        $phone,
        date('Y-m-d H:i:s'),
    ]);
} catch (PDOException $e) {
    if (is_duplicate_error($e)) {
        json_error('This email is already registered.', 409, ['registerEmail' => 'This email is already registered.']);
    }
    throw $e;
}

$userId = (int) $pdo->lastInsertId();

$stmt = $pdo->prepare('SELECT * FROM users WHERE UserID = ?');
$stmt->execute([$userId]);
$user = $stmt->fetch();

log_activity('New student account registered', $userId);
login_user($user, false);

json_success([
    'user'     => map_user($user),
    'redirect' => ROLE_HOME['student'],
], 'Account created successfully.');
