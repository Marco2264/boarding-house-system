<?php
function boarderUnpaidBills(PDO $pdo,int $boarder): array {
    return dbAll($pdo,"SELECT p.*,r.room_name,COALESCE(t.paid,0) AS paid FROM payments p
        LEFT JOIN rooms r ON r.id=p.room_id
        LEFT JOIN(SELECT payment_id,SUM(amount-refunded_amount) AS paid FROM payment_transactions WHERE voided_at IS NULL GROUP BY payment_id)t ON t.payment_id=p.id
        WHERE p.boarder_id=? AND p.billing_stay=(SELECT billing_stay FROM boarders WHERE id=p.boarder_id) AND p.settled_on IS NULL AND p.amount>COALESCE(t.paid,0)
          AND NOT EXISTS (SELECT 1 FROM ".BILLING_ASSIGNMENTS_SQL." a JOIN rooms shared ON shared.id=a.billed_room_id AND shared.billing_type='per_room'
              WHERE a.boarder_id=p.boarder_id AND a.billed_room_id=p.room_id AND a.status='active')
          AND NOT EXISTS (SELECT 1 FROM room_assignments past JOIN rooms shared ON shared.id=p.room_id AND shared.billing_type='per_room'
              WHERE past.boarder_id=p.boarder_id AND past.prior_billing_room_id=p.room_id
              AND COALESCE(p.billing_cycle_start,p.payment_month)<past.billing_switch_on
              AND p.due_date>=past.assigned_at)
        ORDER BY p.due_date,p.id",[$boarder]);
}
// Count the roommate invoice covering the assessment day, bounded by this invoice period.
function sharedPeerCreditSql(string $asOf): string {
    $start = 'COALESCE(p.billing_cycle_start,p.payment_month)';
    $end = 'COALESCE(DATE_ADD(p.billing_cycle_start, INTERVAL 29 DAY),LAST_DAY(p.payment_month))';
    $day = "LEAST($asOf,$end)";
    return "(SELECT SUM(tx.amount-tx.refunded_amount) FROM payments peer
        JOIN payment_transactions tx ON tx.payment_id=peer.id AND tx.voided_at IS NULL
        WHERE peer.room_id=p.room_id AND peer.boarder_id<>p.boarder_id
        AND $day BETWEEN COALESCE(peer.billing_cycle_start,peer.payment_month)
            AND COALESCE(DATE_ADD(peer.billing_cycle_start,INTERVAL 29 DAY),LAST_DAY(peer.payment_month))
        AND EXISTS (SELECT 1 FROM room_assignments own JOIN room_assignments other
            ON other.boarder_id=peer.boarder_id
            WHERE own.boarder_id=p.boarder_id
            AND COALESCE(own.temporary_from_room_id,own.room_id)=p.room_id
            AND COALESCE(other.temporary_from_room_id,other.room_id)=p.room_id
            AND GREATEST(own.assigned_at,other.assigned_at,$start,COALESCE(peer.billing_cycle_start,peer.payment_month))
                <= LEAST(COALESCE(own.move_out_date,$day),COALESCE(other.move_out_date,$day),$day)))";
}
// Move-out freezes the final charges. Collect the unpaid portion on those original invoices.
function departedTenantBills(PDO $pdo, int|array $boarders): array {
    $ids = (array)$boarders;
    if (!$ids) return [];
    $bindings = implode(',', array_fill(0, count($ids), '?'));
    $rows = dbAll($pdo, "SELECT p.*, r.room_name, r.billing_type, COALESCE(t.paid,0) AS paid,
        (SELECT log.details FROM audit_logs log WHERE log.entity_type='payment' AND log.entity_id=p.id
            AND log.action='departure_settled' ORDER BY log.id DESC LIMIT 1) AS departure_snapshot,
        ".sharedPeerCreditSql('p.settled_on')." AS other_paid
        FROM payments p JOIN boarders b ON b.id=p.boarder_id AND b.deleted_at IS NULL
        LEFT JOIN rooms r ON r.id=p.room_id
        LEFT JOIN (SELECT payment_id,SUM(amount-refunded_amount) AS paid FROM payment_transactions
            WHERE voided_at IS NULL GROUP BY payment_id) t ON t.payment_id=p.id
        WHERE p.boarder_id IN ($bindings) AND p.settled_on IS NOT NULL AND p.amount>COALESCE(t.paid,0)
        AND EXISTS (SELECT 1 FROM room_assignments a WHERE a.boarder_id=b.id AND a.status='ended')
        AND NOT EXISTS (SELECT 1 FROM room_assignments a WHERE a.boarder_id=b.id AND a.status='active')
        ORDER BY p.due_date,p.id", $ids);
    $unpaid = [];
    foreach ($rows as $bill) {
        $personalPaid = moneyCents((string)$bill['paid']);
        $balance = moneyCents((string)$bill['amount']) - $personalPaid;
        $original = json_decode($bill['departure_snapshot'] ?? '', true)['before'] ?? [];
        if (($original['room_billing_type'] ?? $bill['billing_type']) === 'per_room') {
            // The tenant owes at most their frozen charge and the room's remaining bill.
            $roomCharge = moneyCents((string)($original['amount'] ?? $bill['amount']));
            $balance = min($balance, $roomCharge - $personalPaid - moneyCents((string)($bill['other_paid'] ?? '0')));
        }
        if ($balance > 0) {
            $bill['balance_cents'] = $balance;
            $unpaid[] = $bill;
        }
    }
    return $unpaid;
}
function collectBoarderPayment(PDO $pdo,int $boarder,int $given,int $expected,bool $departure=false): array {
    if($given<=0 || $given>9999999999)throw new RuntimeException('Enter a positive payment with up to two decimal places.');
    $result=[];
    transaction($pdo,function()use($pdo,$boarder,$given,$expected,$departure,&$result){
        lockBoarders($pdo,[$boarder]);
        $assignment = dbOne($pdo, "SELECT billed_room_id AS room_id FROM ".BILLING_ASSIGNMENTS_SQL." a WHERE boarder_id=? AND status='active'", [$boarder]);
        if ($assignment) lockRooms($pdo, [(int)$assignment['room_id']]);
        if ($departure) {
            // Serialize collections with payments from other tenants of the same room.
            dbAll($pdo,'SELECT r.id FROM rooms r WHERE r.id IN (SELECT p.room_id FROM payments p
                WHERE p.boarder_id=? AND p.settled_on IS NOT NULL) ORDER BY r.id FOR UPDATE',[$boarder]);
        }
        $bills=$departure ? departedTenantBills($pdo,$boarder) : boarderUnpaidBills($pdo,$boarder);
        $total=0;
        foreach($bills as $bill)$total+=$bill['balance_cents'] ?? (moneyCents((string)$bill['amount'])-moneyCents((string)$bill['paid']));
        if(!$total)throw new RuntimeException('These bills are already paid. Reopen Manage Payment to view the latest balance.');
        if($total!==$expected)throw new RuntimeException('The balance has changed. Close this payment and review the updated bills before paying.');
        $applied=min($given,$total);$left=$applied;$change=$given-$applied;
        foreach($bills as $bill) {
            if($left<=0)break;
            $balance=$bill['balance_cents'] ?? (moneyCents((string)$bill['amount'])-moneyCents((string)$bill['paid']));
            $portion=min($left,$balance);$left-=$portion;
            $receiptChange=$left===0 ? $change : 0;
            dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by) VALUES(?,?,?,?,?,?,?)',[(int)$bill['id'],decimalMoney($portion),decimalMoney($portion+$receiptChange),decimalMoney($receiptChange),decimalMoney($balance-$portion),date('Y-m-d'),currentUser()['id']]);
            $receipt=(int)$pdo->lastInsertId();
            dbRun($pdo,'UPDATE payments SET status=?,payment_date=? WHERE id=?',[paymentStatus($bill,moneyCents((string)$bill['paid'])+$portion),date('Y-m-d'),$bill['id']]);
            audit($pdo,'payment',(int)$bill['id'],'receipt_recorded',['receipt_id'=>$receipt,'amount'=>decimalMoney($portion),'amount_given'=>decimalMoney($portion+$receiptChange),'change'=>decimalMoney($receiptChange),'balance'=>decimalMoney($balance-$portion)]);
        }
        $result=['applied'=>$applied,'change'=>$change,'remaining'=>$total-$applied];
    });
    return $result;
}
