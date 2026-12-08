<?php
if (!defined('APP_BASE')) exit;
require_once __DIR__.'/../includes/client_bills.php';
$room = dbOne($pdo, 'SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL', [$roomId]);
if (!$room) failPage('Room not found.');
$clients = dbAll($pdo, "SELECT b.id,b.full_name,actual.room_name AS actual_name,a.room_id,a.temporary_from_room_id FROM ".BILLING_ASSIGNMENTS_SQL." a JOIN rooms actual ON actual.id=a.room_id
    JOIN boarders b ON b.id=a.boarder_id
    WHERE a.billed_room_id=? AND a.status='active' AND b.deleted_at IS NULL ORDER BY b.full_name", [$roomId]);
$visitors = dbAll($pdo,"SELECT b.id,b.full_name,r.room_name AS billed_name FROM ".BILLING_ASSIGNMENTS_SQL." a
    JOIN boarders b ON b.id=a.boarder_id JOIN rooms r ON r.id=a.billed_room_id
    WHERE a.room_id=? AND a.billed_room_id<>a.room_id AND a.status='active' ORDER BY b.full_name",[$roomId]);
$paid = false;
if ($clients && $room['billing_type'] === 'per_room' && textValue($_GET, 'mode') !== 'history') {
        foreach ($clients as $client) syncBoarderBilling($pdo, (int)$client['id']);
        $bill = roomCurrentBill($pdo, $roomId);
    $paid = $bill && $bill['due'] && $bill['balance'] === 0;
}
?>
<div class="payment-checkout<?= textValue($_GET, 'mode') === 'history' ? ' payment-checkout-history' : '' ?>">
    <section class="payment-checkout-summary">
        <?php if ($paid): ?>
        <h3><?= e(implode(', ', array_column($clients, 'full_name'))) ?></h3>
        <div class="paid-room-subtitle"><small><?= e($room['room_name']) ?></small><strong>Paid</strong></div>
        <?php elseif ($clients && $room['billing_type'] === 'per_room' && textValue($_GET,'mode') !== 'history'): ?>
        <h3><?= e(implode(', ',array_column($clients,'full_name'))) ?></h3>
        <?php else: ?><h3><?= e($room['room_name']) ?></h3>
        <?php if (!$clients && !$visitors): ?><p>No boarders billed to this room.</p><?php endif; ?>
        <?php if (textValue($_GET, 'mode') !== 'history' && $clients): ?>
            <ul class="payment-room-occupants<?= $room['billing_type'] === 'per_occupant' ? ' tenant-payment-list' : '' ?>" role="list">
                <?php foreach ($clients as $client): ?>
                    <li>
                        <?php if ($room['billing_type'] === 'per_occupant'): ?>
                            <a href="<?= APP_BASE ?>/payments/index.php?boarder_id=<?= (int)$client['id'] ?>"><span><?= e($client['full_name']) ?></span><span class="tenant-payment-action">Manage payment <span aria-hidden="true">›</span></span></a>
                            <?php
                            syncBoarderBilling($pdo, (int)$client['id']);
                            $current = roomTransferCurrentBill($pdo, (int)$client['id'], (int)$roomId, date('Y-m-d'));
                            if ($current) {
                                $current['room_name'] = $room['room_name'];
                                $current['balance_cents'] = max(0, moneyCents((string)$current['amount']) - moneyCents((string)$current['transfer_paid']));
                                renderClientBillList([$current], (int)$roomId, false);
                            }
                            ?>
                        <?php else: ?><?= e($client['full_name']) ?><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php endif; ?>
        <?php foreach ($clients as $client): if ((int)$client['room_id'] === $roomId) continue; ?>
        <p><?= e($client['full_name']) ?> · Billed room: <?= e($room['room_name']) ?> · <?= $client['temporary_from_room_id'] ? 'Temporarily staying in' : 'Current room' ?>: <?= e($client['actual_name']) ?></p>
        <?php endforeach; ?>
        <?php foreach ($visitors as $visitor): ?>
        <p><a href="<?= APP_BASE ?>/payments/index.php?boarder_id=<?= (int)$visitor['id'] ?>"><?= e($visitor['full_name']) ?> · Manage payment</a>
        · Billed room: <?= e($visitor['billed_name']) ?> · Current room: <?= e($room['room_name']) ?></p>
        <?php endforeach; ?>
    </section>
    <?php if (textValue($_GET, 'mode') === 'history'): ?>
        <?php $id = $roomId; require __DIR__.'/../rooms/history.php'; ?>
    <?php elseif ($room['billing_type'] === 'per_room' && $clients): ?>
        <?php
        $upcoming = null;
        if ($bill && $bill['due'] && $bill['balance'] > 0) {
            $lead = dbOne($pdo, "SELECT b.*, a.billed_room_id AS room_id, a.billed_rent AS monthly_rent FROM ".BILLING_ASSIGNMENTS_SQL." a
                JOIN boarders b ON b.id=a.boarder_id WHERE a.billed_room_id=? AND a.status='active' AND b.deleted_at IS NULL
                ORDER BY a.assigned_at,a.id LIMIT 1", [$roomId]);
            if ($lead) {
                $lead['room_name'] = $room['room_name'];
                foreach (clientBillHistory($pdo, $lead, $lead, $bill) as $line) {
                    if (!empty($line['preview'])) { $upcoming = $line; break; }
                }
            }
        }
        ?>
        <?php if ($bill && $bill['due']): ?>
            <?php if (!$paid) renderSharedPaymentCard($room, $bill);
            if ($upcoming): ?><h4>Upcoming bill</h4><?php renderClientBillList([$upcoming], (int)$roomId, false); endif; ?>
            <?php $advance = $bill['balance'] === 0;
            if ($advance):
                $target = sharedAdvanceTarget($pdo, $roomId, $bill);
                $bill = $target['bill']; ?>
                
<label class="advance-room-toggle">Pay in advance <input type="checkbox" data-advance-toggle></label>
            <?php endif; ?>
                <form <?= $advance ? 'hidden' : '' ?> method="post" action="<?= APP_BASE ?>/payments/receive_room.php" data-payment-form data-payment-advance="<?= $advance ? 1 : 0 ?>" data-payment-month="<?= $advance ? e(date('F Y', strtotime($target['start'].' +30 days'))) : '' ?>" data-payment-balance="<?= $bill['balance'] ?>">
                    <?php csrfField(); ?>
                    <?php if ($advance): ?><input type="hidden" name="advance_start" value="<?= e($target['start']) ?>"><?php renderSharedPaymentCard($room, $bill, $target['start']); endif; ?>
                    <input type="hidden" name="room_id" value="<?= $roomId ?>">
                    <input type="hidden" name="expected_balance" value="<?= e(decimalMoney($bill['balance'])) ?>">
                    <label>Paid by<select name="boarder_id" required>
                        <?php if (count($clients) === 2): ?>
                            <option value="both">Both boarders</option>
                        <?php endif; ?>
                        <?php foreach ($clients as $client): ?>
                            <option value="<?= (int)$client['id'] ?>"><?= e($client['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label class="payment-amount-label">Payment amount (₱)<input type="text" pattern="(?:[1-9][0-9]{0,7}(?:\.[0-9]{1,2})?|0\.(?:[1-9][0-9]?|0[1-9]))" title="Enter a positive amount with up to two decimal places." name="amount" required inputmode="decimal" data-payment-amount></label>
                    <dl class="payment-entry-calculation">
                        <div><dt>Change</dt><dd data-payment-change>₱0.00</dd></div>
                        <div><dt>Balance after payment</dt><dd data-payment-remaining><?= peso(decimalMoney($bill['balance'])) ?></dd></div>
                    </dl>
                    <footer class="payment-entry-actions"><button type="submit" class="btn">Pay ₱0.00</button></footer>
                </form>
        <?php else: ?><p class="payment-modal-empty">No bill is due.</p><?php endif; ?>
    <?php endif; ?>
</div>
