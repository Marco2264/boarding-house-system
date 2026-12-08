<?php
// Some shared hosts disallow CREATE VIEW. Read the same billing terms from the assignment itself.
const BILLED_ROOM_SQL = 'COALESCE(a.temporary_from_room_id, IF(CURRENT_DATE < a.billing_switch_on,a.prior_billing_room_id,NULL),a.room_id)';
const BILLED_RENT_SQL = 'IF(CURRENT_DATE < a.billing_switch_on,a.prior_monthly_rent,a.monthly_rent)';
const BILLING_ASSIGNMENTS_SQL = '(SELECT a.*, '.BILLED_ROOM_SQL.' AS billed_room_id, '.BILLED_RENT_SQL.' AS billed_rent FROM room_assignments a)';

// Each stay has its own schedule; transfers during that stay keep it.
function startBoarderBillingStay(PDO $pdo,int $boarderId,string $date): void {
    dbRun($pdo,'UPDATE boarders SET billing_start_date=?,billing_stay=billing_stay+1 WHERE id=?',[$date,$boarderId]);
    audit($pdo,'boarder',$boarderId,'billing_restarted',['billing_start_date'=>$date]);
}

function billingDaysBetween(string $start, string $end): int {
    return max(0, (int)(new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->format('%r%a'));
}

// A transfer keeps the room that earned the cycle. For older unsynced
// periods, prefer a room occupied for at least 15 days of that period.
function billingCycleAssignment(array $assignments, string $start, string $end): ?array {
    $first = null;
    $last = null;
    foreach ($assignments as $row) {
        $moveOut = $row['move_out_date'] ?: $end;
        if ($row['assigned_at'] >= $end || $moveOut <= $start) continue;
        $first ??= $row;
        $last = $row;
        if (billingDaysBetween(max($start, $row['assigned_at']), min($end, $moveOut)) >= 15) return $row;
    }
    return $first && !$first['move_out_date'] ? $first : $last;
}
function billingTermsAt(array $assignment, string $cycleStart): array {
    if (!empty($assignment['temporary_from_room_id'])) {
        $assignment['room_id'] = $assignment['temporary_from_room_id'];
    } elseif (!empty($assignment['billing_switch_on']) && $cycleStart < $assignment['billing_switch_on']) {
        $assignment['room_id'] = $assignment['prior_billing_room_id'];
        $assignment['monthly_rent'] = $assignment['prior_monthly_rent'];
    }
    return $assignment;
}

// Keep the entire existing cycle at its original terms, including on the decision day.
function makeRelocationPermanent(PDO $pdo, array $stay): void {
    $tenant = (int)$stay['boarder_id'];
    syncBoarderBilling($pdo,$tenant);
    $schedule = dbOne($pdo,'SELECT billing_start_date,created_at FROM boarders WHERE id=?',[$tenant]);
    $switch = nextBoarderBillingDate($schedule);
    $rate = decimalMoney(roomMonthlyRent($pdo,(int)$stay['room_id']));
    dbRun($pdo,'UPDATE room_assignments SET prior_billing_room_id=temporary_from_room_id,
        prior_monthly_rent=monthly_rent,billing_switch_on=?,temporary_from_room_id=NULL,monthly_rent=? WHERE id=?',
        [$switch,$rate,$stay['id']]);
}
function syncBoarderBilling(PDO $pdo, int $boarderId, ?string $today=null): void {
    $today ??= date('Y-m-d');
    $sync = static function () use ($pdo,$boarderId,$today) {
        lockBoarders($pdo,[$boarderId]);
        $boarder=dbOne($pdo,'SELECT COALESCE(billing_start_date,DATE(created_at)) AS registered,billing_stay FROM boarders WHERE id=? AND deleted_at IS NULL',[$boarderId]);
        if (!$boarder) return;
        $start=new DateTimeImmutable($boarder['registered']);
        $assignments=dbAll($pdo,'SELECT * FROM room_assignments WHERE boarder_id=? ORDER BY assigned_at,id',[$boarderId]);
        if (!$assignments) return;
        // Preserve existing calendar bills and avoid charging their covered month again.
        $legacy=dbOne($pdo,'SELECT MAX(payment_month) AS last_month FROM payments WHERE boarder_id=? AND billing_stay=? AND billing_cycle_start IS NULL',[$boarderId,$boarder['billing_stay']]);
        $legacyEnd=$legacy['last_month'] ? (new DateTimeImmutable($legacy['last_month']))->modify('first day of next month')->format('Y-m-d') : null;
        $existing=array_column(dbAll($pdo,'SELECT billing_cycle_start FROM payments WHERE boarder_id=? AND billing_stay=? AND billing_cycle_start IS NOT NULL',[$boarderId,$boarder['billing_stay']]),'billing_cycle_start');
        while ($start->format('Y-m-d') <= $today) {
            $cycleStart=$start->format('Y-m-d');
            $due=$start->modify('+30 days')->format('Y-m-d');
            $start=$start->modify('+30 days');
            if (($legacyEnd && $cycleStart<$legacyEnd) || in_array($cycleStart,$existing,true)) continue;
            $assignment=billingCycleAssignment($assignments,$cycleStart,$due);
            if ($assignment) $assignment = billingTermsAt($assignment,$cycleStart);
            if (!$assignment || moneyCents((string)$assignment['monthly_rent'])<=0) continue;
            $extension=(new DateTimeImmutable($due))->modify('+'.DEFAULT_GRACE_DAYS.' days')->format('Y-m-d');
            dbRun($pdo,"INSERT INTO payments (boarder_id,room_id,payment_month,billing_cycle_start,amount,due_date,extension_until,status,recorded_by,billing_stay) VALUES (?,?,?,?,?,?,?,'unpaid',?,?)",[
                $boarderId,$assignment['room_id'],$due,$cycleStart,$assignment['monthly_rent'],$due,$extension,currentUser()['id'],$boarder['billing_stay']
            ]);
            audit($pdo,'payment',(int)$pdo->lastInsertId(),'charge_created',['cycle_start'=>$cycleStart,'due_date'=>$due,'schedule'=>'30_days']);
        }
    };
    if ($pdo->inTransaction()) $sync();
    else transaction($pdo, $sync);
}

function transferRentBalance(PDO $pdo, int $clientId, array $assignment, string $transferDate): int {
    if (billingDaysBetween($assignment['assigned_at'], $transferDate) < 15) return 0;
    $lastRoomDay = (new DateTimeImmutable($transferDate))->modify('-1 day')->format('Y-m-d');
    $shared = roomCurrentBill($pdo, (int)$assignment['room_id'], $lastRoomDay);
    if ($shared !== null) return $shared['balance'];
    $bill = dbOne($pdo, 'SELECT COALESCE(SUM(GREATEST(p.amount-COALESCE(t.paid,0),0)),0) AS balance
        FROM payments p JOIN boarders b ON b.id=p.boarder_id AND b.billing_stay=p.billing_stay
        LEFT JOIN (SELECT payment_id,SUM(amount-refunded_amount) AS paid FROM payment_transactions
            WHERE voided_at IS NULL GROUP BY payment_id) t ON t.payment_id=p.id
        WHERE p.boarder_id=? AND p.room_id=? AND p.settled_on IS NULL
            AND COALESCE(p.billing_cycle_start, DATE_SUB(p.payment_month, INTERVAL DAYOFMONTH(p.payment_month)-1 DAY))<=?',
        [$clientId, $assignment['room_id'], $lastRoomDay]);
    return moneyCents((string)$bill['balance']) ?? 0;
}

function roomTransferCurrentBill(PDO $pdo, int $clientId, int $roomId, string $date, bool $lock = false): ?array {
    return dbOne($pdo, 'SELECT p.*, COALESCE((SELECT SUM(t.amount-t.refunded_amount)
        FROM payment_transactions t WHERE t.payment_id=p.id AND t.voided_at IS NULL),0) AS transfer_paid
        FROM payments p JOIN boarders b ON b.id=p.boarder_id AND b.billing_stay=p.billing_stay
        WHERE p.boarder_id=? AND p.room_id=? AND p.settled_on IS NULL
        AND COALESCE(p.billing_cycle_start, DATE_SUB(p.payment_month, INTERVAL DAYOFMONTH(p.payment_month)-1 DAY))<=?
        AND COALESCE(DATE_ADD(p.billing_cycle_start, INTERVAL 29 DAY), LAST_DAY(p.payment_month))>=?
        ORDER BY p.due_date,p.id LIMIT 1'.($lock ? ' FOR UPDATE' : ''), [$clientId, $roomId, $date, $date]);
}

// Called within the same transaction as the tenant rate update.
function adjustCurrentTenantBill(PDO $pdo, array $stay, int $cents): void {
    $today = date('Y-m-d');
    $room = (int)billingTermsAt($stay,$today)['room_id'];
    lockRooms($pdo,[$room]);
    $bill = roomTransferCurrentBill($pdo,(int)$stay['boarder_id'],$room,$today,true);
    if (!$bill) throw new RuntimeException('There is no current bill for this assignment. Clear Include current bill to change future rent only.');
    $shared = roomCurrentBill($pdo,$room);
    if ($shared && ((int)$shared['bill_id'] !== (int)$bill['id'] || !canSetTenantRent($pdo,array_replace($stay,['room_id'=>$room,'temporary_from_room_id'=>null,'rent_type'=>'per_room'])))) {
        throw new RuntimeException('This current bill is shared with another boarder. Change future rent only.');
    }
    $paid = $shared ? $shared['paid'] : moneyCents((string)$bill['transfer_paid']);
    if ($paid > $cents) throw new RuntimeException('This bill already has '.peso(decimalMoney($paid)).' in payments. Resolve the overpayment first, or clear Include current bill.');
    $amount = decimalMoney($cents);
    $status = paymentStatus(array_replace($bill,['amount'=>$amount]),$paid);
    dbRun($pdo,'UPDATE payments SET amount=?,status=? WHERE id=?',[$amount,$status,$bill['id']]);
    audit($pdo,'payment',(int)$bill['id'],'charge_updated',['boarder_id'=>$stay['boarder_id'],'previous_amount'=>$bill['amount'],'amount'=>$amount,'reason'=>'Boarder rent adjustment']);
}
function roomTransferReplacementBill(PDO $pdo, int $clientId, int $oldRoom, int $newRoom, int $newRate, string $date): array {
    if ($date !== date('Y-m-d')) throw new RuntimeException('Apply the new rate only to a transfer taking effect today.');
    $bill = roomTransferCurrentBill($pdo, $clientId, $oldRoom, $date, true);
    if (!$bill) throw new RuntimeException('There is no current bill for this room to update.');
    $paid = moneyCents((string)$bill['transfer_paid']) ?? 0;
    foreach ([$oldRoom, $newRoom] as $roomId) {
        // A refund updates the tenant's old receipt and never writes to the destination room's shared bill.
        if ($roomId === $newRoom && $paid > $newRate) continue;
        $room = dbOne($pdo, 'SELECT billing_type FROM rooms WHERE id=?', [$roomId]);
        if ($room['billing_type'] === 'per_room') {
            $otherOccupant = dbOne($pdo, "SELECT id FROM room_assignments WHERE room_id=? AND boarder_id<>? AND status='active' LIMIT 1", [$roomId, $clientId]);
            $sharedBill = roomCurrentBill($pdo, $roomId, $date);
            if ($otherOccupant || ($sharedBill['paid'] ?? 0) > ($roomId === $oldRoom ? $paid : 0)) {
                throw new RuntimeException('Keep the current bill when the transfer involves other occupants or an existing shared payment.');
            }
        }
    }
    return $bill;
}

function recordTransferRefund(PDO $pdo, int $billId, int $cents): void {
    $receipts = dbAll($pdo, 'SELECT id, amount, refunded_amount FROM payment_transactions
        WHERE payment_id=? AND voided_at IS NULL ORDER BY id DESC FOR UPDATE', [$billId]);
    foreach ($receipts as $receipt) {
        $available = (moneyCents((string)$receipt['amount']) ?? 0) - (moneyCents((string)$receipt['refunded_amount']) ?? 0);
        $refund = min($cents, $available);
        if ($refund <= 0) continue;
        dbRun($pdo, 'UPDATE payment_transactions SET refunded_amount=refunded_amount+? WHERE id=?', [decimalMoney($refund), $receipt['id']]);
        $cents -= $refund;
        if ($cents === 0) return;
    }
    throw new RuntimeException('The payment records changed. Review the refund again.');
}

function boardingDuration(?string $start, ?string $end = null): ?array {
    if (!$start) return null;
    $from = new DateTimeImmutable($start);
    $until = new DateTimeImmutable($end ?: 'today');
    $duration = $from->diff(max($from, $until));
    $label = match (true) {
        $duration->y > 0 => $duration->y.' yr'.($duration->m ? ' '.$duration->m.' '.($duration->m === 1 ? 'mo' : 'mos') : ''),
        $duration->m > 0 => $duration->m.' '.($duration->m === 1 ? 'month' : 'months'),
        default => $duration->days.' '.($duration->days === 1 ? 'day' : 'days'),
    };
    return ['label'=>$label, 'since'=>'Since '.$from->format('M j, Y'), 'ended'=>$end !== null];
}

function billPeriod(array $bill): array {
    if (!empty($bill['billing_cycle_start'])) {
        $start = new DateTimeImmutable($bill['billing_cycle_start']);
        return [$start, $start->modify('+29 days')];
    }
    $month = new DateTimeImmutable($bill['payment_month']);
    return [$month->modify('first day of this month'), $month->modify('last day of this month')];
}

function billOverdueLabel(string $due, DateTimeImmutable $today): ?string {
    $days = (int)(new DateTimeImmutable($due))->diff($today)->format('%r%a');
    return $days > 0 ? 'Overdue by '.$days.' '.($days === 1 ? 'day' : 'days') : null;
}

function nextUnpaidBillPreview(array $client, ?array $assignment, array $bills, DateTimeImmutable $today): ?array {
    if (!$assignment || !array_filter($bills, static fn($bill) => ($bill['included'] ?? true) && $bill['balance_cents'] > 0 && !$bill['settled_on'])) return null;
    $day = $today->format('Y-m-d');
    $stayStart = $client['billing_start_date'] ?: substr($client['created_at'], 0, 10);
    $days = billingDaysBetween($stayStart, $day);
    if ($days % 30 < 15) return null;
    $start = (new DateTimeImmutable($stayStart))->modify('+'.((intdiv($days, 30) + 1) * 30).' days');
    $startDate = $start->format('Y-m-d');
    foreach ($bills as $bill) {
        [$existingStart, $existingEnd] = billPeriod($bill);
        if ($existingStart <= $start && $existingEnd >= $start) return null;
    }
    return [
        'room_id'=>$assignment['room_id'], 'room_name'=>$assignment['room_name'],
        'billing_cycle_start'=>$startDate, 'due_date'=>$start->modify('+30 days')->format('Y-m-d'),
        'amount'=>$assignment['monthly_rent'], 'balance_cents'=>0, 'preview'=>true, 'settled_on'=>null,
    ];
}
function syncAllBilling(PDO $pdo): void {
    foreach (dbAll($pdo,'SELECT DISTINCT a.boarder_id FROM room_assignments a JOIN boarders b ON b.id=a.boarder_id WHERE b.deleted_at IS NULL') as $row) syncBoarderBilling($pdo,(int)$row['boarder_id']);
}
function nextBoarderBillingDate(array $boarder, ?string $today=null): string {
    $today ??= date('Y-m-d');
    $start=new DateTimeImmutable(($boarder['billing_start_date'] ?? substr($boarder['created_at'],0,10)));
    $days=(int)$start->diff(new DateTimeImmutable($today))->format('%r%a');
    $offset=(max(0,intdiv($days,30))+1)*30;
    return $start->modify('+'.$offset.' days')->format('Y-m-d');
}
function advanceBillingCycle(PDO $pdo,int $boarderId): ?array {
    $active=dbOne($pdo,"SELECT * FROM room_assignments WHERE boarder_id=? AND status='active'",[$boarderId]);
    if (!$active) return null;
    $boarder=dbOne($pdo,'SELECT * FROM boarders WHERE id=? AND deleted_at IS NULL',[$boarderId]);
    $start=new DateTimeImmutable(($boarder['billing_start_date'] ?? substr($boarder['created_at'],0,10)));
    $latest=dbOne($pdo,'SELECT MAX(payment_month) AS last_date FROM payments WHERE boarder_id=? AND billing_stay=? AND settled_on IS NULL',[$boarderId,$boarder['billing_stay']]);
    $limit=max(date('Y-m-d'),$latest['last_date'] ?? date('Y-m-d'));
    while ($start->format('Y-m-d')<$limit) $start=$start->modify('+30 days');
    $active = billingTermsAt($active,$start->format('Y-m-d'));
    return ['start'=>$start->format('Y-m-d'),'due'=>$start->modify('+30 days')->format('Y-m-d'),'rent'=>$active['monthly_rent'],'room_id'=>(int)$active['room_id'],'billing_stay'=>(int)$boarder['billing_stay']];
}
function boarderPaymentDueSoon(?string $dueDate): bool {
    $today = new DateTimeImmutable('today');
    return $dueDate !== null && $dueDate >= $today->format('Y-m-d')
        && $dueDate <= $today->modify('+15 days')->format('Y-m-d');
}

function boarderNextDueDate(array $boarder): string {
    // An outstanding bill keeps its due date even when a later bill was prepaid.
    if (!empty($boarder['bill_due_date'])) return $boarder['bill_due_date'];
    return max(nextBoarderBillingDate($boarder),$boarder['next_paid_due'] ?? '');
}
function boarderBillingDates(PDO $pdo,int $boarderId): array {
    return dbOne($pdo,'SELECT MIN(CASE WHEN p.amount>COALESCE(t.paid,0) THEN p.due_date END) AS bill_due_date,
        MAX(CASE WHEN p.billing_cycle_start IS NOT NULL AND COALESCE(t.paid,0)>=p.amount THEN DATE_ADD(p.payment_month, INTERVAL 30 DAY) END) AS next_paid_due
        FROM payments p JOIN boarders b ON b.id=p.boarder_id AND b.billing_stay=p.billing_stay LEFT JOIN (SELECT payment_id,SUM(amount-refunded_amount) AS paid FROM payment_transactions WHERE voided_at IS NULL GROUP BY payment_id) t ON t.payment_id=p.id WHERE p.boarder_id=? AND p.settled_on IS NULL',[$boarderId]) ?? [];
}

// Start after every overlapping current invoice so an advance cannot credit today's rent.
function sharedAdvanceTarget(PDO $pdo, int $roomId, array $current): array {
    $date = date('Y-m-d');
    $bill = $current;
    while ($bill['due'] && $bill['balance'] === 0) {
        $end = dbOne($pdo, "SELECT MAX(COALESCE(DATE_ADD(p.billing_cycle_start, INTERVAL 29 DAY), LAST_DAY(p.payment_month))) AS last_day
            FROM payments p JOIN boarders b ON b.id=p.boarder_id AND b.billing_stay=p.billing_stay
            JOIN ".BILLING_ASSIGNMENTS_SQL." a ON a.boarder_id=b.id AND a.billed_room_id=p.room_id AND a.status='active'
            WHERE p.room_id=? AND p.settled_on IS NULL
              AND COALESCE(p.billing_cycle_start, DATE_SUB(p.payment_month, INTERVAL DAYOFMONTH(p.payment_month)-1 DAY)) <= ?
              AND COALESCE(DATE_ADD(p.billing_cycle_start, INTERVAL 29 DAY), LAST_DAY(p.payment_month)) >= ?", [$roomId,$date,$date]);
        $last = max(billPeriod($bill)[1]->format('Y-m-d'), $end['last_day'] ?? '');
        $date = (new DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d');
        $bill = roomCurrentBill($pdo, $roomId, $date);
    }
    return ['start'=>$date, 'bill'=>$bill];
}

function canSetTenantRent(PDO $pdo, array $stay): bool {
    if ($stay['rent_type'] === 'per_occupant') return true;
    $room = (int)($stay['temporary_from_room_id'] ?: $stay['room_id']);
    $other = dbOne($pdo,"SELECT id FROM ".BILLING_ASSIGNMENTS_SQL." a WHERE status='active' AND boarder_id<>?
        AND (room_id=? OR billed_room_id=?) LIMIT 1",
        [$stay['boarder_id'],$room,$room]);
    return $stay['rent_type'] === 'per_room' && !$other;
}
function roomCurrentBillIsPaid(PDO $pdo, int $roomId): bool {
    $bill = roomCurrentBill($pdo, $roomId);
    return $bill !== null && $bill['balance'] === 0;
}

function requireIndividualPaymentRoom(PDO $pdo, int $boarderId): void {
    $assignment = dbOne($pdo, "SELECT ".BILLED_ROOM_SQL." AS room_id FROM room_assignments a WHERE boarder_id=? AND status='active' FOR UPDATE", [$boarderId]);
    if (!$assignment) return;
    $room = dbOne($pdo, 'SELECT billing_type FROM rooms WHERE id=? FOR UPDATE', [(int)$assignment['room_id']]);
    if (($room['billing_type'] ?? '') === 'per_room') {
        throw new RuntimeException('Open Manage Payment for the room to record shared rent.');
    }
}

function roomCurrentBill(PDO $pdo, int $roomId, ?string $today=null): ?array {
    $room = dbOne($pdo, "SELECT monthly_price FROM rooms WHERE id=? AND billing_type='per_room'", [$roomId]);
    $roomRent = $room ? moneyCents((string)$room['monthly_price']) : 0;
    if (!$roomRent || $roomRent <= 0) return null;
    $today ??= date('Y-m-d');
    $roomPayments = dbOne($pdo, "SELECT COALESCE(SUM(t.amount-t.refunded_amount) OVER (),0) AS paid,
        p.id AS bill_id, p.amount, p.due_date AS due, p.billing_cycle_start, p.payment_month
        FROM payments p
        JOIN boarders b ON b.id=p.boarder_id AND (b.billing_stay=p.billing_stay OR p.settled_on IS NOT NULL)
        LEFT JOIN payment_transactions t ON t.payment_id=p.id AND t.voided_at IS NULL
        WHERE p.room_id=? AND EXISTS (
            SELECT 1 FROM room_assignments a
            WHERE a.boarder_id=p.boarder_id AND (
                (a.status='active' AND p.settled_on IS NULL AND p.room_id=COALESCE(a.temporary_from_room_id,IF(? < a.billing_switch_on,a.prior_billing_room_id,NULL),a.room_id)) OR
                (p.room_id=COALESCE(a.temporary_from_room_id,a.prior_billing_room_id) AND a.assigned_at <= ? AND (a.move_out_date IS NULL OR a.move_out_date>=COALESCE(p.billing_cycle_start,p.payment_month)) AND (a.billing_switch_on IS NULL OR ? < a.billing_switch_on) AND p.settled_on IS NULL) OR
                (a.room_id=p.room_id AND a.status='ended' AND a.move_out_date=p.settled_on AND EXISTS (
                    SELECT 1 FROM room_assignments remaining
                    WHERE remaining.room_id=a.room_id AND remaining.status='active'
                        AND remaining.boarder_id<>a.boarder_id
                        AND remaining.assigned_at<=a.move_out_date
                ))
            )
        )
            AND COALESCE(p.billing_cycle_start, DATE_SUB(p.payment_month, INTERVAL DAYOFMONTH(p.payment_month)-1 DAY)) <= ?
            AND (CASE WHEN p.billing_cycle_start IS NULL THEN LAST_DAY(p.payment_month)
                ELSE DATE_ADD(p.billing_cycle_start, INTERVAL 29 DAY) END) >= ?
        -- Settled contributions count toward paid, but an open bill supplies the room charge.
        ORDER BY (p.settled_on IS NOT NULL),p.due_date,p.id LIMIT 1",
        [$roomId,$today,$today,$today,$today,$today]);
    $paid = moneyCents((string)($roomPayments['paid'] ?? '0'));
    if (!$roomPayments) {
        $terms = dbOne($pdo,"SELECT COUNT(*) AS tenants, MIN(IF(? < billing_switch_on,prior_monthly_rent,monthly_rent)) AS rent
            FROM room_assignments WHERE status='active'
            AND COALESCE(temporary_from_room_id,IF(? < billing_switch_on,prior_billing_room_id,NULL),room_id)=?",
            [$today,$today,$roomId]);
        if ((int)$terms['tenants'] === 1) $roomRent = moneyCents((string)$terms['rent']);
    }    $amount = $roomPayments ? moneyCents((string)$roomPayments['amount']) : $roomRent;
    return ['amount'=>$amount, 'paid'=>$paid, 'balance'=>max(0, $amount-$paid), 'due'=>$roomPayments['due'] ?? null,
        'bill_id'=>$roomPayments['bill_id'] ?? null,
        'billing_cycle_start'=>$roomPayments['billing_cycle_start'] ?? null, 'payment_month'=>$roomPayments['payment_month'] ?? null];
}
