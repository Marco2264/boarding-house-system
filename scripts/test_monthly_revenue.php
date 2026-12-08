<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../includes/app.php';
ob_start();
$pdo->beginTransaction();$tag=bin2hex(random_bytes(5));
try {
    dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused','admin','active')",['Revenue test','revenue_'.$tag]);$user=(int)$pdo->lastInsertId();$_SESSION['user']=['id'=>$user,'role'=>'admin'];
    dbRun($pdo,'INSERT INTO rooms(room_name,capacity,monthly_price) VALUES (?,1,700)',['Revenue '.$tag]);$room=(int)$pdo->lastInsertId();
    $name='Revenue <name> '.$tag;
    dbRun($pdo,"INSERT INTO boarders(full_name,permanent_address,boarder_type) VALUES (?,'Test','student')",[$name]);$boarder=(int)$pdo->lastInsertId();
    dbRun($pdo,"INSERT INTO payments(boarder_id,room_id,payment_month,amount,due_date,extension_until,status,recorded_by) VALUES (?,?,'1001-02-01',3000,'1001-02-01','1001-02-01','unpaid',?)",[$boarder,$room,$user]);$bill=(int)$pdo->lastInsertId();
    foreach([['1001-01-01',200,200,0,0,null],['1001-01-31',700,1000,300,100,null],['1001-02-01',900,900,0,0,null],['1001-01-20',400,400,0,0,'1001-01-21 00:00:00']] as [$date,$amount,$given,$change,$refund,$void])dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,refunded_amount,paid_on,recorded_by,voided_at) VALUES(?,?,?,?,?,?,?,?)',[$bill,$amount,$given,$change,$refund,$date,$user,$void]);
    $_GET=['month'=>'1001-01'];ob_start();require __DIR__.'/../dashboard_payments.php';$html=ob_get_clean();
    if(!str_contains($html,peso('800')) || substr_count($html,e($name))!==2 || !str_contains($html,e($name)) || str_contains($html,'Feb 1, 1001') || str_contains($html,'Jan 20, 1001'))throw new RuntimeException('Monthly breakdown is incorrect.');
    echo "PASS: Selected month includes its first and last day, escapes renter names, and excludes next-month and voided payments.\n";
    echo "PASS: Modal total matches net collected rent after refunds, excluding returned cash change.\n";
    dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,refunded_amount,paid_on,recorded_by) VALUES (?,200,200,0,0,?,?)',[$bill,'1001-03-01',$user]);
    $refundReceipt=(int)$pdo->lastInsertId();
    $before=dbOne($pdo,"SELECT SUM(amount-refunded_amount) AS total FROM payment_transactions WHERE voided_at IS NULL AND paid_on>='1001-03-01' AND paid_on<'1001-04-01'");
    dbRun($pdo,'UPDATE payment_transactions SET refunded_amount=100 WHERE id=?',[$refundReceipt]);
    $after=dbOne($pdo,"SELECT SUM(amount-refunded_amount) AS total FROM payment_transactions WHERE voided_at IS NULL AND paid_on>='1001-03-01' AND paid_on<'1001-04-01'");
    $_GET=['month'=>'1001-03'];ob_start();require __DIR__.'/../dashboard_payments.php';$refundedHtml=ob_get_clean();
    if(moneyCents((string)$before['total'])!==20000 || moneyCents((string)$after['total'])!==10000 || !str_contains($refundedHtml,peso('100')) || !str_contains($refundedHtml,'Refunded'))throw new RuntimeException('Refund did not reduce monthly revenue correctly.');
    echo "PASS: Revenue of 200 becomes 100 after a refund of 100, including the monthly modal.\n";
}finally {if($pdo->inTransaction())$pdo->rollBack();}
ob_end_flush();
