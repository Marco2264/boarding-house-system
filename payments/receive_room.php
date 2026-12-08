<?php
require_once __DIR__.'/../includes/app.php';
requireLogin();
requirePermission('collect_payments');
postGuard();
header('Content-Type: application/json; charset=utf-8');

try {
    $roomId = validId($_POST['room_id'] ?? null);
    $advanceStart = inputText('advance_start');
    $both = inputText('boarder_id') === 'both';
    $clientId = validId($_POST['boarder_id'] ?? null);
    $given = moneyCents(inputText('amount'));
    $expected = moneyCents(inputText('expected_balance'));
    if (!$roomId || (!$both && !$clientId) || $given <= 0 || $given > 9999999999 || !$expected) {
        throw new RuntimeException('Enter a valid payment amount.');
    }
    $activeClients = static fn (): array => array_map('intval', array_column(dbAll($pdo,
        "SELECT boarder_id FROM ".BILLING_ASSIGNMENTS_SQL." a WHERE billed_room_id=? AND status='active' ORDER BY boarder_id", [$roomId]), 'boarder_id'));
    $clientIds = $both ? $activeClients() : [$clientId];
    if ($both && count($clientIds) !== 2) throw new RuntimeException('Select an individual boarder.');
    foreach ($clientIds as $id) syncBoarderBilling($pdo, $id);
    $remaining = $change = 0;
    transaction($pdo, function () use ($pdo, $roomId, $clientIds, $both, $activeClients, $advanceStart, $given, $expected, &$remaining, &$change) {
        lockBoarders($pdo, $clientIds);
        lockRooms($pdo, [$roomId]);
        if ($both && $activeClients() !== $clientIds) throw new RuntimeException('The boarders in this room changed. Reopen Manage Payment.');
        $shared = roomCurrentBill($pdo, $roomId);
        $date = date('Y-m-d');
        if ($advanceStart !== '') {
            if (!$shared || !$shared['due'] || $shared['balance'] !== 0 || array_diff($clientIds, $activeClients())) {
                throw new RuntimeException('The room payment changed. Reopen Manage Payment.');
            }
            $target = sharedAdvanceTarget($pdo, $roomId, $shared);
            if ($advanceStart !== $target['start']) throw new RuntimeException('The advance period changed. Reopen Manage Payment.');
            $date = $target['start'];
            foreach ($clientIds as $id) {
                $assignment = dbOne($pdo,"SELECT * FROM room_assignments WHERE boarder_id=? AND status='active'",[$id]);
                if (!$assignment || (int)billingTermsAt($assignment,$date)['room_id'] !== $roomId) {
                    throw new RuntimeException('The next period belongs to a different room. Record its payment when that period opens.');
                }
                syncBoarderBilling($pdo,$id,$date);
            }
            $shared = roomCurrentBill($pdo, $roomId, $date);
        }
        if (!$shared || $shared['balance'] !== $expected) {
            throw new RuntimeException('The room balance changed. Reopen Manage Payment to review it.');
        }
        $today = date('Y-m-d');
        $applied = min($given, $shared['balance']);
        if ($both && $applied < 2) throw new RuntimeException('Enter at least ₱0.02 to record a payment from both boarders.');
        $remaining = $shared['balance'];
        $change = $given-$applied;
        foreach ($clientIds as $index => $clientId) {
            $bill = dbOne($pdo, "SELECT p.*, COALESCE((
                    SELECT SUM(t.amount-t.refunded_amount) FROM payment_transactions t
                    WHERE t.payment_id=p.id AND t.voided_at IS NULL
                ),0) AS paid FROM payments p
                JOIN boarders b ON b.id=p.boarder_id AND b.billing_stay=p.billing_stay
                JOIN ".BILLING_ASSIGNMENTS_SQL." a ON a.boarder_id=b.id AND a.billed_room_id=p.room_id AND a.status='active'
                WHERE p.room_id=? AND p.boarder_id=? AND p.settled_on IS NULL AND (
                    (p.billing_cycle_start <= ? AND DATE_ADD(p.billing_cycle_start, INTERVAL 29 DAY) >= ?)
                    OR (p.billing_cycle_start IS NULL AND DATE_FORMAT(p.payment_month,'%Y-%m')=DATE_FORMAT(?,'%Y-%m'))
                ) ORDER BY p.due_date,p.id LIMIT 1", [$roomId, $clientId, $date, $date, $date]);
            if (!$bill) throw new RuntimeException('The selected boarder has no current bill in this room.');
            $portion = $both ? intdiv($applied, 2) + ($index === 0 ? $applied % 2 : 0) : $applied;
            $receiptChange = $index === count($clientIds)-1 ? $change : 0;
            $remaining -= $portion;
            dbRun($pdo, 'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by,remarks) VALUES(?,?,?,?,?,?,?,?)',
                [$bill['id'], decimalMoney($portion), decimalMoney($portion+$receiptChange), decimalMoney($receiptChange), decimalMoney($remaining), $today, currentUser()['id'], $advanceStart !== '' ? 'Advance payment' : null]);
            $receipt = (int)$pdo->lastInsertId();
            dbRun($pdo, 'UPDATE payments SET status=?, payment_date=? WHERE id=?',
                [paymentStatus($bill, moneyCents((string)$bill['paid'])+$portion), $today, $bill['id']]);
            audit($pdo, 'payment', (int)$bill['id'], 'receipt_recorded',
                ['receipt_id'=>$receipt, 'room_id'=>$roomId, 'amount'=>decimalMoney($portion), 'balance'=>decimalMoney($remaining)]);
        }
    });
    echo json_encode(['success'=>true, 'message'=>'Room balance: '.peso(decimalMoney($remaining)).'.'
        .($change ? ' Change: '.peso(decimalMoney($change)).'.' : '')]);
} catch (Throwable $error) {
    http_response_code(422);
    echo json_encode(['success'=>false, 'error'=>friendlyError($error)]);
}
