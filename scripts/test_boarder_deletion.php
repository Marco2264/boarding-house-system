<?php
if(PHP_SAPI!=='cli') exit;
require __DIR__.'/../includes/boarder_deletion.php';
$tag=bin2hex(random_bytes(5)); $user=$room=$id=0;
function deletionCheck(bool $ok,string $label): void { if(!$ok) throw new RuntimeException($label); echo "PASS: $label\n"; }
function deletionFails(callable $fn,string $label): void { try { $fn(); } catch(RuntimeException $e) { deletionCheck(true,$label); return; } throw new RuntimeException($label); }
try {
 dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused','staff','active')",['Deletion test','delete_'.$tag]); $user=(int)$pdo->lastInsertId(); $_SESSION['user']=['id'=>$user];
 dbRun($pdo,'INSERT INTO rooms(room_name,capacity,monthly_price) VALUES (?,2,700)',['Delete '.$tag]); $room=(int)$pdo->lastInsertId();
 dbRun($pdo,"INSERT INTO boarders(full_name,permanent_address,boarder_type) VALUES (?,'Test','student')",['Delete '.$tag]); $id=(int)$pdo->lastInsertId();
 dbRun($pdo,'UPDATE boarders SET billing_start_date=? WHERE id=?',[date('Y-m-d',strtotime('-10 days')),$id]);
 dbRun($pdo,"INSERT INTO room_assignments(boarder_id,room_id,assigned_at,monthly_rent,status) VALUES (?,?,?,700,'active')",[$id,$room,date('Y-m-d',strtotime('-10 days'))]);
 syncBoarderBilling($pdo,$id);
 deletionFails(fn()=>boarderDeletionSummary($pdo,$id),'Unpaid current cycle blocks deletion');
 $bill=dbOne($pdo,'SELECT * FROM payments WHERE boarder_id=?',[$id]);
 dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,paid_on,recorded_by) VALUES (?,700,?,?)',[$bill['id'],date('Y-m-d'),$user]);
 $start=date('Y-m-d',strtotime('+30 days'));$due=date('Y-m-d',strtotime('+60 days'));
 dbRun($pdo,"INSERT INTO payments(boarder_id,room_id,payment_month,billing_cycle_start,amount,due_date,extension_until,status,recorded_by) VALUES (?,?,?,?,700,?,?,'unpaid',?)",[$id,$room,$due,$start,$due,$due,$user]); $future=(int)$pdo->lastInsertId();
 dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,paid_on,recorded_by) VALUES (?,200,250,50,?,?)',[$future,date('Y-m-d'),$user]);
 deleteSettledBoarder($pdo,$id);
 deletionCheck(!empty(dbOne($pdo,'SELECT deleted_at FROM boarders WHERE id=?',[$id])['deleted_at']),'Deleted profile is archived');
 deletionCheck(!dbOne($pdo,"SELECT id FROM room_assignments WHERE boarder_id=? AND status='active'",[$id]),'Deletion frees the occupied room');
 deletionCheck((int)dbOne($pdo,'SELECT COUNT(*) AS n FROM payment_transactions t JOIN payments p ON p.id=t.payment_id WHERE p.boarder_id=?',[$id])['n']===2,'Financial receipts remain stored');
 deletionCheck(dbOne($pdo,'SELECT refunded_amount FROM payment_transactions WHERE payment_id=?',[$future])['refunded_amount']==='0.00','Future advance receipt stays intact');
 deletionFails(fn()=>deleteSettledBoarder($pdo,$id),'Repeat deletion is blocked');
} finally {
 if($id) { dbRun($pdo,'DELETE t FROM payment_transactions t JOIN payments p ON p.id=t.payment_id WHERE p.boarder_id=?',[$id]); dbRun($pdo,'DELETE FROM payments WHERE boarder_id=?',[$id]); dbRun($pdo,'DELETE FROM room_assignments WHERE boarder_id=?',[$id]); dbRun($pdo,'DELETE FROM boarders WHERE id=?',[$id]); }
 if($room) dbRun($pdo,'DELETE FROM rooms WHERE id=?',[$room]);
 if($user) { dbRun($pdo,'DELETE FROM audit_logs WHERE user_id=?',[$user]); dbRun($pdo,'DELETE FROM users WHERE id=?',[$user]); }
 session_destroy();
}
