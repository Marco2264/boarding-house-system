<?php
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/boarder_catalogs.php';
require_once __DIR__.'/../includes/client_bills.php';
requireBoarderAccess();
if (!recordViewPane()) redirect('index.php');

$id = validId($_GET['id'] ?? null);
$b = dbOne($pdo, 'SELECT * FROM boarders WHERE id=? AND deleted_at IS NULL', [$id]);
if (!$b) failPage('Boarder not found.');
syncBoarderBilling($pdo,$id);
$directRoomManagement = textValue($_GET, 'manage_room') === '1';
if ($directRoomManagement) {
    pageStart('Manage Room', false, false);
    echo '<div class="direct-room-management">';
    require __DIR__.'/room_controls.php';
    echo '</div>';
    pageEnd();
    return;
}
$selectedInvoice = validId($_GET['invoice_id'] ?? null);
if (isset($_GET['invoice_id']) && (!$selectedInvoice || !dbOne($pdo, 'SELECT id FROM payments WHERE id=? AND boarder_id=?', [$selectedInvoice, $id]))) failPage('Charge not found.', 404);

$active = dbOne($pdo, "SELECT a.*,r.room_name, billed.room_name AS billed_name FROM ".BILLING_ASSIGNMENTS_SQL." a JOIN rooms billed ON billed.id=a.billed_room_id JOIN rooms r ON r.id=a.room_id WHERE a.boarder_id=? AND a.status='active' ORDER BY a.id DESC LIMIT 1", [$id]);
$billingDates = boarderBillingDates($pdo,$id);
$sharedBill = $active ? roomCurrentBill($pdo, (int)$active['billed_room_id']) : null;
$bills = clientBillHistory($pdo, $b, $active ? array_replace($active,['room_id'=>$active['billed_room_id'],'room_name'=>$active['billed_name'],'monthly_rent'=>$active['billed_rent']]) : null, $sharedBill);
$openBills = array_filter($bills, static fn($bill) => $bill['included'] && $bill['balance_cents'] > 0);
$remainingCents = array_sum(array_column($openBills, 'balance_cents'));
$stay = dbOne($pdo, 'SELECT MIN(assigned_at) AS first_move_in, MAX(move_out_date) AS last_move_out FROM room_assignments WHERE boarder_id=?', [$id]);
$duration = boardingDuration($stay['first_move_in'], $active ? null : $stay['last_move_out']);
$dueDate = $billingDates['bill_due_date'] ?? ($active ? boarderNextDueDate(array_merge($b,$billingDates)) : null);
$display = static fn($value): string => e($value !== null && $value !== '' ? (string)$value : 'Not provided');
$hasProfilePhoto = is_file(__DIR__.'/../uploads/client-photos/'.(int)$id.'.img');
pageStart($b['full_name'], false, false);
?>
<article class="boarder-profile-card">
    <header class="boarder-profile-heading">
        <div class="client-profile-identity">
            <?php if ($hasProfilePhoto): ?>
                <img class="client-profile-avatar" src="photo.php?id=<?= (int)$id ?>" alt="Profile photo of <?= e($b['full_name']) ?>" width="64" height="64">
            <?php else: ?>
                <span class="client-profile-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($b['full_name'], 0, 1))) ?></span>
            <?php endif; ?>
            <h1><?= e($b['full_name']) ?></h1>
        </div>
        <button type="button" class="room-table-more" popovertarget="boarder-profile-menu" aria-label="Boarder actions"><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg></button>
        <div id="boarder-profile-menu" class="room-table-menu" popover>
            <a href="#room-management" data-manage-boarder-room><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m3 10 9-7 9 7v11H3zM9 21v-8h6v8"/></svg>Manage Room</a>
            <a href="form.php?id=<?= $id ?>" data-edit-boarder-profile><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m16 3 5 5L8 21H3v-5L16 3zM14 5l5 5"/></svg>Edit</a>
                            <?php if ((currentUser()['role'] ?? '') === 'admin'): ?>
                            <form class="boarder-moveout-action">
                                <button type="button" class="room-menu-delete" data-boarder-moveout="<?= $id ?>" data-boarder-name="<?= e($b['full_name']) ?>" data-assigned-date="<?= e(($active['assigned_at'] ?? '') ?? '') ?>" <?= $active ? '' : 'disabled' ?>><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5H4v14h5M14 8l4 4-4 4M8 12h12"/></svg>Move Out</button>
                            </form>
                            <form method="post" action="delete.php" data-delete-boarder="<?= e($b['full_name']) ?>">
                                <?php csrfField(); ?><input type="hidden" name="boarder_id" value="<?= $id ?>">
                                <button type="submit" class="room-menu-delete"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>Delete</button>
                            </form>
                            <?php endif; ?>
        </div>
    </header>
    <?php if (userCan('manage_clients')): ?>
        <details class="client-profile-photo-editor">
            <summary><?= $hasProfilePhoto ? 'Change profile photo' : 'Add profile photo' ?></summary>
            <form method="post" action="photo.php" enctype="multipart/form-data">
                <?php csrfField(); ?>
                <input type="hidden" name="boarder_id" value="<?= (int)$id ?>">
                <label for="client-profile-photo">JPG, PNG, or WebP · Up to 5 MB</label>
                <input type="file" id="client-profile-photo" name="photo" accept="image/jpeg,image/png,image/webp" required>
                <button type="submit" class="btn">Save photo</button>
            </form>
        </details>
    <?php endif; ?>
    <dl class="boarder-profile-summary">
        <div><dt>Room</dt><dd><?= $active ? e($active['room_name']) : 'Not assigned' ?></dd></div>
        <div><dt>Monthly rent</dt><dd><?= $active ? peso($active['monthly_rent']) : '—' ?></dd></div>
        <div><dt>Bill due date</dt><dd><?= $dueDate ? e(date('M j, Y',strtotime($dueDate))) : '—' ?></dd></div>
        <div><dt>Total balance</dt><dd><?= peso(decimalMoney($remainingCents)) ?></dd></div>
    </dl>
    <section class="client-bills" aria-labelledby="client-bills-title">
        <h2 id="client-bills-title">Bills</h2>
        <?php if ($duration): ?><p><strong><?= e($duration['label']) ?></strong> <span class="muted"><?= e($duration['since']) ?><?= $duration['ended'] ? ' · Moved out' : '' ?></span></p><?php endif; ?>
        <?php if ($openBills): ?>
            <h3>Balance breakdown</h3>
            <ul class="client-bill-list">
                <?php foreach ($openBills as $bill): [$start, $end] = billPeriod($bill); ?>
                    <li class="client-bill-line"><div><strong><?= e($bill['room_name'] ?: 'Room #'.(int)$bill['room_id']) ?></strong><small><?= e($start->format('M j, Y').' to '.$end->format('M j, Y')) ?></small></div><strong><?= peso(decimalMoney($bill['balance_cents'])) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php renderClientBillList($bills, $active ? (int)$active['room_id'] : null); ?>
    </section>
    <dl class="boarder-profile-details">
        <div><dt>Date of birth</dt><dd><?= $b['birthday'] ? e(date('F j, Y',strtotime($b['birthday']))) : 'Not provided' ?></dd></div>
        <div><dt>Age</dt><dd><?= $display($b['birthday'] ? boarderAge($b['birthday']) : $b['age']) ?></dd></div>
        <div><dt>Classification</dt><dd><?= $display(ucfirst($b['boarder_type'])) ?></dd></div>
        <div><dt>Occupation</dt><dd><?= $display($b['occupation'] ?: ($b['boarder_type']==='student' ? 'Student' : null)) ?></dd></div>
        <div><dt>Phone</dt><dd><?= $display($b['contact_number']) ?></dd></div>
        <div><dt>Email</dt><dd><?= $display($b['email']) ?></dd></div>
        <div class="boarder-address"><dt>Address</dt><dd><?= $display($b['permanent_address']) ?></dd></div>
    </dl>
</article>
<?php require __DIR__.'/profile_edit_modal.php'; ?>
<dialog id="boarder-room-dialog" aria-labelledby="boarder-room-title">
    <header class="boarder-room-dialog-header"><h2 id="boarder-room-title">Manage Room</h2><button type="button" class="boarder-dialog-close" data-close-boarder-room aria-label="Close room management"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button></header>
    <?php require __DIR__.'/room_controls.php'; ?>
</dialog>
<script src="<?= APP_BASE ?>/assets/js/boarder-profile.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-profile.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/boarder-profile-edit.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-profile-edit.js') ?>" defer></script>
<?php require __DIR__.'/move_out_modal.php'; ?>
<script src="<?= APP_BASE ?>/assets/js/boarder-moveout.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-moveout.js') ?>" defer></script>

<script src="<?= APP_BASE ?>/assets/js/boarder-delete.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-delete.js') ?>" defer></script>
<?php pageEnd(); ?>
