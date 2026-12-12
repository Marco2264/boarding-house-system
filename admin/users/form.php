<?php
require_once __DIR__.'/../../includes/app.php';
requireRole('admin');

$id = isset($_GET['id']) ? validId($_GET['id']) : 0;
if (isset($_GET['id']) && !$id) failPage('Invalid user ID.', 400);

$allPerms = array_keys(availableStaffPermissions());
$v = ['name' => '', 'username' => '', 'email' => '', 'role' => 'staff', 'permissions' => $allPerms];
if ($id) {
    $row = dbOne($pdo, "SELECT name, username, email, role, permissions, status FROM users WHERE id=? AND username NOT LIKE 'deleted:%'", [$id]);
    if (!$row) failPage('User not found.');
    $decoded = is_string($row['permissions'] ?? null) && $row['permissions'] !== '' ? json_decode($row['permissions'], true) : null;
    $row['permissions'] = is_array($decoded) ? array_values(array_intersect($allPerms, $decoded)) : $allPerms;
    $v = $row;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    postGuard();
    foreach (['name', 'username', 'email', 'role'] as $key) $v[$key] = inputText($key);
    $v['status'] = $id && isset($_POST['status']) ? inputText('status') : ($v['status'] ?? 'active');
    $rawPerms = $_POST['permissions'] ?? [];
    $v['permissions'] = is_array($rawPerms) ? array_values(array_intersect($allPerms, array_filter($rawPerms, 'is_string'))) : [];
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    
    try {
        checkedText($v['name'], 100, 'Name');
        checkedText($v['email'], 150, 'Email', false);
        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/D', $v['username'])) {
            throw new RuntimeException('Username must be 3–50 letters, numbers, dots, underscores or hyphens.');
        }
        if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }
        if (!in_array($v['status'], ['active','inactive'], true)) throw new RuntimeException('Invalid account status.');
        if (!in_array($v['role'], ['admin', 'staff'], true)) {
            throw new RuntimeException('Invalid role.');
        }
        if (!$id || $password !== '' || $confirm !== '') {
            if (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
                throw new RuntimeException('Password must contain 8–72 characters.');
            }
            if ($password !== $confirm) {
                throw new RuntimeException('Passwords do not match.');
            }
        }
        
        transaction($pdo, function() use ($pdo, $id, $v, $password) {
            $users = dbAll($pdo, "SELECT id, role, status FROM users WHERE username NOT LIKE 'deleted:%' ORDER BY id FOR UPDATE");
            $before = null;
            $admins = 0;
            foreach ($users as $u) {
                if ((int)$u['id'] === $id) $before = $u;
                if ($u['role'] === 'admin' && $u['status'] === 'active') $admins++;
            }
            if ($id && !$before) throw new RuntimeException('User no longer exists.');
            $disableAdmin = $v['role'] !== 'admin' || $v['status'] !== 'active';
            if ($id === (int)currentUser()['id'] && $disableAdmin) {
                throw new RuntimeException('You cannot remove your own Admin access.');
            }
            if ($before && $before['role'] === 'admin' && $before['status'] === 'active' && $disableAdmin && $admins <= 1) {
                throw new RuntimeException('The last active Admin must be retained.');
            }
            $duplicate = dbOne($pdo, 'SELECT id FROM users WHERE id<>? AND (username=? OR email=?)', [$id, $v['username'], $v['email'] ?: null]);
            if ($duplicate) throw new RuntimeException('Username or email is already in use.');
            
            $permsJson = $v['role'] === 'admin' ? null : json_encode($v['permissions'], JSON_UNESCAPED_UNICODE);
            $args = [$v['name'], $v['username'], $v['email'] ?: null, $v['role'], $permsJson];
            if ($id) {
                $sql = 'UPDATE users SET name=?, username=?, email=?, role=?, permissions=?, status=?';
                $args[] = $v['status'];
                if ($password !== '') {
                    $sql .= ', password=?';
                    $args[] = appPasswordHash($password);
                }
                $args[] = $id;
                dbRun($pdo, $sql . ' WHERE id=?', $args);
                audit($pdo, 'user', $id, 'updated', ['status'=>$v['status'], 'role' => $v['role'], 'permissions' => $v['role'] === 'admin' ? 'all' : $v['permissions'], 'password_reset' => $password !== '']);
            } else {
                $args[] = 'active';
                $args[] = appPasswordHash($password);
                dbRun($pdo, 'INSERT INTO users (name, username, email, role, permissions, status, password) VALUES (?,?,?,?,?,?,?)', $args);
                audit($pdo, 'user', (int)$pdo->lastInsertId(), 'created', ['role' => $v['role'], 'permissions' => $v['role'] === 'admin' ? 'all' : $v['permissions']]);
            }
        });
        
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success'=>true,'message'=>$id ? 'User account updated successfully.' : 'User account created successfully.']);
            exit;
        }
        setFlash('success', 'User account saved successfully.',true);
        redirect('index.php');
    } catch (Throwable $error) {
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            http_response_code(422); header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success'=>false,'error'=>friendlyError($error)]);
            exit;
        }
        $errors[] = friendlyError($error);
    }
}

$title=$id ? 'Edit User' : 'Create User';
pageStart($title,false,false);
?>
<section class="user-account-card">
    <header class="user-account-heading"><h1><?= $title ?></h1><p><?= $id ? e($v['name']) : 'Create an account for your team.' ?></p></header>
    <?php showErrors($errors); ?>
    <form method="post" class="user-account-form">
        <?php csrfField(); ?>
        <?php require __DIR__.'/form_fields.php'; ?>
        <footer class="user-account-actions"><a href="index.php" class="btn btn-secondary">Cancel</a><button type="submit"><?= $id ? 'Change' : 'Create User' ?></button></footer>
    </form>
</section>
<script src="<?= APP_BASE ?>/assets/js/users.js?v=<?= filemtime(__DIR__.'/../../assets/js/users.js') ?>" defer></script>
<?php pageEnd(); ?>
