<?php if(!defined('APP_BASE')) exit; ?>
<dialog id="create-user-dialog" aria-labelledby="create-user-title">
    <header class="user-create-heading"><h2 id="create-user-title">Create User</h2><button type="button" class="user-create-close" data-close-create-user aria-label="Close Create User"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg></button></header>
    <form method="post" action="<?= APP_BASE ?>/admin/users/create.php" class="user-account-form" data-create-user-form>
        <?php csrfField(); ?>
        <div class="user-create-body"><?php require __DIR__.'/form_fields.php'; ?></div>
        <footer class="user-account-actions"><button type="button" class="btn btn-secondary" data-close-create-user>Cancel</button><button type="submit" data-create-user-save>Create User</button></footer>
    </form>
</dialog>
