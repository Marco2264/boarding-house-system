<?php
if(PHP_SAPI!=='cli')exit;
if(($argv[1] ?? '')==='assign') {
    session_id($argv[2]);$_SERVER['REQUEST_METHOD']='POST';
    $_POST=json_decode(base64_decode($argv[3]),true,512,JSON_THROW_ON_ERROR);
    require __DIR__.'/../boarders/room_action.php';exit;
}
require __DIR__.'/../includes/boarder_deletion.php';
require __DIR__.'/../includes/boarder_directory.php';
require __DIR__.'/../includes/payment_collection.php';
$tag=bin2hex(random_bytes(5));$user=$boarder=0;$rooms=[];$messages=[];
function returningCheck(bool $ok,string $label):void {global $messages;if(!$ok)throw new RuntimeException($label);$messages[]='PASS: '.$label;}
try {
    dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused','staff','active')",['Return test','return_'.$tag]);$user=(int)$pdo->lastInsertId();$_SESSION['user']=['id'=>$user,'role'=>'staff'];
    $token=csrfToken();$session=session_id();session_write_close();
    $today=date('Y-m-d');$oldStart=date('Y-m-d',strtotime('-20 days'));
    dbRun($pdo,"INSERT INTO boarders(full_name,permanent_address,boarder_type,billing_start_date) VALUES (?,'Test','student',?)",['Return '.$tag,$oldStart]);$boarder=(int)$pdo->lastInsertId();
    foreach([700,900] as $rent){dbRun($pdo,'INSERT INTO rooms(room_name,capacity,monthly_price) VALUES (?,2,?)',['Return '.$tag.' '.$rent,$rent]);$rooms[]=(int)$pdo->lastInsertId();}
    dbRun($pdo,"INSERT INTO room_assignments(boarder_id,room_id,assigned_at,monthly_rent,status) VALUES (?,?,?,700,'active')",[$boarder,$rooms[0],$oldStart]);syncBoarderBilling($pdo,$boarder);
    $oldBill=dbOne($pdo,'SELECT * FROM payments WHERE boarder_id=?',[$boarder]);
    dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by) VALUES (?,700,700,0,0,?,?)',[$oldBill['id'],$today,$user]);
    $futureStart=date('Y-m-d',strtotime($oldStart.' +90 days'));$futureDue=date('Y-m-d',strtotime($futureStart.' +30 days'));
    dbRun($pdo,"INSERT INTO payments(boarder_id,room_id,payment_month,billing_cycle_start,amount,due_date,extension_until,status,recorded_by) VALUES (?,?,?,?,700,?,?,'paid',?)",[$boarder,$rooms[0],$futureDue,$futureStart,$futureDue,$futureDue,$user]);$oldFuture=(int)$pdo->lastInsertId();
    dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by) VALUES (?,700,700,0,0,?,?)',[$oldFuture,$today,$user]);
    $depart=static function()use($pdo,$boarder,$today){transaction($pdo,function()use($pdo,$boarder,$today){lockBoarders($pdo,[$boarder]);$summary=boarderDepartureSummary($pdo,$boarder,$today,false);settleBoarderDeparture($pdo,$summary,'move_out');dbRun($pdo,"UPDATE room_assignments SET status='ended',move_out_date=? WHERE boarder_id=? AND status='active'",[$today,$boarder]);});};
    $depart();
    $assign=static function(int $room)use($session,$token,$boarder,$today){$request=['csrf_token'=>$token,'boarder_id'=>$boarder,'room_id'=>$room,'action'=>'assign','date'=>$today];$cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' assign '.escapeshellarg($session).' '.escapeshellarg(base64_encode(json_encode($request)));shell_exec($cmd);};
    $assign($rooms[0]);syncBoarderBilling($pdo,$boarder);
    $profile=dbOne($pdo,'SELECT * FROM boarders WHERE id=?',[$boarder]);$bills=boarderUnpaidBills($pdo,$boarder);
    returningCheck($profile['billing_start_date']===$today && (int)$profile['billing_stay']===1,'Actual reassignment endpoint starts a new stay on the assignment date');
    returningCheck(count($bills)===1 && $bills[0]['billing_cycle_start']===$today && $bills[0]['due_date']===date('Y-m-d',strtotime('+30 days')),'Returning renter has a fresh unpaid bill due in 30 days');
    $row=boarderDirectoryRows($pdo,'Return '.$tag)[0];
    returningCheck(moneyCents((string)$row['outstanding'])===70000 && $row['bill_due_date']===$bills[0]['due_date'],'Directory shows unpaid status and the new due date');
    $dates=boarderBillingDates($pdo,$boarder);
    returningCheck($dates['next_paid_due']===null && $dates['bill_due_date']===$bills[0]['due_date'],'Refunded historical bills do not mark the new stay paid');
    collectBoarderPayment($pdo,$boarder,70000,70000);
    returningCheck(advanceBillingCycle($pdo,$boarder)['due']===date('Y-m-d',strtotime('+60 days')),'Old advance bills do not push the new stay’s next due date forward');
    $depart();$assign($rooms[0]);syncBoarderBilling($pdo,$boarder);
    returningCheck(count(boarderUnpaidBills($pdo,$boarder))===1 && (int)dbOne($pdo,'SELECT billing_stay FROM boarders WHERE id=?',[$boarder])['billing_stay']===2,'Same-day move-out and return creates a distinct unpaid bill without duplicate-key errors');
    $before=boarderBillingDates($pdo,$boarder);$assign($rooms[1]);syncBoarderBilling($pdo,$boarder);
    returningCheck((int)dbOne($pdo,'SELECT billing_stay FROM boarders WHERE id=?',[$boarder])['billing_stay']===2 && boarderBillingDates($pdo,$boarder)===$before,'An active room transfer preserves the stay and billing dates');
    returningCheck((int)dbOne($pdo,'SELECT COUNT(*) AS n FROM payments WHERE boarder_id=? AND settled_on IS NOT NULL',[$boarder])['n']===3,'Closed bills and refund history remain preserved across returns');
}finally {
    if($boarder){dbRun($pdo,'DELETE t FROM payment_transactions t JOIN payments p ON p.id=t.payment_id WHERE p.boarder_id=?',[$boarder]);dbRun($pdo,'DELETE FROM payments WHERE boarder_id=?',[$boarder]);dbRun($pdo,'DELETE FROM room_assignments WHERE boarder_id=?',[$boarder]);dbRun($pdo,'DELETE FROM boarders WHERE id=?',[$boarder]);}
    foreach($rooms as $room)dbRun($pdo,'DELETE FROM rooms WHERE id=?',[$room]);
    if($user){dbRun($pdo,'DELETE FROM audit_logs WHERE user_id=?',[$user]);dbRun($pdo,'DELETE FROM users WHERE id=?',[$user]);}
}
echo implode("\n",$messages)."\n";
