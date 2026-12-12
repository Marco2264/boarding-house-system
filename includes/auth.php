<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/../config/database.php';

startSecureSession();

function isLoggedIn(): bool
{
    if (!isset($_SESSION['user'])) return false;
    $now = time();
    $signedIn = $_SESSION['authenticated_at'] ?? $now;
    $lastActivity = $_SESSION['last_activity'] ?? $now;
    if ($now - $signedIn >= 28800 || $now - $lastActivity >= 1800) {
        logoutSession('session_expired');
        return false;
    }
    $_SESSION['authenticated_at'] = $signedIn;
    // Background notification polling does not count as user activity.
    $polling = ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
        && str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', '/notifications/index.php');
    $_SESSION['last_activity'] = $polling ? $lastActivity : $now;
    return true;
}

function currentUser(): ?array
{
    return isLoggedIn() ? $_SESSION['user'] : null;
}

function logoutSession(string $event='logout'): void
{
    if (isset($_SESSION['user']['id'])) securityEvent($event, ['user_id'=>(int)$_SESSION['user']['id']]);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        unset($params['lifetime']);
        $params['expires'] = time() - 42000;
        setcookie(session_name(), '', $params);
    }
    session_destroy();
}

function refreshAuthenticatedUser(): bool
{
    global $pdo;

    if (!isLoggedIn()) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT id, name, username, role, status, permissions FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user']['id']]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'active') {
        logoutSession();
        return false;
    }

    $decodedPermissions = null;
    if (is_string($user['permissions'] ?? null) && $user['permissions'] !== '') {
        $parsed = json_decode($user['permissions'], true);
        if (is_array($parsed)) {
            $decodedPermissions = array_values(array_filter($parsed, 'is_string'));
        }
    }

    $_SESSION['user'] = [
        'id' => $user['id'],
        'name' => $user['name'],
        'username' => $user['username'],
        'role' => $user['role'],
        'permissions' => $decodedPermissions,
    ];

    return true;
}

function requireLogin(): void
{
    if (!refreshAuthenticatedUser()) {
        header('Location: ' . APP_BASE . '/auth/login.php');
        exit;
    }
}

function requireRole(string $role): void
{
    requireLogin();

    if (($_SESSION['user']['role'] ?? null) !== $role) {
        http_response_code(403);
        exit('403 Forbidden: You do not have permission to access this page.');
    }
}

function availableStaffPermissions(): array
{
    return [
        'view_dashboard' => 'View dashboard & revenue',
        'collect_payments' => 'Record & manage payments',
        'manage_clients' => 'Manage boarders & room assignments',
        'manage_rooms' => 'View & manage rooms',
        'manage_bookings' => 'Review & process bookings',
    ];
}

function userCan(string $permission): bool
{
    $user = currentUser();
    if (!$user) {
        return false;
    }
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }
    $perms = $user['permissions'] ?? null;
    if ($perms === null) {
        return true;
    }
    return in_array($permission, $perms, true);
}

function requireBoarderAccess(): void
{
    requireLogin();
    if (!userCan('manage_clients') && !userCan('collect_payments')) {
        failPage('You do not have permission to access boarders.', 403);
    }
}

function requirePermission(string $permission): void
{
    requireLogin();
    if (!userCan($permission)) {
        http_response_code(403);
        exit('403 Forbidden: You do not have permission to access this section.');
    }
}

function verifyCurrentPassword(PDO $pdo, string $password): void
{
    $user = currentUser();
    if (!$user || $password === '') {
        throw new RuntimeException('Enter your password to confirm this action.');
    }
    $row = dbOne($pdo, "SELECT password FROM users WHERE id = ? AND status = 'active' LIMIT 1", [(int)$user['id']]);
    if (!$row || !password_verify($password, (string)$row['password'])) {
        throw new RuntimeException('Incorrect password. Action cancelled.');
    }
}
