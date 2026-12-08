<?php
require_once __DIR__.'/app.php';
require_once __DIR__.'/payment_collection.php';
function boarderDepartureSummary(PDO $pdo,int $id,string $date,bool $requirePaid=true): array {
    if(!validDate($date) || $date>date('Y-m-d')) throw new RuntimeException('Choose a departure date no later than today.');
    $boarder=dbOne($pdo,'SELECT * FROM boarders WHERE id=? AND deleted_at IS NULL',[$id]);
    if(!$boarder) throw new RuntimeException('Boarder not found or already deleted.');
    $last=dbOne($pdo,'SELECT * FROM room_assignments WHERE boarder_id=? ORDER BY id DESC LIMIT 1',[$id]);
    if($last && $date<$last['assigned_at']) throw new RuntimeException('Departure cannot be before the room assignment date.');
    if($last && $last['status']==='ended' && $last['move_out_date']) $date=min($date,$last['move_out_date']);
    $bills=dbAll($pdo,'SELECT p.*, r.billing_type AS room_billing_type, COALESCE(t.paid,0) AS paid,
        '.sharedPeerCreditSql('COALESCE(p.settled_on,assessment.day)').' AS other_paid FROM payments p CROSS JOIN (SELECT CAST(? AS DATE) AS day) assessment
        LEFT JOIN rooms r ON r.id=p.room_id
        LEFT JOIN (SELECT payment_id,SUM(amount-refunded_amount) AS paid FROM payment_transactions WHERE voided_at IS NULL GROUP BY payment_id) t ON t.payment_id=p.id
        WHERE p.boarder_id=? ORDER BY p.id',[$date,$id]);
    $ended = ($last['status'] ?? '') === 'ended';
    $finalBalances = $ended ? array_column(departedTenantBills($pdo,$id),'balance_cents','id') : [];
    $balance=0; $lines=[];
    foreach($bills as $bill) {
        $amount=moneyCents((string)$bill['amount']); $paid=moneyCents((string)$bill['paid']); $earned=$amount; $unused=0;
        if(!$bill['settled_on'] && $bill['billing_cycle_start']) {
            $start=new DateTimeImmutable($bill['billing_cycle_start']);
            $used=max(0,min(30,(int)$start->diff(new DateTimeImmutable($date))->format('%r%a')));
            $earned=intdiv($amount*$used+15,30); $unused=30-$used;
        }
        $due = max(0,$earned-$paid);
        if ($bill['room_billing_type'] === 'per_room') {
            $peerPaid = moneyCents((string)($bill['other_paid'] ?? '0'));
            $due = min($due,max(0,$amount-$paid-$peerPaid));
        }
        $balance += $ended && $bill['settled_on'] ? ($finalBalances[$bill['id']] ?? 0) : $due;
        $lines[]=['id'=>(int)$bill['id'],'original'=>$bill,'charge_cents'=>$earned,'unused_days'=>$unused];
    }
    if($requirePaid && $balance>0) throw new RuntimeException('Settle the remaining balance of '.peso(decimalMoney($balance)).' before deleting this boarder.');
    return ['boarder'=>$boarder,'date'=>$date,'balance_cents'=>$balance,'lines'=>$lines];
}
function departureBillIsCurrent(array $bill, DateTimeImmutable $today): bool {
    $start = $bill['billing_cycle_start']
        ? new DateTimeImmutable($bill['billing_cycle_start'])
        : (new DateTimeImmutable($bill['payment_month']))->modify('first day of this month');
    $end = $start->modify($bill['billing_cycle_start'] ? '+30 days' : 'first day of next month');
    return $start <= $today && $today < $end;
}
function departureRefundCents(array $line): int {
    $bill = $line['original'];
    if ($bill['settled_on']) return 0;
    $paid = moneyCents((string)$bill['paid']);
    if (($bill['room_billing_type'] ?? '') === 'per_room' && departureBillIsCurrent($bill, new DateTimeImmutable('today'))) {
        return $paid;
    }
    return max(0, $paid - $line['charge_cents']);
}
function departureHasCurrentPayment(array $summary): bool {
    $today = new DateTimeImmutable('today');
    foreach ($summary['lines'] as $line) {
        $bill = $line['original'];
        if ($bill['settled_on'] || moneyCents((string)$bill['paid']) <= 0) continue;
        if (departureBillIsCurrent($bill, $today)) return true;
    }
    return false;
}
function settleBoarderDeparture(PDO $pdo, array $summary, string $action, bool $refund=false): void {
    foreach ($summary['lines'] as $line) {
        if ($line['original']['settled_on']) continue;
        $paid = moneyCents((string)$line['original']['paid']);
        $refunded = $refund ? departureRefundCents($line) : 0;
        if ($refunded > 0) {
            $remaining = $refunded;
            $receipts = dbAll($pdo, 'SELECT id, amount, refunded_amount FROM payment_transactions
                WHERE payment_id=? AND voided_at IS NULL ORDER BY id DESC FOR UPDATE', [$line['id']]);
            foreach ($receipts as $receipt) {
                $part = min($remaining, moneyCents((string)$receipt['amount']) - moneyCents((string)$receipt['refunded_amount']));
                if ($part <= 0) continue;
                dbRun($pdo, 'UPDATE payment_transactions SET refunded_amount=refunded_amount+? WHERE id=?',
                    [decimalMoney($part), $receipt['id']]);
                $remaining -= $part;
                if ($remaining === 0) break;
            }
            if ($remaining > 0) throw new RuntimeException('The payment records changed. Review the refund again.');
            $paid -= $refunded;
        }
        $sharedCurrentRefund = $refunded > 0 && ($line['original']['room_billing_type'] ?? '') === 'per_room'
            && departureBillIsCurrent($line['original'], new DateTimeImmutable('today'));
        $charge = $sharedCurrentRefund ? $paid : max($line['charge_cents'], $paid);
        dbRun($pdo, 'UPDATE payments SET amount=?,settled_on=?,status=? WHERE id=?', [
            decimalMoney($charge), $summary['date'], $paid >= $charge ? 'paid' : 'unpaid', $line['id']
        ]);
        audit($pdo, 'payment', $line['id'], 'departure_settled', [
            'before'=>$line['original'], 'departure_date'=>$summary['date'],
            'unused_days'=>$line['unused_days'], 'charge_after'=>decimalMoney($charge), 'reason'=>$action,
            'refund_amount'=>decimalMoney($refunded), 'refund_return_confirmed'=>$refunded > 0
        ]);
    }
}
function boarderDeletionSummary(PDO $pdo,int $id): array {
    if (dbOne($pdo, "SELECT id FROM room_assignments WHERE boarder_id=? AND status='active' LIMIT 1", [$id])) {
        throw new RuntimeException('Move out this boarder from their current room before deleting their profile.');
    }
    return boarderDepartureSummary($pdo,$id,date('Y-m-d'));
}
function deleteSettledBoarder(PDO $pdo,int $id): void {

    transaction($pdo,function() use($pdo,$id) {
        lockBoarders($pdo,[$id]);
        $summary=boarderDeletionSummary($pdo,$id);
        $active=dbOne($pdo,"SELECT * FROM room_assignments WHERE boarder_id=? AND status='active'",[$id]);
        if($active) lockRooms($pdo,[(int)$active['room_id']]);
        settleBoarderDeparture($pdo,$summary,'delete');
        if ($active) {
            dbRun($pdo,"UPDATE room_assignments SET status='ended',move_out_date=?,move_out_reason='Boarder deleted' WHERE id=?",[$summary['date'],$active['id']]);
            audit($pdo, 'assignment', (int)$active['id'], 'ended', ['boarder_id'=>$id, 'move_out_date'=>$summary['date']]);
        }
        dbRun($pdo,'UPDATE boarders SET deleted_at=NOW() WHERE id=?',[$id]);
        audit($pdo,'boarder',$id,'deleted',['name'=>$summary['boarder']['full_name'],'financial_history_retained'=>true]);
    });

}
