<?php
require_once __DIR__ . '/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: ' . app_url('login.php'));
        exit;
    }
}

function require_admin(): void
{
    require_login();
    if ((current_user()['role'] ?? '') !== 'admin') {
        http_response_code(403);
        echo 'Access denied. Administrator account is required.';
        exit;
    }
}

function find_user_by_username(string $username): ?array
{
    $stmt = db()->prepare("SELECT admin_id AS id, full_name, username, password_hash, email, department, role, is_active, 'AdminDepartment' AS source_table FROM AdminDepartment WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $admin = $stmt->fetch();
    if ($admin) return $admin;

    $stmt = db()->prepare("SELECT personnel_id AS id, full_name, username, password_hash, email, department, role, is_active, 'MonitoringPersonnel_Department' AS source_table FROM MonitoringPersonnel_Department WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $personnel = $stmt->fetch();
    return $personnel ?: null;
}

function attempt_login(string $username, string $password): bool
{
    $user = find_user_by_username($username);
    if (!$user || (int) $user['is_active'] !== 1) {
        return false;
    }

    if (!password_verify($password, $user['password_hash'])) {
        return false;
    }

    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'full_name' => $user['full_name'],
        'username' => $user['username'],
        'email' => $user['email'],
        'department' => $user['department'],
        'role' => $user['role'],
        'source_table' => $user['source_table'],
    ];

    $table = $user['source_table'];
    $idColumn = $table === 'AdminDepartment' ? 'admin_id' : 'personnel_id';
    $stmt = db()->prepare("UPDATE {$table} SET last_login = NOW() WHERE {$idColumn} = ?");
    $stmt->execute([$user['id']]);

    return true;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
