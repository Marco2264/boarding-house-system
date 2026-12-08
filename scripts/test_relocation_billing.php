<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/maintenance_transfers.php';
require_once __DIR__.'/../includes/payment_collection.php';

function checkRelocation(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$user = dbOne($pdo,'SELECT id FROM users ORDER BY id LIMIT 1');
$_SESSION['user'] = $user;
$pdo->beginTransaction();
try {
    foreach (['per_room'=>1500,'per_occupant'=>2000] as $type=>$rent) {
        dbRun($pdo,'INSERT INTO rooms(room_name,capacity,monthly_price,billing_type) VALUES (?,3,?,?)',[uniqid('billing-test-'),$rent,$type]);
        $rooms[$type]=(int)$pdo->lastInsertId();
    }
    $origin=$rooms['per_room'];
    $dest=$rooms['per_occupant'];
    $start=date('Y-m-d',strtotime('-4 days'));
    foreach ([1,2] as $i) {
        dbRun($pdo,"INSERT INTO boarders(full_name,permanent_address,boarder_type,billing_start_date) VALUES ('Billing test','Test','working',?)",[$start]);
        $tenant=(int)$pdo->lastInsertId();
        dbRun($pdo,"INSERT INTO room_assignments(room_id,boarder_id,assigned_at,monthly_rent,status) VALUES (?,?,?,1500,'active')",[$origin,$tenant,$start]);
        $plan[$pdo->lastInsertId()]=$dest;
        syncBoarderBilling($pdo,$tenant);
    }
    $invoice=roomCurrentBill($pdo,$origin)['bill_id'];
    dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by) VALUES (?,1500,1500,0,0,CURRENT_DATE,?)',[$invoice,$user['id']]);
    applyMaintenanceTransfers($pdo,$origin,$plan);
    checkRelocation(roomCurrentBillIsPaid($pdo,$origin),'Shared paid status was lost');
    checkRelocation(!boarderUnpaidBills($pdo,$tenant),'Boarder charged individually for shared rent');
    $roomId=$origin;
    ob_start();
    require __DIR__.'/../payments/room_modal.php';
    $markup=ob_get_clean();
    checkRelocation(str_contains($markup,'Billed room:') && str_contains($markup,'Temporarily staying in:') && str_contains($markup,'>Paid<'),'Manage Payment missing relocation or paid status');
    $active=dbOne($pdo,"SELECT * FROM room_assignments WHERE boarder_id=? AND status='active'",[$tenant]);
    $next=nextBoarderBillingDate(['billing_start_date'=>$start]);
    checkRelocation((int)advanceBillingCycle($pdo,$tenant)['room_id']===$origin,'Temporary advance used destination');
    makeRelocationPermanent($pdo,$active);
    checkRelocation(roomCurrentBillIsPaid($pdo,$origin),'Permanent decision changed current cycle');
    $effective=dbOne($pdo,'SELECT billed_room_id,billed_rent FROM billing_assignments WHERE id=?',[$active['id']]);
    checkRelocation((int)$effective['billed_room_id']===$origin && (float)$effective['billed_rent']===1500.0,'Wrong current terms');
    syncBoarderBilling($pdo,$tenant,$next);
    $nextBill=dbOne($pdo,'SELECT room_id,amount FROM payments WHERE boarder_id=? AND billing_cycle_start=?',[$tenant,$next]);
    checkRelocation((int)$nextBill['room_id']===$dest && (float)$nextBill['amount']===2000.0,'Next cycle terms incorrect');
    dbRun($pdo,"INSERT INTO boarders(full_name,permanent_address,boarder_type,billing_start_date) VALUES ('Individual test','Test','working',?)",[$start]);
    $individual=(int)$pdo->lastInsertId();
    dbRun($pdo,"INSERT INTO room_assignments(room_id,boarder_id,assigned_at,monthly_rent,status) VALUES (?,?,?,2000,'active')",[$dest,$individual,$start]);
    syncBoarderBilling($pdo,$individual);
    $ownBill=boarderUnpaidBills($pdo,$individual)[0];
    dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by) VALUES (?,500,500,0,1500,CURRENT_DATE,?)',[$ownBill['id'],$user['id']]);
    $moves=[];
    foreach (dbAll($pdo,"SELECT id FROM room_assignments WHERE room_id=? AND status='active'",[$dest]) as $a) $moves[$a['id']]=$origin;
    applyMaintenanceTransfers($pdo,$dest,$moves);
    $partial=boarderUnpaidBills($pdo,$individual)[0];
    checkRelocation($partial['id']===$ownBill['id'] && (float)$partial['paid']===500.0 && (float)$partial['amount']===2000.0,'Partial individual balance changed in shared host room');
    echo "Individual partial payment retained in a shared host room.\n";    echo "Shared payment, temporary advance, permanent decision and next-cycle billing passed.\n";
} finally { $pdo->rollBack(); }
