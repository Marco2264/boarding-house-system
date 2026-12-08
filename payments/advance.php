<?php
require_once __DIR__.'/../includes/app.php';
requireLogin();
requirePermission('collect_payments');
postGuard();
$id=validId($_POST['boarder_id'] ?? null);
if (!$id) failPage('Boarder not found.',404);
try {
    $given=moneyCents(inputText('amount'));
    $paidOn=inputText('paid_on');
    $nextDue=inputText('next_due')==='1';
    if (!$given || $given<0 || !validDate($paidOn) || $paidOn>date('Y-m-d')) throw new RuntimeException('Enter a positive amount and a payment date no later than today.');
    syncBoarderBilling($pdo,$id);
    $confirmation='';
    transaction($pdo,static function () use ($pdo,$id,$given,$paidOn,$nextDue,&$confirmation) {
        lockBoarders($pdo,[$id]);
        requireIndividualPaymentRoom($pdo, $id);
        if ($nextDue && dbOne($pdo,'SELECT p.id FROM payments p JOIN boarders b ON b.id=p.boarder_id AND b.billing_stay=p.billing_stay LEFT JOIN (SELECT payment_id,SUM(amount-refunded_amount) AS paid FROM payment_transactions WHERE voided_at IS NULL GROUP BY payment_id) t ON t.payment_id=p.id WHERE p.boarder_id=? AND p.settled_on IS NULL AND p.amount>COALESCE(t.paid,0) LIMIT 1',[$id])) {
            throw new RuntimeException('There is an unpaid bill. Reopen Payment to pay its remaining balance first.');
        }
        $cycle=advanceBillingCycle($pdo,$id);
        if (!$cycle) throw new RuntimeException('Assign a room before recording advance rent.');
        $nextRoom = dbOne($pdo,'SELECT billing_type FROM rooms WHERE id=?',[$cycle['room_id']]);
        if ($nextRoom['billing_type'] === 'per_room') throw new RuntimeException('The next period uses shared room billing. Record its payment through the room when that period opens.');
        if (inputText('cycle_start')!==$cycle['start']) throw new RuntimeException('The advance bill has changed. Review the updated dates and try again.');
        $rent=moneyCents((string)$cycle['rent']);
        if (!$rent || $rent<=0) throw new RuntimeException('Set a positive room rent before recording advance payment.');
        $applied=min($given,$rent);
        $change=$given-$applied;
        $confirmation='Remaining balance: '.peso(decimalMoney($rent-$applied)).'.'.($change>0 ? ' Change: '.peso(decimalMoney($change)).'.' : '');
        $extension=(new DateTimeImmutable($cycle['due']))->modify('+'.DEFAULT_GRACE_DAYS.' days')->format('Y-m-d');
        dbRun($pdo,'INSERT INTO payments (boarder_id,room_id,payment_month,billing_cycle_start,amount,due_date,extension_until,status,payment_date,recorded_by,billing_stay) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$id,$cycle['room_id'],$cycle['due'],$cycle['start'],decimalMoney($rent),$cycle['due'],$extension,$applied===$rent ? 'paid' : 'unpaid',$paidOn,currentUser()['id'],$cycle['billing_stay']]);
        $invoice=(int)$pdo->lastInsertId();
        dbRun($pdo,'INSERT INTO payment_transactions (payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by,remarks) VALUES (?,?,?,?,?,?,?,?)',[$invoice,decimalMoney($applied),decimalMoney($given),decimalMoney($change),decimalMoney($rent-$applied),$paidOn,currentUser()['id'],$nextDue ? 'Next due payment' : 'Advance payment']);
        audit($pdo,'payment',$invoice,'advance_payment',['cycle_start'=>$cycle['start'],'amount_given'=>decimalMoney($given),'change'=>decimalMoney($change)]);
    });
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success'=>true,'message'=>$confirmation]);
        exit;
    }
    setFlash('success',$nextDue ? 'Payment recorded for the next due date.' : 'Advance payment recorded.');
    redirect('index.php?boarder_id='.$id.'&tab=history');
} catch (Throwable $error) {
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success'=>false,'error'=>friendlyError($error)]);
        exit;
    }
    setFlash('error',friendlyError($error));
    redirect('index.php?boarder_id='.$id.'&tab=payment');
}
