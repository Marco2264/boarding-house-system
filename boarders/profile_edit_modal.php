<?php if (!isset($b,$id)) exit; $creating=$creating ?? false; ?>
<dialog id="boarder-edit-dialog" <?= $creating ? 'data-mode="create"' : '' ?> aria-labelledby="boarder-edit-title">
    <header class="boarder-edit-header"><h2 id="boarder-edit-title"><?= $creating ? 'Create Boarder' : 'Edit profile' ?></h2><button type="button" class="boarder-edit-close" data-close-boarder-edit aria-label="Close profile editor"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button></header>
    <form id="boarder-edit-form" method="post" action="<?= APP_BASE ?>/boarders/<?= $creating ? 'form.php' : 'edit_profile.php' ?>" data-mode="<?= $creating ? 'create' : 'edit' ?>" data-catalog-url="<?= APP_BASE ?>/boarders/catalog.php">
        <?php csrfField(); ?><input type="hidden" name="boarder_id" value="<?= $id ?>">
        <div class="boarder-edit-body">
            <div class="alert error" data-boarder-edit-error role="alert" hidden></div>
            <?php if ($creating): ?><section class="boarder-create-section" aria-labelledby="renter-personal-title">
                <h3 id="renter-personal-title">Personal information</h3>
            <?php endif; ?>
            <div class="boarder-edit-name">
                <?php foreach(['first_name'=>'First name','middle_initial'=>'Middle initial','last_name'=>'Last name'] as $key=>$label): ?>
                <label><?= $label ?><input name="<?= $key ?>" maxlength="<?= $key==='middle_initial' ? 2 : 70 ?>" <?= $creating && $key!=='middle_initial' ? 'required' : '' ?> value="<?= e($b[$key] ?? '') ?>" autocomplete="<?= $key==='first_name' ? 'given-name' : ($key==='last_name' ? 'family-name' : 'additional-name') ?>"></label>
                <?php endforeach; ?>
            </div>
            <?php if (!$creating): ?><dl class="boarder-profile-summary">
                <div><dt>Room</dt><dd><?= $active ? e($active['room_name']) : 'Not assigned' ?></dd></div>
                <div><dt>Monthly rent</dt><dd><?= $active ? peso($active['monthly_rent']) : '—' ?></dd></div>
                <div><dt>Bill due date</dt><dd><?= $dueDate ? e(date('M j, Y',strtotime($dueDate))) : '—' ?></dd></div>
            </dl><?php endif; ?>
            <div class="boarder-edit-details">
                <label>Date of birth<input type="date" name="birthday" <?= $creating ? 'required' : '' ?> max="<?= date('Y-m-d') ?>" value="<?= e($b['birthday'] ?? '') ?>"></label>
                <label>Age<input data-boarder-edit-age readonly value="<?= e((string)($b['birthday'] ? boarderAge($b['birthday']) : ($b['age'] ?? ''))) ?>"></label>
                <?php if ($creating): ?></div></section><section class="boarder-create-section" aria-labelledby="renter-classification-title">
                    <h3 id="renter-classification-title">Classification</h3><div class="boarder-edit-details">
                <?php endif; ?>
                <label>Classification<select name="boarder_type"><option value="student" <?= $b['boarder_type']==='student' ? 'selected' : '' ?>>Student</option><option value="working" <?= $b['boarder_type']==='working' ? 'selected' : '' ?>>Working</option></select></label>
                <label>Occupation<input name="occupation" maxlength="200" value="<?= e($b['occupation'] ?? '') ?>"></label>
                <?php if ($creating): ?></div></section><section class="boarder-create-section" aria-labelledby="renter-contact-title">
                    <h3 id="renter-contact-title">Contact details</h3><div class="boarder-edit-details">
                <?php endif; ?>
                <label>Phone<input type="tel" name="contact_number" maxlength="30" pattern="(?:0[ \-]*9(?:[ \-]*[0-9]){9}|\+6[ \-]*3[ \-]*9(?:[ \-]*[0-9]){9})" title="Use 09123456789 or +639123456789" value="<?= e($b['contact_number'] ?? '') ?>" autocomplete="tel"></label>
                <label>Email<input type="email" name="email" maxlength="150" value="<?= e($b['email'] ?? '') ?>" autocomplete="email"></label>
                <?php if ($creating): ?></div></section><section class="boarder-create-section" aria-labelledby="renter-address-title">
                    <h3 id="renter-address-title">Address</h3><div class="boarder-edit-details">
                <?php endif; ?>
                <div class="boarder-edit-address">
                    <div class="boarder-edit-address-grid">
                        <?php foreach(['province_code'=>'Province / Metro Manila','city_code'=>'City / Municipality','barangay_code'=>'Barangay'] as $key=>$label): ?>
                        <div class="boarder-address-field">
                            <label for="renter-<?= $key ?>"><?= $label ?></label>
                            <select id="renter-<?= $key ?>" name="<?= $key ?>"><option value="">Choose <?= $label ?></option><?php if (!empty($b[$key])): ?><option value="<?= e($b[$key]) ?>" selected><?= e($b[str_replace('_code','_name',$key)] ?? $b[$key]) ?></option><?php endif; ?></select>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <label>House number / Street<input name="address_line" maxlength="100" value="<?= e($b['address_line'] ?? '') ?>" autocomplete="address-line1"></label>
                    <?php if (!$creating && empty($b['province_code'])): ?><p class="muted">Current address: <?= e($b['permanent_address']) ?></p><?php endif; ?>
                    <p data-edit-address-status class="muted" role="status"></p>
                    <button type="button" class="text-button" data-edit-address-retry hidden>Retry address lists</button>
                </div>
            </div>
            <?php if ($creating): ?></section><?php endif; ?>
            <?php if ($creating): ?>
            <details class="boarder-create-parents"><summary>Parent information (Optional)</summary>
                <?php foreach(['father'=>'Father','mother'=>'Mother'] as $parent=>$label): ?>
                    <h3><?= $label ?></h3><div class="boarder-edit-name">
                    <?php foreach(['first_name'=>'First name','middle_initial'=>'Middle initial','last_name'=>'Last name'] as $key=>$fieldLabel): ?>
                        <label><?= $fieldLabel ?><input name="<?= $parent.'_'.$key ?>" maxlength="<?= $key==='middle_initial' ? 2 : 70 ?>"></label>
                    <?php endforeach; ?></div>
                    <label>Phone<input type="tel" name="<?= $parent ?>_contact_number" maxlength="30" pattern="(?:0[ \-]*9(?:[ \-]*[0-9]){9}|\+6[ \-]*3[ \-]*9(?:[ \-]*[0-9]){9})" title="Use 09123456789 or +639123456789"></label>
                <?php endforeach; ?>
            </details>
            <?php endif; ?>
        </div>
        <footer class="boarder-edit-footer"><button type="button" class="btn btn-secondary" data-close-boarder-edit>Cancel</button><button type="submit" data-boarder-edit-save><?= $creating ? 'Create Boarder' : 'Change' ?></button></footer>
    </form>
</dialog>
