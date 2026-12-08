<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../includes/notifications.php';ob_start();
$tag=bin2hex(random_bytes(5));$users=[];$room=$boarder=$booking=$invoice=0;
function notificationCheck(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
try{
 foreach(['admin','staff'] as $role){dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused',?,'active')",['Notification test '.$role,'notify_'.$tag.'_'.$role,$role]);$users[]=(int)$pdo->lastInsertId();}
 $_SESSION['user']=['id'=>$users[0]];
 dbRun($pdo,'INSERT INTO rooms(room_name,capacity,monthly_price) VALUES (?,2,700)',['Notify '.$tag]);$room=(int)$pdo->lastInsertId();
 dbRun($pdo,"INSERT INTO boarders(full_name,permanent_address,boarder_type) VALUES (?,'Test','student')",['Notify '.$tag]);$boarder=(int)$pdo->lastInsertId();
 dbRun($pdo,"INSERT INTO bookings(full_name,room_id,number_of_occupants,intended_move_in_date,status) VALUES (?,?,1,?,'pending')",['Booker '.$tag,$room,date('Y-m-d')]);$booking=(int)$pdo->lastInsertId();
 dbRun($pdo,"INSERT INTO payments(boarder_id,room_id,payment_month,billing_cycle_start,amount,due_date,extension_until,status,recorded_by) VALUES (?,?,'1000-01-31','1000-01-01',700,'1000-01-31','1000-02-14','unpaid',?)",[$boarder,$room,$users[0]]);$invoice=(int)$pdo->lastInsertId();
 dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by) VALUES (?,100,150,50,600,?,?)',[$invoice,date('Y-m-d'),$users[0]]);$receipt=(int)$pdo->lastInsertId();
 $feed=notificationFeed($pdo,$users[0]);$items=array_column($feed['items'],null,'key');
 notificationCheck(isset($items['booking:'.$booking]) && str_contains($items['booking:'.$booking]['url'],'bookings/view.php'),'Pending bookers appear with the correct booking link');
 notificationCheck(isset($items['due:'.$invoice.':overdue']) && str_contains($items['due:'.$invoice.':overdue']['text'],peso('600')),'Overdue bills show the actual remaining balance');
 notificationCheck(isset($items['payment:'.$receipt]) && str_contains($items['payment:'.$receipt]['text'],peso('100')) && !str_contains($items['payment:'.$receipt]['text'],peso('150')),'Payment notifications show applied rent without cash change');
 dbRun($pdo,'UPDATE payment_transactions SET amount=1800,amount_given=1800,change_amount=0,refunded_amount=1500 WHERE id=?',[$receipt]);
 $refunded=array_column(notificationFeed($pdo,$users[0])['items'],null,'key');
 notificationCheck(str_contains($refunded['payment:'.$receipt]['text'],peso('1800').' paid') && str_contains($refunded['payment:'.$receipt]['text'],peso('1500').' refunded') && !str_contains($refunded['payment:'.$receipt]['text'],peso('300').' paid'),'Partial refund preserves the original payment and displays the refund separately');
 dbRun($pdo,'UPDATE payment_transactions SET refunded_amount=1800 WHERE id=?',[$receipt]);
 $fullRefund=array_column(notificationFeed($pdo,$users[0])['items'],null,'key');
 notificationCheck(isset($fullRefund['payment:'.$receipt]) && str_contains($fullRefund['payment:'.$receipt]['text'],peso('1800').' refunded'),'Fully refunded transactions retain the original payment notification');
 dbRun($pdo,'UPDATE payment_transactions SET amount=100,amount_given=150,change_amount=50,refunded_amount=0 WHERE id=?',[$receipt]);
 markNotificationsRead($pdo,$users[0],['booking:'.$booking,'due:'.$invoice.':overdue','payment:'.$receipt]);
 $own=array_column(notificationFeed($pdo,$users[0])['items'],null,'key');$other=array_column(notificationFeed($pdo,$users[1])['items'],null,'key');
 notificationCheck(!$own['booking:'.$booking]['unread'] && $other['booking:'.$booking]['unread'],'Read status is personal to each user');
 audit($pdo,'assignment',1,'ended',['is_move_out'=>true,'boarder_id'=>$boarder,'name'=>'Departing '.$tag,'refund_amount'=>'1500.00']);$moveEvent=(int)$pdo->lastInsertId();
 audit($pdo,'assignment',2,'ended',['is_move_out'=>false,'boarder_id'=>$boarder,'name'=>'Transfer '.$tag]);$transferEvent=(int)$pdo->lastInsertId();
 audit($pdo,'boarder',$boarder,'deleted',['name'=>'Deleted '.$tag,'refund_amount'=>'300.00']);$deleteEvent=(int)$pdo->lastInsertId();
 $departures=array_column(notificationFeed($pdo,$users[0])['items'],null,'key');
 notificationCheck(isset($departures['departure:'.$moveEvent]) && str_contains($departures['departure:'.$moveEvent]['text'],'Departing '.$tag) && str_contains($departures['departure:'.$moveEvent]['text'],peso('1500').' refunded'),'Move-out notifications show the renter and refund');
 notificationCheck(isset($departures['departure:'.$deleteEvent]) && str_contains($departures['departure:'.$deleteEvent]['text'],'Deleted '.$tag),'Deletion notifications retain the renter name');
 notificationCheck(!isset($departures['departure:'.$transferEvent]),'Room transfers do not produce move-out notifications');
 dbRun($pdo,"INSERT INTO room_assignments(room_id,boarder_id,assigned_at,monthly_rent,status) VALUES (?,?,?,700,'ended')",[$room,$boarder,date('Y-m-d')]);$assignment=(int)$pdo->lastInsertId();
 audit($pdo,'assignment',$assignment,'assigned',['boarder_id'=>$boarder,'room_id'=>$room,'previous_room_id'=>null]);$moveIn=(int)$pdo->lastInsertId();
 audit($pdo,'assignment',$assignment,'assigned',['boarder_id'=>$boarder,'room_id'=>$room,'previous_room_id'=>$room+1]);$transfer=(int)$pdo->lastInsertId();
 audit($pdo,'boarder',$boarder,'updated',['section'=>'contact']);$profile=(int)$pdo->lastInsertId();
 $activities=array_column(notificationFeed($pdo,$users[0])['items'],null,'key');
 notificationCheck($activities['activity:'.$moveIn]['title']==='Renter moved in' && str_contains($activities['activity:'.$moveIn]['text'],'Notify '.$tag),'Move-in notifications include renter and room');
 notificationCheck($activities['activity:'.$transfer]['title']==='Renter changed rooms','Room changes have their own notification');
 notificationCheck($activities['activity:'.$profile]['title']==='Renter profile updated','Profile edits generate notifications');
 deleteNotifications($pdo,$users[0],['booking:'.$booking,'not-a-valid-key']);
 $deleted=array_column(notificationFeed($pdo,$users[0])['items'],null,'key');
 notificationCheck(!isset($deleted['booking:'.$booking]) && isset(array_column(notificationFeed($pdo,$users[1])['items'],null,'key')['booking:'.$booking]),'Individual deletion persists and affects only the current user');
 notificationCheck(dbOne($pdo,'SELECT status FROM bookings WHERE id=?',[$booking])['status']==='pending','Deleting a notification preserves the underlying booking');
 deleteNotifications($pdo,$users[0],array_column(notificationFeed($pdo,$users[0])['items'],'key'));
 notificationCheck(notificationFeed($pdo,$users[0])['items']===[] && notificationFeed($pdo,$users[0])['unread']===0,'Delete all clears the visible feed and unread count');
 dbRun($pdo,"UPDATE bookings SET status='checked_in' WHERE id=?",[$booking]);
 dbRun($pdo,'UPDATE payments SET amount=100 WHERE id=?',[$invoice]);
 dbRun($pdo,'UPDATE payment_transactions SET refunded_amount=100 WHERE id=?',[$receipt]);
 dbRun($pdo,'UPDATE payments SET amount=0 WHERE id=?',[$invoice]);
 $done=array_column(notificationFeed($pdo,$users[0])['items'],null,'key');
 notificationCheck(!isset($done['booking:'.$booking]) && !isset($done['due:'.$invoice.':overdue']) && !isset($done['payment:'.$receipt]),'Accepted bookings and settled bills disappear; dismissed payments stay hidden');
}finally{
 if($invoice){dbRun($pdo,'DELETE FROM payment_transactions WHERE payment_id=?',[$invoice]);dbRun($pdo,'DELETE FROM payments WHERE id=?',[$invoice]);}
 if($booking)dbRun($pdo,'DELETE FROM bookings WHERE id=?',[$booking]);
 if($boarder){dbRun($pdo,'DELETE FROM room_assignments WHERE boarder_id=?',[$boarder]);dbRun($pdo,'DELETE FROM boarders WHERE id=?',[$boarder]);}if($room)dbRun($pdo,'DELETE FROM rooms WHERE id=?',[$room]);
 foreach($users as $id){dbRun($pdo,'DELETE FROM audit_logs WHERE user_id=?',[$id]);dbRun($pdo,'DELETE FROM users WHERE id=?',[$id]);}
 session_destroy();
}
ob_end_flush();
