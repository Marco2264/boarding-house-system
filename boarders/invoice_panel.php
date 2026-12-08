<?php
if (!isset($pdo,$invoiceId,$boarderId)) { http_response_code(404); exit; }
$p = dbOne($pdo, 'SELECT p.*, b.full_name, r.room_name 
    FROM payments p 
    JOIN boarders b ON b.id=p.boarder_id 
    LEFT JOIN rooms r ON r.id=p.room_id 
    WHERE p.id=? AND p.boarder_id=?', [ $invoiceId, $boarderId ]);
if (!$p) failPage('Charge not found.');

$receipts = dbAll($pdo, 'SELECT t.*, u.name AS recorder, v.name AS voider 
    FROM payment_transactions t 
    JOIN users u ON u.id=t.recorded_by 
    LEFT JOIN users v ON v.id=t.voided_by 
    WHERE t.payment_id=? 
    ORDER BY t.id DESC', [$invoiceId]);

$paid = 0;
foreach ($receipts as $t) {
    if (!$t['voided_at']) $paid += moneyCents((string)$t['amount']);
}

$balance = moneyCents((string)$p['amount']) - $paid;
$status = paymentStatus($p, $paid);
?>
<div class="payment-workspace">
    <section class="payment-summary" aria-label="Bill summary">
        <div class="payment-summary-heading"><div><span class="payment-eyebrow">Room payment</span><h2><?= e($p['room_name'] ? $p['room_name'] : 'Rent bill') ?></h2></div><span class="badge <?= e($status) ?>"><?= $status==='paid' ? 'Paid' : ($status==='overdue' ? 'Overdue' : 'To pay') ?></span></div>
        <p class="payment-period"><?= e($p['billing_cycle_start'] ? date('M j, Y',strtotime($p['billing_cycle_start'])).' – '.date('M j, Y',strtotime($p['payment_month'])) : date('F Y',strtotime($p['payment_month']))) ?></p>
        <div class="payment-balance"><span>Remaining balance</span><strong><?= peso(decimalMoney($balance)) ?></strong></div>
        <dl class="payment-breakdown"><div><dt>Bill amount</dt><dd><?= peso($p['amount']) ?></dd></div><div><dt>Already paid</dt><dd><?= peso(decimalMoney($paid)) ?></dd></div><div><dt>Due date</dt><dd><?= date('M j, Y',strtotime($p['due_date'])) ?></dd></div></dl>
        <?php if ($p['extension_until'] && $p['extension_until']>$p['due_date']): ?><p class="payment-note">Payment allowed until <?= date('M j, Y',strtotime($p['extension_until'])) ?>.</p><?php endif; ?>
    </section>
    <section class="payment-entry" aria-label="Record payment">
        <h2>Record Payment</h2><p>Enter the amount the boarder gives for this bill.</p>
        <?php if ($balance > 0): ?>
        <form method="post" action="../boarders/billing_action.php?boarder_id=<?= (int)$boarderId ?>&amp;invoice_id=<?= (int)$invoiceId ?>">
            <?php csrfField(); ?><input type="hidden" name="action" value="receive">
            <div class="form-group"><label for="amount">Amount Given (₱)</label><input id="amount" type="text" pattern="(?:[1-9][0-9]{0,7}(?:\.[0-9]{1,2})?|0\.(?:[1-9][0-9]?|0[1-9]))" title="Enter a positive amount with up to two decimal places." inputmode="decimal" name="amount" required placeholder="0.00" aria-describedby="payment-amount-help"><small id="payment-amount-help">Balance: <?= peso(decimalMoney($balance)) ?>. Any extra amount is recorded as change.</small></div>
            <div class="form-group"><label for="paid_on">Payment date</label><input id="paid_on" type="date" name="paid_on" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
            <details class="payment-note-input"><summary>Add a note (optional)</summary><div class="form-group"><label for="remarks">Payment note</label><input id="remarks" name="remarks" maxlength="255" placeholder="Cash, GCash reference, etc."></div></details>
            <div class="payment-submit"><button type="submit">Save Payment</button></div>
        </form>
        <?php else: ?><div class="payment-settled"><strong>Fully paid</strong><p>No remaining balance for this bill.</p></div><?php endif; ?>
    </section>
</div>

