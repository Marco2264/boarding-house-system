<?php
require_once __DIR__.'/../includes/login_security.php';
sendLoginSecurityHeaders();
require_once __DIR__.'/../includes/app.php';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET','POST'], true)) {
    header('Allow: GET, POST');
    failPage('Method not allowed.', 405);
}
if (isLoggedIn() && refreshAuthenticatedUser()) redirect('../dashboard.php');
if (session_status() === PHP_SESSION_NONE) {
    session_id('');
    startSecureSession();
}
$error = '';

if ($method === 'POST') {
    postGuard();
    $username = inputText('username');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    try {
        $result = authenticateLogin($pdo, $username, $password);
        if ($result['user']) {
            $user = $result['user'];
            if (!session_regenerate_id(true)) throw new RuntimeException('Session rotation failed.');
            $_SESSION = [
                'user'=>array_intersect_key($user, array_flip(['id','name','username','role'])),
                'authenticated_at'=>time(),
                'last_activity'=>time(),
            ];
            securityEvent('login_success', ['user_id'=>(int)$user['id']]);
            try {
                log_activity($pdo, (int)$user['id'], 'login', 'Signed in');
            } catch (PDOException $exception) {
                securityEvent('activity_log_error', ['code'=>(string)$exception->getCode()]);
            }
            redirect('../dashboard.php');
        }
        if ($result['retry'] > 0) {
            http_response_code(429);
            header('Retry-After: '.$result['retry']);
            $minutes = (int)ceil($result['retry'] / 60);
            $error = 'Too many attempts. Try again in '.$minutes.($minutes === 1 ? ' minute.' : ' minutes.');
        } else {
            $error = 'Invalid username or password.';
        }
        $error .= ' Attempts '.$result['attempts'].'/5.';
    } catch (Throwable $exception) {
        securityEvent('login_error', ['code'=>(string)$exception->getCode(), 'type'=>get_class($exception)]);
        http_response_code(503);
        $error = 'Log in is temporarily unavailable. Try again later.';
    }
}
$name = systemName();
$logo = systemImageUrl('logo');
pageStart('Log in', true, false);
?>
<div class="login-shell">
<section class="login-banner" aria-labelledby="login-welcome">
    <a href="<?= APP_BASE ?>/landing.php" class="login-brand">
        <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" width="36" height="36"><?php else: ?><span class="login-brand-mark" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 10 9-7 9 7v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 21v-7h6v7"/></svg></span><?php endif; ?>
        <span><?= e($name) ?></span>
    </a>
    <div class="login-banner-copy"><h2 id="login-welcome">Welcome Back!</h2><p>Log in to continue to <?= e($name) ?>.</p></div>
</section>
<section class="login-form-panel" aria-labelledby="login-title">
<div class="login-card">
    <header class="login-heading"><h1 id="login-title">Log In</h1></header>
    <?php if($error): ?><div class="login-error" id="login-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="login-form">
        <?php csrfField(); ?>
        <label for="username">Username</label>
        <div class="login-field">
            <svg class="login-field-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <input id="username" name="username" maxlength="50" autocomplete="username" required value="<?= e(inputText('username')) ?>" autocapitalize="none" spellcheck="false" <?= $error ? 'aria-describedby="login-error"' : '' ?>>
        </div>
        <label for="password">Password</label>
        <div class="login-field login-password-field">
            <svg class="login-field-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <input id="password" name="password" type="password" maxlength="72" autocomplete="current-password" required <?= $error ? 'aria-describedby="login-error"' : '' ?>>
            <button type="button" class="login-password-toggle" aria-controls="password" aria-label="Show password" aria-pressed="false" title="Show password"><svg class="password-eye" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg><svg class="password-eye-off" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="m3 3 18 18M10.6 5.1 12 5c6.5 0 10 7 10 7a18 18 0 0 1-3 3.9M6.2 6.2A22 22 0 0 0 2 12s3.5 7 10 7a11 11 0 0 0 5.8-1.8M10 10a3 3 0 0 0 4 4"/></svg></button>
        </div>
        <button type="submit" class="login-submit">LOG IN</button>
    </form>
    <footer class="login-footer"><a href="<?= APP_BASE ?>/landing.php"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5m7-7-7 7 7 7"/></svg>Back to website</a></footer>
</div>
</section>
</div>
<script src="<?= APP_BASE ?>/assets/js/login.js?v=<?= filemtime(__DIR__.'/../assets/js/login.js') ?>" defer></script>
<?php pageEnd(); ?>
