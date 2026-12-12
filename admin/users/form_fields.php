<?php if (!defined('APP_BASE')) exit; ?>
        <div class="user-form-grid">
            <label class="user-field-wide" for="name">Full name<input id="name" name="name" maxlength="100" value="<?= e($v['name']) ?>" autocomplete="name" required></label>
            <label for="username">Username<input id="username" name="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9_.\-]{3,50}" value="<?= e($v['username']) ?>" autocomplete="username" required></label>
            <label for="email">Email <span class="muted">(optional)</span><input id="email" type="email" name="email" maxlength="150" value="<?= e($v['email']) ?>" autocomplete="email"></label>
            <?php if(empty($selfProfile)): ?>
            <label class="user-field-wide" for="role">Role<select id="role" name="role" data-user-role><?php foreach(['staff'=>'Staff','admin'=>'Administrator'] as $key=>$label): ?><option value="<?= $key ?>" <?= $v['role']===$key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
            <label class="user-field-wide" data-account-status <?= empty($id) ? 'hidden' : '' ?>>Account status
                <select name="status" <?= empty($id) ? 'disabled' : '' ?>>
                    <option value="active">Active</option>
                    <option value="inactive" <?= ($v['status'] ?? '')==='inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </label>
            <?php endif; ?>
        </div>
        <?php if(empty($selfProfile)): $selectedPerms = is_array($v['permissions'] ?? null) ? $v['permissions'] : array_keys(availableStaffPermissions()); ?>
        <section class="user-permissions-section" data-user-permissions <?= ($v['role'] ?? 'staff') === 'admin' ? 'hidden' : '' ?>>
            <h2>Permissions</h2>
            <p class="muted">Choose what this staff account is allowed to access.</p>
            <div class="user-permissions-list">
                <?php foreach (availableStaffPermissions() as $permKey => $permLabel): ?>
                <label class="permission-switch">
                    <span class="permission-switch-label"><?= e($permLabel) ?></span>
                    <input type="checkbox" name="permissions[]" value="<?= e($permKey) ?>" <?= in_array($permKey, $selectedPerms, true) ? 'checked' : '' ?>>
                    <span class="permission-switch-track" aria-hidden="true"></span>
                </label>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
        <section class="user-password-section"><h2>Password</h2><p><?= $id ? 'Leave both fields blank to keep the current password.' : 'Use at least 8 characters.' ?></p>
            <div class="user-form-grid">
            <?php if(!empty($selfProfile)): ?><label class="user-field-wide" for="current_password">Current password <span class="muted">(to change password)</span><input id="current_password" name="current_password" type="password" autocomplete="current-password" maxlength="72"></label><?php endif; ?>
            <?php foreach(['password'=>$id ? 'New password' : 'Password','confirm_password'=>'Confirm password'] as $field=>$label): ?>
                <label for="<?= $field ?>"><?= $label ?><span class="user-password-field"><input id="<?= $field ?>" name="<?= $field ?>" type="password" minlength="8" maxlength="72" autocomplete="new-password" <?= !$id ? 'required' : '' ?>><button type="button" data-user-password="<?= $field ?>" aria-label="Show <?= strtolower($label) ?>" aria-pressed="false"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path data-eye-slash d="m3 3 18 18" hidden/></svg></button></span></label>
            <?php endforeach; ?>
            </div>
        </section>
