<?php
require_once __DIR__.'/../includes/app.php';
requireLogin();
$settingsPane = ($_GET['settings'] ?? '') === '1';
$id=(int)currentUser()['id'];
$v=dbOne($pdo,'SELECT name,username,email FROM users WHERE id=?',[$id]);
$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST') {
    postGuard();
    foreach(array_keys($v) as $key)$v[$key]=inputText($key);
    // Passwords may contain leading/trailing spaces; never normalize them.
    $password=is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm=is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $current=is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
    try {
        checkedText($v['name'],100,'Full name');
        checkedText($v['email'],150,'Email',false);
        if(!preg_match('/^[A-Za-z0-9_.-]{3,50}$/D',$v['username']))throw new RuntimeException('Username must be 3–50 letters, numbers, dots, underscores or hyphens.');
        if($v['email']!=='' && !filter_var($v['email'],FILTER_VALIDATE_EMAIL))throw new RuntimeException('Enter a valid email address.');
        $changing=$password!=='' || $confirm!=='';
        if($changing && (strlen($password)<8 || strlen($password)>72 || str_contains($password,"\0")))throw new RuntimeException('Password must contain 8–72 characters.');
        if($changing && $password!==$confirm)throw new RuntimeException('Passwords do not match.');
        transaction($pdo,function()use($pdo,$id,$v,$password,$current,$changing){
            $before=dbOne($pdo,'SELECT * FROM users WHERE id=? FOR UPDATE',[$id]);
            if(!$before || $before['status']!=='active')throw new RuntimeException('Your account is no longer active.');
            if($changing && !password_verify($current,$before['password']))throw new RuntimeException('Current password is incorrect.');
            if(dbOne($pdo,'SELECT id FROM users WHERE id<>? AND (username=? OR email=?)',[$id,$v['username'],$v['email'] ?: null]))throw new RuntimeException('Username or email is already in use.');
            dbRun($pdo,'UPDATE users SET name=?,username=?,email=? WHERE id=?',[$v['name'],$v['username'],$v['email'] ?: null,$id]);
            if($changing)dbRun($pdo,'UPDATE users SET password=? WHERE id=?',[appPasswordHash($password),$id]);
            audit($pdo,'user',$id,'profile_updated',['name'=>$v['name'],'username'=>$v['username'],'email'=>$v['email'],'password_reset'=>$changing]);
        });
        refreshAuthenticatedUser();
        setFlash('success','Profile updated successfully.',true);
        redirect($settingsPane ? 'profile.php?settings=1' : 'profile.php');
    }catch(Throwable $error){$errors[]=friendlyError($error);}
}
$selfProfile=true;
pageStart('Edit Profile',false,false,$settingsPane);
?>
<?php if ($settingsPane): ?>
<div class="settings-sections">
<form method="post" data-settings-profile>
    <input type="hidden" name="edit_field" value="<?= e(inputText('edit_field') ?: 'name') ?>">
    <?php csrfField(); ?>
    <div data-settings-response><?php showErrors($errors); ?></div>
    <section class="settings-section" aria-labelledby="settings-account-title">
        <h2 id="settings-account-title">Account</h2>
        <?php foreach (['name'=>'Full name','username'=>'Username','email'=>'Email'] as $field=>$label): ?>
            <label for="<?= e($field) ?>"><?= e($label) ?></label>
            <input id="<?= e($field) ?>" name="<?= e($field) ?>" value="<?= e($v[$field] ?? '') ?>" autocomplete="<?= e($field) ?>"
                <?php if ($field === 'name'): ?>maxlength="100" required
                <?php elseif ($field === 'username'): ?>minlength="3" maxlength="50" pattern="[A-Za-z0-9_.\-]{3,50}" required
                <?php else: ?>type="email" maxlength="150"<?php endif; ?> aria-describedby="<?= e($field) ?>-error">
            <p class="settings-field-error" id="<?= e($field) ?>-error" aria-live="polite" hidden></p>
        <?php endforeach; ?>
        <div class="settings-section-actions"><button type="submit" data-save-account>Save changes</button></div>
    </section>
    <section class="settings-section" id="account-security" aria-labelledby="settings-password-title">
        <div class="settings-section-row">
            <h2 id="settings-password-title">Password</h2>
            <button type="button" class="btn btn-secondary" data-expand-password aria-expanded="false" aria-controls="settings-password-fields">Change password</button>
        </div>
        <div id="settings-password-fields" hidden>
            <?php foreach (['current_password'=>'Current password','password'=>'New password','confirm_password'=>'Confirm password'] as $field=>$label): ?>
                <label for="<?= e($field) ?>"><?= e($label) ?></label>
                <div class="user-password-field">
                    <input id="<?= e($field) ?>" name="<?= e($field) ?>" type="password" maxlength="72" <?= $field === 'current_password' ? '' : 'minlength="8"' ?> autocomplete="<?= $field === 'current_password' ? 'current-password' : 'new-password' ?>" aria-describedby="<?= e($field) ?>-error">
                    <button type="button" data-user-password="<?= e($field) ?>" aria-label="Show <?= e(strtolower($label)) ?>" aria-pressed="false"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path data-eye-slash d="m3 3 18 18" hidden/></svg></button>
                </div>
                <p class="settings-field-error" id="<?= e($field) ?>-error" aria-live="polite" hidden></p>
            <?php endforeach; ?>
            <div class="settings-section-actions">
                <button type="button" class="btn btn-secondary" data-cancel-password>Cancel</button>
                <button type="submit" data-save-password formnovalidate>Save</button>
            </div>
        </div>
    </section>
</form>
<?php if (currentUser()['role'] === 'admin'):
    $settings = systemSettings($pdo);
    $configurationErrors = [];
    require __DIR__.'/../includes/configuration_form.php';
endif; ?>
<p class="settings-toast" data-settings-toast role="status"></p>
</div>
<script src="<?= APP_BASE ?>/assets/js/settings-profile.js?v=<?= filemtime(__DIR__.'/../assets/js/settings-profile.js') ?>" defer></script>
<?php else: ?>
<section class="user-account-card">
    <header class="user-account-heading"><h1>Edit Profile</h1><p><?= e(currentUser()['name']) ?></p></header>
    <?php showErrors($errors); ?>
    <form method="post" class="user-account-form">
        <?php csrfField(); require __DIR__.'/../admin/users/form_fields.php'; ?>
        <footer class="user-account-actions"><a class="btn btn-secondary" href="<?= APP_BASE ?>/dashboard.php">Cancel</a><button type="submit">Change</button></footer>
    </form>
</section>
<?php endif; ?>
<script src="<?= APP_BASE ?>/assets/js/users.js?v=<?= filemtime(__DIR__.'/../assets/js/users.js') ?>" defer></script>
<?php pageEnd($settingsPane); ?>
