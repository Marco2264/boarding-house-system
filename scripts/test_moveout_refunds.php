<?php
if(PHP_SAPI!=='cli') exit;
if(($argv[1] ?? '')==='moveout') {
 session_id($argv[2]); $_SERVER['REQUEST_METHOD']='POST';
 $_POST=json_decode(base64_decode($argv[3]),true,512,JSON_THROW_ON_ERROR);
 require __DIR__.'/../boarders/room_action.php'; exit;
}
ob_start();
require __DIR__.'/../includes/boarder_deletion.php';
$tag=bin2hex(random_bytes(5));$user=$room=$id=0;
function moveCheck(bool $ok,string $label): void { if(!$ok) throw new RuntimeException($label); echo "PASS: $label\n"; }
try {
 $password=bin2hex(random_bytes(16));
 dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,?,'admin','active')",['Refund test','refund_'.$tag,appPasswordHash($password)]); $user=(int)$pdo->lastInsertId();$_SESSION['user']=['id'=>$user];
 $token=csrfToken();$session=session_id();session_write_close();
 dbRun($pdo,'INSERT INTO rooms(room_name,capacity,monthly_price) VALUES (?,2,300)',['Refund '.$tag]);$room=(int)$pdo->lastInsertId();
 $start=date('Y-m-d',strtotime('-10 days'));
 dbRun($pdo,"INSERT INTO boarders(full_name,permanent_address,boarder_type,billing_start_date) VALUES (?,'Test','student',?)",['Refund '.$tag,$start]);$id=(int)$pdo->lastInsertId();
 dbRun($pdo,"INSERT INTO room_assignments(boarder_id,room_id,assigned_at,monthly_rent,status) VALUES (?,?,?,300,'active')",[$id,$room,$start]);
 syncBoarderBilling($pdo,$id);$bill=dbOne($pdo,'SELECT * FROM payments WHERE boarder_id=?',[$id]);
 dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,paid_on,recorded_by) VALUES (?,300,?,?)',[$bill['id'],date('Y-m-d'),$user]);
 $send=static function(array $request) use($session): void { $cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' moveout '.escapeshellarg($session).' '.escapeshellarg(base64_encode(json_encode($request)));shell_exec($cmd); };
 $request=['csrf_token'=>$token,'boarder_id'=>$id,'action'=>'end','date'=>date('Y-m-d')];
 $send($request);
 moveCheck((bool)dbOne($pdo,"SELECT id FROM room_assignments WHERE boarder_id=? AND status='active'",[$id]),'Move-out requires password confirmation');
 $send(['confirm_password'=>$password,'csrf_token'=>$token,'boarder_id'=>$id,'action'=>'end','date'=>date('Y-m-d')]);
 moveCheck(!dbOne($pdo,"SELECT id FROM room_assignments WHERE boarder_id=? AND status='active'",[$id]),'Move-out ends the assignment without refund confirmation');
 moveCheck(dbOne($pdo,'SELECT amount FROM payments WHERE id=?',[$bill['id']])['amount']==='300.00','Departure bill covers the retained payment');
 moveCheck(dbOne($pdo,'SELECT refunded_amount FROM payment_transactions WHERE payment_id=?',[$bill['id']])['refunded_amount']==='0.00','Move-out preserves the original receipt');
 deleteSettledBoarder($pdo,$id);

} finally {
 if($id) {dbRun($pdo,'DELETE t FROM payment_transactions t JOIN payments p ON p.id=t.payment_id WHERE p.boarder_id=?',[$id]);dbRun($pdo,'DELETE FROM payments WHERE boarder_id=?',[$id]);dbRun($pdo,'DELETE FROM room_assignments WHERE boarder_id=?',[$id]);dbRun($pdo,'DELETE FROM boarders WHERE id=?',[$id]);}
 if($room) dbRun($pdo,'DELETE FROM rooms WHERE id=?',[$room]);
 if($user) {dbRun($pdo,'DELETE FROM audit_logs WHERE user_id=?',[$user]);dbRun($pdo,'DELETE FROM users WHERE id=?',[$user]);}
 if(session_status()!==PHP_SESSION_ACTIVE)session_start(); session_destroy();
}

ob_end_flush();
