<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../includes/app.php';
require __DIR__.'/../includes/payment_collection.php';
$tag=bin2hex(random_bytes(5));$user=$room=$boarder=0;$messages=[];
function collectionCheck(bool $ok,string $label):void {global $messages;if(!$ok)throw new RuntimeException($label);$messages[]='PASS: '.$label;}
try {
    dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused','staff','active')",['Collection test','collect_'.$tag]);$user=(int)$pdo->lastInsertId();$_SESSION['user']=['id'=>$user,'role'=>'staff'];
    dbRun($pdo,'INSERT INTO rooms(room_name,capacity,monthly_price) VALUES (?,1,700)',['Collection '.$tag]);$room=(int)$pdo->lastInsertId();
    dbRun($pdo,"INSERT INTO boarders(full_name,permanent_address,boarder_type) VALUES (?,'Test','student')",['Collection '.$tag]);$boarder=(int)$pdo->lastInsertId();
    $bills=[];
    foreach(['2026-08-01','2026-09-01'] as $due){dbRun($pdo,"INSERT INTO payments(boarder_id,room_id,payment_month,amount,due_date,extension_until,status,recorded_by) VALUES (?,?,?,700,?,?,'unpaid',?)",[$boarder,$room,$due,$due,$due,$user]);$bills[]=(int)$pdo->lastInsertId();}
    $result=collectBoarderPayment($pdo,$boarder,90000,140000);
    collectionCheck($result===['applied'=>90000,'change'=>0,'remaining'=>50000],'Partial payment applies across outstanding bills and reports the total remaining');
    $rows=dbAll($pdo,'SELECT * FROM payment_transactions WHERE payment_id IN (?,?) ORDER BY id',$bills);
    collectionCheck($rows[0]['amount']==='700.00' && $rows[1]['amount']==='200.00','Oldest bill is paid before the newer bill');
    collectionCheck(count(boarderUnpaidBills($pdo,$boarder))===1,'Fully paid bills disappear from the unpaid list');
    try {collectBoarderPayment($pdo,$boarder,90000,140000);throw new LogicException('Stale payment accepted');}catch(RuntimeException $error){collectionCheck(true,'Stale or repeated requests cannot silently collect against a changed balance');}
    $result=collectBoarderPayment($pdo,$boarder,60000,50000);
    collectionCheck($result===['applied'=>50000,'change'=>10000,'remaining'=>0],'Overpayment pays the outstanding total and returns change');
    $totals=dbOne($pdo,'SELECT SUM(amount) applied,SUM(amount_given) given,SUM(change_amount) change_total FROM payment_transactions WHERE payment_id IN (?,?)',$bills);
    collectionCheck($totals['applied']==='1400.00' && $totals['given']==='1500.00' && $totals['change_total']==='100.00','Cash received and change are counted exactly once across multiple bills');
    collectionCheck(boarderUnpaidBills($pdo,$boarder)===[],'No paid bills remain in the summary');
    dbRun($pdo,'UPDATE payment_transactions SET refunded_amount=100 WHERE id=?',[$rows[1]['id']]);
    collectionCheck(count(boarderUnpaidBills($pdo,$boarder))===1,'Refunded payment is excluded from the retained total');
    dbRun($pdo,'UPDATE payments SET settled_on=? WHERE id=?',[date('Y-m-d'),$bills[1]]);
    collectionCheck(boarderUnpaidBills($pdo,$boarder)===[],'Departure-settled bills are not collected again');
}finally {
    if($boarder){dbRun($pdo,'DELETE t FROM payment_transactions t JOIN payments p ON p.id=t.payment_id WHERE p.boarder_id=?',[$boarder]);dbRun($pdo,'DELETE FROM payments WHERE boarder_id=?',[$boarder]);dbRun($pdo,'DELETE FROM boarders WHERE id=?',[$boarder]);}
    if($room)dbRun($pdo,'DELETE FROM rooms WHERE id=?',[$room]);
    if($user){dbRun($pdo,'DELETE FROM audit_logs WHERE user_id=?',[$user]);dbRun($pdo,'DELETE FROM users WHERE id=?',[$user]);}
}
echo implode("\n",$messages)."\n";
