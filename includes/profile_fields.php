<?php // Shared boarder and reservation fields. $v, $original and $contactRequired are supplied by the page. ?>
<fieldset class="profile-section">
    <legend><span class="profile-step">1</span> Personal Information</legend>
    <?php if (empty($reservationAddress)): ?><p class="muted">Enter your name as it appears on your records.</p><?php endif; ?>
    <?php if (($original && empty($original['first_name'])) || (!$original && textValue($_GET, 'name') !== '')): ?>
        <p class="alert info">Original name: <?= e($original['full_name'] ?? textValue($_GET, 'name')) ?>. Please enter its first and last names below.</p>
    <?php endif; ?>
    <div class="boarder-field-grid profile-name-grid">
        <?php foreach (['first_name'=>'First name', 'middle_initial'=>'Middle initial (optional)', 'last_name'=>!empty($reservationAddress) ? 'Surname' : 'Last Name'] as $field=>$label): ?>
        <div class="form-group">
            <label for="<?= $field ?>"><?= $label ?></label>
            <input id="<?= $field ?>" name="<?= $field ?>" maxlength="<?= $field === 'middle_initial' ? 2 : 70 ?>" <?= $field !== 'middle_initial' ? 'required' : '' ?> value="<?= e($v[$field] ?? '') ?>" autocomplete="<?= $field === 'first_name' ? 'given-name' : ($field === 'last_name' ? 'family-name' : 'additional-name') ?>">
        </div>
        <?php endforeach; ?>
        <div class="form-group profile-birthday">
            <label for="birthday">Birthday<?= ($birthdayRequired ?? true) ? '' : ' (optional)' ?></label>
            <input id="birthday" name="birthday" type="date" <?= ($birthdayRequired ?? true) ? 'required' : '' ?> max="<?= date('Y-m-d') ?>" autocomplete="bday" value="<?= e($v['birthday'] ?? '') ?>">
        </div>
    </div>
</fieldset>
<fieldset class="profile-section">
    <legend><span class="profile-step">2</span> Contact Information</legend>
    <div class="boarder-field-grid">
        <div class="form-group">
            <label for="contact_number">Contact Number<?= $contactRequired ? '' : ' (Optional)' ?></label>
            <input id="contact_number" name="contact_number" type="tel" maxlength="<?= $contactMaxLength ?? 30 ?>" pattern="(?:0[ \-]*9(?:[ \-]*[0-9]){9}|\+6[ \-]*3[ \-]*9(?:[ \-]*[0-9]){9})" title="Enter a Philippine mobile number: 09123456789 or +639123456789. Spaces and hyphens are allowed." <?= $contactRequired ? 'required' : '' ?> autocomplete="tel" placeholder="e.g. +639123456789" value="<?= e($v['contact_number'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="email">Email Address<?= !empty($emailRequired) ? '' : ' (Optional)' ?></label>
            <input id="email" name="email" type="email" maxlength="150" autocomplete="email" <?= !empty($emailRequired) ? 'required' : '' ?> placeholder="e.g. juan@example.com" value="<?= e($v['email'] ?? '') ?>">
        </div>
    </div>
</fieldset>
<fieldset class="profile-section">
    <legend><span class="profile-step">3</span> Address</legend>
    <?php if ($original && empty($original['province_code'])): ?>
        <p class="alert info">Original address: <?= e($original['permanent_address'] ?? $original['address'] ?? '') ?>. Select its province, city and barangay below.</p>
    <?php endif; ?>
    <div class="boarder-field-grid profile-address-grid">
        <?php foreach (['province_code'=>'Province / Metro Manila', 'city_code'=>'City / Municipality', 'barangay_code'=>'Barangay'] as $field=>$label): ?>
        <div class="form-group">
            <label for="<?= $field ?>"><?= $label ?></label>
            <select id="<?= $field ?>" name="<?= $field ?>" required>
                <option value="">Choose <?= $label ?></option>
                <?php if (!empty($v[$field])): ?>
                <option value="<?= e($v[$field]) ?>" selected><?= e($original[str_replace('_code', '_name', $field)] ?? $v[$field]) ?></option>
                <?php endif; ?>
            </select>
        </div>
        <?php endforeach; ?>
    </div>
    <p id="address-status" class="muted" role="status"></p>
    <button type="button" id="retry-address" class="text-button" hidden>Retry address lists</button>
    <?php if (empty($reservationAddress)): ?>
    <div class="form-group">
        <label for="address_line">House Number / Street (Optional)</label>
        <input id="address_line" name="address_line" maxlength="100" autocomplete="address-line1" value="<?= e($v['address_line'] ?? '') ?>">
    </div>
    <?php endif; ?>
</fieldset>
<fieldset class="profile-section">
    <legend><span class="profile-step">4</span> Classification &amp; Occupation</legend>
    <div class="form-group">
        <label for="boarder_type">Classification</label>
        <select id="boarder_type" name="boarder_type">
            <option value="student" <?= ($v['boarder_type'] ?? 'student') === 'student' ? 'selected' : '' ?>>Student</option>
            <option value="working" <?= ($v['boarder_type'] ?? '') === 'working' ? 'selected' : '' ?>>Working Professional</option>
        </select>
    </div>
    <div id="occupation-fields" <?= ($v['boarder_type'] ?? 'student') === 'student' ? 'hidden' : '' ?>>
        <div class="boarder-field-grid">
            <div class="form-group">
                <label for="occupation-search">Occupation</label>
                <input id="occupation-search" name="occupation" maxlength="200" placeholder="Enter your occupation" autocomplete="off" value="<?= e($v['occupation'] ?? '') ?>" <?= ($v['boarder_type'] ?? 'student') === 'working' ? 'required' : 'disabled' ?>>
            </div>
        </div>
        
    </div>
</fieldset>
<fieldset class="profile-section">
    <legend><span class="profile-step">5</span> Parent Information</legend>
    <?php if (!empty($original['parents_name']) && empty($original['father_first_name']) && empty($original['mother_first_name'])): ?>
    <p class="muted">Previously recorded: <?= e($original['parents_name']) ?></p>
    <?php endif; ?>
    <div class="parent-block"><h3>Father (Optional)</h3><div class="boarder-field-grid">
    <?php foreach (['first_name'=>'First Name','middle_initial'=>'Middle Initial','last_name'=>'Last Name'] as $part=>$label): $field='father_'.$part; ?>
        <div class="form-group"><label for="<?= $field ?>"><?= $label ?></label><input id="<?= $field ?>" name="<?= $field ?>" maxlength="<?= $part==='middle_initial' ? 2 : 70 ?>" value="<?= e($v[$field] ?? '') ?>"></div>
    <?php endforeach; ?>
        <div class="form-group"><label for="father_contact_number">Contact Number (Optional)</label><input id="father_contact_number" name="father_contact_number" type="tel" maxlength="<?= $contactMaxLength ?? 30 ?>" pattern="(?:0[ \-]*9(?:[ \-]*[0-9]){9}|\+6[ \-]*3[ \-]*9(?:[ \-]*[0-9]){9})" title="Enter a Philippine mobile number: 09123456789 or +639123456789. Spaces and hyphens are allowed." placeholder="e.g. +639123456789" value="<?= e($v['father_contact_number'] ?? '') ?>"></div>
    </div></div>
    <div class="parent-block"><h3>Mother (Optional)</h3><div class="boarder-field-grid">
    <?php foreach (['first_name'=>'First Name','middle_initial'=>'Middle Initial','last_name'=>'Last Name'] as $part=>$label): $field='mother_'.$part; ?>
        <div class="form-group"><label for="<?= $field ?>"><?= $label ?></label><input id="<?= $field ?>" name="<?= $field ?>" maxlength="<?= $part==='middle_initial' ? 2 : 70 ?>" value="<?= e($v[$field] ?? '') ?>"></div>
    <?php endforeach; ?>
        <div class="form-group"><label for="mother_contact_number">Contact Number (Optional)</label><input id="mother_contact_number" name="mother_contact_number" type="tel" maxlength="<?= $contactMaxLength ?? 30 ?>" pattern="(?:0[ \-]*9(?:[ \-]*[0-9]){9}|\+6[ \-]*3[ \-]*9(?:[ \-]*[0-9]){9})" title="Enter a Philippine mobile number: 09123456789 or +639123456789. Spaces and hyphens are allowed." placeholder="e.g. +639123456789" value="<?= e($v['mother_contact_number'] ?? '') ?>"></div>
    </div>
    </div>
</fieldset>
