<?php
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/payment_collection.php';
require_once __DIR__.'/../includes/client_bills.php';
requireLogin();
requirePermission('collect_payments');
header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');
$roomId = validId($_GET['room_id'] ?? null);
if ($roomId) {
    require __DIR__.'/room_modal.php';
    exit;
}
$id=validId($_GET['boarder_id'] ?? null);
$b=dbOne($pdo,'SELECT * FROM boarders WHERE id=? AND deleted_at IS NULL',[$id]);
if(!$b)failPage('Boarder not found.',404);
if (textValue($_GET,'mode') === 'history') {
    echo '<div class="payment-modal-boarder"><h3>'.e($b['full_name']).'</h3></div>';
    require __DIR__.'/history_tab.php';
    exit;
}
syncBoarderBilling($pdo,$id);
$departure = textValue($_GET,'departure') === '1';
$bills=$departure ? departedTenantBills($pdo,$id) : boarderUnpaidBills($pdo,$id);$outstanding=0;
foreach($bills as $bill)$outstanding+=$bill['balance_cents'] ?? (moneyCents((string)$bill['amount'])-moneyCents((string)$bill['paid']));
$active=dbOne($pdo,"SELECT r.id, a.billed_room_id AS room_id, a.billed_rent AS monthly_rent, actual.room_name AS actual_name,a.temporary_from_room_id, r.room_name, r.billing_type, (SELECT id FROM room_images WHERE room_id=r.id ORDER BY id LIMIT 1) AS image_id FROM ".BILLING_ASSIGNMENTS_SQL." a JOIN rooms actual ON actual.id=a.room_id JOIN rooms r ON r.id=a.billed_room_id WHERE a.boarder_id=? AND a.status='active'",[$id]);
if (!$departure && ($active['billing_type'] ?? '') === 'per_room' && !$outstanding) {
    $roomId = (int)$active['id'];
    require __DIR__.'/room_modal.php';
    exit;
}
$cycle=!$departure && !$outstanding ? advanceBillingCycle($pdo,$id) : null;
$advance=$cycle!==null;
$total=$outstanding ?: ($cycle ? moneyCents((string)$cycle['rent']) : 0);
$future=!$departure && ($advance || ($bills && !array_filter($bills,fn($bill)=>!$bill['billing_cycle_start'] || $bill['billing_cycle_start']<=date('Y-m-d'))));
$due=$cycle['due'] ?? ($bills[0]['due_date'] ?? null);
$history = clientBillHistory($pdo, $b, $active, $active ? roomCurrentBill($pdo, (int)$active['room_id']) : null);
$payableIds = array_fill_keys(array_column($bills, 'id'), true);
$visible = array_filter($history, static fn($bill) => !empty($bill['preview']) || isset($payableIds[$bill['id']]));
if ($departure) {
    $visible = $bills;
    foreach ($visible as &$line) $line['amount'] = decimalMoney($line['balance_cents']);
    unset($line);
}
?>
<div class="payment-checkout">
<section class="payment-checkout-summary" aria-label="Bill summary">
    <h3><?= e($b['full_name']) ?></h3>
    <?php if ($departure): ?><p>Outstanding balance after move-out</p><?php endif; ?>
    <?php if ($active && ($active['temporary_from_room_id'] || $active['actual_name'] !== $active['room_name'])): ?>
    <p>Billed room: <?= e($active['room_name']) ?> · <?= $active['temporary_from_room_id'] ? 'Temporarily staying in' : 'Current room' ?>: <?= e($active['actual_name']) ?></p>
    <?php endif; ?>
</section>
<?php if ($total>0): ?>
<?php if ($future): ?><p class="payment-modal-empty"><strong>Paid</strong> for the current billing period.</p>
<label><input type="checkbox" data-advance-toggle> Pay in advance</label><?php endif; ?>
<form <?= $future ? 'hidden' : '' ?> method="post" action="<?= APP_BASE ?>/payments/<?= $advance ? 'advance.php' : 'receive.php' ?>" data-payment-form data-payment-balance="<?= $total ?>" data-payment-advance="<?= $future ? '1' : '0' ?>" data-payment-month="<?= e(date('F Y',strtotime($due))) ?>" data-payment-coverage="<?= $cycle ? e(date('M j, Y',strtotime($cycle['start'])).' – '.date('M j, Y',strtotime($cycle['start'].' +29 days'))) : '' ?>">
<?php if ($departure): ?><input type="hidden" name="departure" value="1"><?php endif; ?>
<?php if ($advance) {
    $nextRoom = dbOne($pdo,'SELECT room_name FROM rooms WHERE id=?',[$cycle['room_id']]);
    $visible = [['room_name'=>$nextRoom['room_name'], 'room_id'=>$cycle['room_id'], 'billing_cycle_start'=>$cycle['start'],
        'due_date'=>$cycle['due'], 'amount'=>$cycle['rent'], 'balance_cents'=>$total, 'settled_on'=>null]];
}
if ($visible) renderClientBillList($visible, $active ? (int)$active['room_id'] : null, false);
csrfField(); ?><input type="hidden" name="boarder_id" value="<?= $id ?>"><input type="hidden" name="expected_balance" value="<?= e(decimalMoney($outstanding)) ?>"><input type="hidden" name="paid_on" value="<?= date('Y-m-d') ?>">
<?php if($advance): ?><input type="hidden" name="cycle_start" value="<?= e($cycle['start']) ?>"><input type="hidden" name="next_due" value="1"><?php endif; ?>
<label class="payment-amount-label">Payment amount (₱)<input type="text" pattern="(?:[1-9][0-9]{0,7}(?:\.[0-9]{1,2})?|0\.(?:[1-9][0-9]?|0[1-9]))" title="Enter a positive amount with up to two decimal places." name="amount" required inputmode="decimal" placeholder="<?= e(decimalMoney($total)) ?>" data-payment-amount autocomplete="off"></label>
<dl class="payment-entry-calculation"><div><dt>Change</dt><dd data-payment-change>₱0.00</dd></div><div><dt>Remaining balance</dt><dd data-payment-remaining><?= peso(decimalMoney($total)) ?></dd></div></dl>
<footer class="payment-entry-actions"><button type="submit" class="btn">Pay ₱0.00</button></footer>
</form>
<?php else: ?><p class="payment-modal-empty">No bill is due.</p><?php endif; ?>
</div>
