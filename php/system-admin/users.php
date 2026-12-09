<?php
/**
 * php/system-admin/users.php
 * GET  action=list    → all users
 * POST action=save    → create (no id) or update (id) a user, role and status
 * POST action=toggle  → activate / deactivate a user (id)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

require_method('GET', 'POST');

$admin   = require_role('system_admin');
$adminId = (int) $admin['UserID'];
$pdo     = db();
$action  = request_action();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query('SELECT * FROM users ORDER BY CreatedAt DESC, UserID DESC')->fetchAll();
    json_success(['users' => array_map('map_user', $rows), 'meId' => $adminId]);
}

if ($action === 'save') {
    $id        = input_int('id');
    $name      = input_str('name');
    $email     = mb_strtolower(input_str('email'));
    $studentId = input_str('studentId');
    $phone     = input_str('phone');
    $role      = input_str('role');
    $status    = input_str('status');
    $password  = (string) ($_POST['password'] ?? '');

    $errors = [];
    validate_required($errors, 'userName', $name, 'Name');
    validate_max_length($errors, 'userName', $name, 100, 'Name');
    validate_required($errors, 'userEmail', $email, 'Email');
    validate_email($errors, 'userEmail', $email);
    validate_max_length($errors, 'userEmail', $email, 150, 'Email');
    validate_student_id($errors, 'userStudentId', $studentId);
    validate_phone($errors, 'userPhone', $phone);

    // The administrator cannot change their own role or status.
    $isSelf = $id === $adminId;
    if (!$isSelf) {
        validate_in($errors, 'userRole', $role, ROLES, 'Role');
        validate_in($errors, 'userStatus', $status, ['active', 'inactive'], 'Status');
    }

    if (!$id && $password === '') {
        $errors['userPassword'] = 'Password is required for a new user.';
    }
    if ($password !== '') {
        validate_min_length($errors, 'userPassword', $password, 6, 'Password');
        validate_max_length($errors, 'userPassword', $password, 72, 'Password');
    }

    stop_if_errors($errors);

    $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE LOWER(Email) = ? AND UserID <> ?');
    $check->execute([$email, $id ?? 0]);

    if ((int) $check->fetchColumn() > 0) {
        json_error('This email is already used.', 409, ['userEmail' => 'This email is already used.']);
    }

    if ($id) {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE UserID = ?');
        $stmt->execute([$id]);
        $user = $stmt->fetch();

        if (!$user) {
            json_error('User not found.', 404);
        }

        if ($isSelf) {
            $role   = $user['Role'];
            $status = $user['Status'];
        }

        $pdo->beginTransaction();

        $pdo->prepare(
            'UPDATE users SET Name = ?, Email = ?, StudentID = ?, Phone = ?, Role = ?, Status = ? WHERE UserID = ?'
        )->execute([$name, $email, $studentId ?: null, $phone ?: null, $role, $status, $id]);

        if ($password !== '') {
            $pdo->prepare('UPDATE users SET PasswordHash = ? WHERE UserID = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
        }

        // A user who is no longer a club administrator cannot keep managing clubs.
        if ($user['Role'] === 'club_admin' && $role !== 'club_admin') {
            $pdo->prepare('UPDATE clubs SET ManagerID = NULL WHERE ManagerID = ?')->execute([$id]);
        }

        $pdo->commit();

        log_activity("User \"$name\" updated", $adminId);
        json_success([], 'User updated.');
    }

    $pdo->prepare(
        'INSERT INTO users (Name, Email, PasswordHash, StudentID, Phone, Role, Status, CreatedAt)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $name,
        $email,
        password_hash($password, PASSWORD_DEFAULT),
        $studentId ?: null,
        $phone ?: null,
        $role,
        $status,
        date('Y-m-d H:i:s'),
    ]);

    $newId = (int) $pdo->lastInsertId();

    log_activity("New user \"$name\" added", $adminId);
    json_success(['id' => $newId], 'User added.');
}

if ($action === 'toggle') {
    $id = required_id();

    if ($id === $adminId) {
        json_error('You cannot deactivate your own account.', 403);
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE UserID = ?');
    $stmt->execute([$id]);
    $user = $stmt->fetch();

    if (!$user) {
        json_error('User not found.', 404);
    }

    $status = $user['Status'] === 'active' ? 'inactive' : 'active';

    $pdo->prepare('UPDATE users SET Status = ? WHERE UserID = ?')->execute([$status, $id]);
    log_activity("User {$user['Name']} $status", $adminId);

    json_success(['status' => $status], "User $status.");
}

json_error('Unknown action.', 400);
