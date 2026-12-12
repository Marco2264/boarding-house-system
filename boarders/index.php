<?php
require_once __DIR__.'/../includes/app.php'; 
requireBoarderAccess();
syncAllBilling($pdo);

$filterLabel = 'Filter boarders by room assignment';
$filterOptions = [''=>'All boarders','assigned'=>'With a room','unassigned'=>'Without a room'];
$selection = textValue($_GET, 'filter');
if (!array_key_exists($selection, $filterOptions)) $selection = '';
$q = textValue($_GET, 'q');
require_once __DIR__.'/../includes/boarder_directory.php';
$longestFirst = textValue($_GET, 'sort') === 'months';
$rows=boarderDirectoryRows($pdo,$q,null,$longestFirst);

if ($selection !== '') {
    $rows = array_filter($rows, static fn($row) => (bool)$row['room_id'] === ($selection === 'assigned'));
}

pageStart('Boarders', false, false, topbarTitle: true);
?>

<div class="system-directory">
<div class="boarder-list-toolbar">
    <form method="get" class="sales-toolbar directory-toolbar" data-boarder-search-form role="search">
        <?php if ($longestFirst): ?><input type="hidden" name="sort" value="months"><?php endif; ?>
        <input type="search" name="q" value="<?= e($q) ?>" maxlength="150" placeholder="Search boarders by name" aria-label="Search boarders by name">
        <div class="sales-period-control">
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M3 4h18l-7 8v7l-4 2v-9z"/></svg>
            <select name="filter" class="directory-filter" aria-label="<?= e($filterLabel) ?>">
                <?php foreach ($filterOptions as $key=>$label): ?><option value="<?= e($key) ?>" <?= $selection === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
            </div>
        <button type="submit" class="btn">Apply</button>
    </form>
    <?php if ((currentUser()['role'] ?? '') === 'admin'): ?>
    <div class="header-actions">
        <a class="btn" href="form.php" data-add-boarder aria-haspopup="dialog" aria-controls="boarder-edit-dialog">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Create Boarder
        </a>
    </div>
    <?php endif; ?>
</div>

<div data-boarder-results>
<?php $mobileBoarderDirectory = true; require __DIR__.'/table.php'; ?>
</div>

</div>
<script src="<?= APP_BASE ?>/assets/js/boarder-rows.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-rows.js') ?>" defer></script>
<?php require __DIR__.'/move_out_modal.php'; ?>
<?php if ((currentUser()['role'] ?? '') === 'admin') (static function() {
    $creating=true; $id=0; $active=null; $dueDate=null;
    $b=['birthday'=>'','age'=>null,'boarder_type'=>'student'];
    require __DIR__.'/profile_edit_modal.php';
})(); ?>
<script src="<?= APP_BASE ?>/assets/js/address-picker.js?v=<?= filemtime(__DIR__.'/../assets/js/address-picker.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/boarder-profile-edit.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-profile-edit.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/boarder-moveout.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-moveout.js') ?>" defer></script>

<script src="<?= APP_BASE ?>/assets/js/boarder-delete.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-delete.js') ?>" defer></script>
<?php pageEnd(); ?>
