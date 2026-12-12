<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../includes/booking_acceptance.php';
$suffix=bin2hex(random_bytes(5)); $user=0; $rooms=[]; $bookings=[]; $people=[]; $messages=[];
function acceptanceCheck(bool $ok,string $label): void { global $messages; if(!$ok) throw new RuntimeException($label); $messages[]='PASS: '.$label; }
function acceptanceMustFail(callable $work,string $label): void { try { $work(); } catch(RuntimeException $error) { acceptanceCheck(true,$label); return; } throw new RuntimeException($label); }
function renderBookingReview(PDO $pdo,int $booking): string {
    $_GET=['id'=>$booking]; $_SERVER['REQUEST_METHOD']='GET'; $_SERVER['SCRIPT_NAME']=APP_BASE.'/bookings/view.php';
    ob_start(); require __DIR__.'/../bookings/view.php'; return ob_get_clean();
}
function renderBookingList(PDO $pdo): string {
    $_GET=[]; $_SERVER['REQUEST_METHOD']='GET'; $_SERVER['SCRIPT_NAME']=APP_BASE.'/bookings/index.php';
    ob_start(); require __DIR__.'/../bookings/index.php'; return ob_get_clean();
}
try {
    dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused','admin','active')",['Booking acceptance test','accept_'.$suffix]);
    $user=(int)$pdo->lastInsertId(); $_SESSION['user']=['id'=>$user,'role'=>'admin'];
    foreach([350,900,600] as $index=>$price) {
        dbRun($pdo,'INSERT INTO rooms(room_name,capacity,monthly_price) VALUES (?,2,?)',['Accept '.$suffix.' '.$index,$price]); $rooms[]=(int)$pdo->lastInsertId();
    }
    $makeBooking=function(string $name,int $room,int $count=1,string $status='pending') use($pdo,$suffix,&$bookings): int {
        dbRun($pdo,'INSERT INTO bookings(full_name,first_name,last_name,birthday,contact_number,email,address,boarder_type,room_id,number_of_occupants,intended_move_in_date,status) VALUES (?,?,?, ?,?,?,?, ?,?,?,?,?)',[$name,'Test','Applicant','2000-01-01','09123456789',$suffix.'@example.test','Test address','student',$room,$count,date('Y-m-d'),$status]);
        $id=(int)$pdo->lastInsertId(); $bookings[]=$id; return $id;
    };
    $single=$makeBooking('Applicant '.$suffix,$rooms[0]);
    $_SESSION['user']['role']='staff';
    acceptanceMustFail(fn()=>acceptBooking($pdo,$single),'Staff cannot accept a booking that creates a renter');
    acceptanceCheck(dbOne($pdo,'SELECT status FROM bookings WHERE id=?',[$single])['status']==='pending','Blocked booking remains pending');
    $_SESSION['user']['role']='admin';
    dbRun($pdo,'UPDATE bookings SET intended_move_in_date=? WHERE id=?',[date('Y-m-d',strtotime('-4 days')),$single]);
    $assigned=acceptBooking($pdo,$single); $people=array_merge($people,$assigned);
    $assignment=dbOne($pdo,"SELECT * FROM room_assignments WHERE boarder_id=? AND status='active'",[$assigned[0]]);
    acceptanceCheck((int)$assignment['room_id']===$rooms[0] && $assignment['monthly_rent']==='350.00','Acceptance assigns the exact booked room and its rent');
    $profile=dbOne($pdo,'SELECT * FROM boarders WHERE id=?',[$assigned[0]]);
    acceptanceCheck($profile['permanent_address']==='Test address' && $profile['email']===$suffix.'@example.test','Applicant profile is created from the reservation details');
    acceptanceCheck($assignment['assigned_at']===date('Y-m-d') && $profile['billing_start_date']===date('Y-m-d'),'Assignment and billing start on acceptance');
    acceptanceCheck(nextBoarderBillingDate($profile)===date('Y-m-d',strtotime('+30 days')),'First due date is 30 days after acceptance');
    $usage=roomUsage($pdo,$rooms[0]);
    acceptanceCheck($usage['occupied']===1 && $usage['reserved']===0,'Accepted booking occupies one space without double reservation');
    acceptanceMustFail(fn()=>acceptBooking($pdo,$single),'Repeated acceptance is rejected');
    acceptanceCheck(count(dbAll($pdo,'SELECT id FROM boarders WHERE full_name=?',['Applicant '.$suffix]))===1,'Repeated acceptance does not create duplicate profiles');
    dbRun($pdo,"INSERT INTO boarders(full_name,permanent_address,boarder_type,birthday,contact_number) VALUES (?,'Existing address','student','2000-01-01','09123456789')",['Existing '.$suffix]);
    $existing=(int)$pdo->lastInsertId(); $people[]=$existing;
    $reuse=$makeBooking('Existing '.$suffix,$rooms[1]);
    acceptanceCheck(acceptBooking($pdo,$reuse)===[$existing],'Matching unassigned applicant profile is reused');
    dbRun($pdo,"INSERT INTO boarders(full_name,permanent_address,boarder_type) VALUES (?,'Test address','student')",['Extra '.$suffix]);
    $extra=(int)$pdo->lastInsertId(); $people[]=$extra;
    $group=$makeBooking('Group '.$suffix,$rooms[2],2,'approved');
    acceptanceMustFail(fn()=>acceptBooking($pdo,$group),'Group acceptance requires all additional occupants');
    acceptanceCheck(!dbOne($pdo,'SELECT id FROM boarders WHERE full_name=?',['Group '.$suffix]),'Incomplete group leaves no partial profile');
    $groupIds=acceptBooking($pdo,$group,[$extra]); $people=array_unique(array_merge($people,$groupIds));
    $usage=roomUsage($pdo,$rooms[2]);
    acceptanceCheck($usage['occupied']===2 && $usage['reserved']===0,'Existing approved group converts its reservation into exact-room assignments');
    $full=$makeBooking('Full '.$suffix,$rooms[2]);
    acceptanceMustFail(fn()=>acceptBooking($pdo,$full),'Full room cannot be overbooked');
    acceptanceCheck(!dbOne($pdo,'SELECT id FROM boarders WHERE full_name=?',['Full '.$suffix]),'Capacity failure does not create an orphan profile');
    $activeDuplicate=$makeBooking('Existing '.$suffix,$rooms[0]);
    acceptanceMustFail(fn()=>acceptBooking($pdo,$activeDuplicate),'Already assigned applicant cannot receive a second room');
    rejectBooking($pdo,$full);
    acceptanceCheck(dbOne($pdo,'SELECT status FROM bookings WHERE id=?',[$full])['status']==='rejected','Reject action updates a pending booking');
    $reserved=$makeBooking('Reject '.$suffix,$rooms[1],1,'approved');
    $beforeReject=availableSpaces($pdo,$rooms[1]);
    rejectBooking($pdo,$reserved);
    acceptanceCheck(availableSpaces($pdo,$rooms[1])===$beforeReject+1,'Rejecting an approved booking releases its reserved space');
    acceptanceMustFail(fn()=>rejectBooking($pdo,$single),'Accepted assignments cannot be rejected by a stale menu');
    foreach([$single,$reuse,$group] as $bookingId) acceptanceCheck(dbOne($pdo,'SELECT status FROM bookings WHERE id=?',[$bookingId])['status']==='checked_in','Accepted booking has completed assignment status');
    $review=renderBookingReview($pdo,$single);
    acceptanceCheck(str_contains($review,'Assigned boarders') && str_contains($review,'../boarders/view.php?id='.$assigned[0]),'Accepted review links directly to its assigned boarder');
    $list=renderBookingList($pdo);
    acceptanceCheck(str_contains($list,'data-booking-decision') && str_contains($list,'value="accept"') && str_contains($list,'value="reject"') && str_contains($list,'>Reject</button>'),'Booking table renders direct accept and reject actions');
    acceptanceCheck(str_contains($list,'data-booking-filters') && !str_contains($list,'<th>Status</th>') && !str_contains($list,'<th>Occupants</th>') && !str_contains($list,'name="status"'),'Booking list renders live search without status, occupants, or filter dropdown');
} finally {
    // Include any newly created fixture profiles even when an assertion fails.
    $fixtureNames=['Applicant '.$suffix,'Existing '.$suffix,'Extra '.$suffix,'Group '.$suffix,'Full '.$suffix];
    foreach($fixtureNames as $name) foreach(dbAll($pdo,'SELECT id FROM boarders WHERE full_name=?',[$name]) as $row) $people[]=(int)$row['id'];
    foreach(array_unique($people) as $id) { dbRun($pdo,'DELETE FROM room_assignments WHERE boarder_id=?',[$id]); dbRun($pdo,'DELETE FROM boarders WHERE id=?',[$id]); }
    foreach($bookings as $id) dbRun($pdo,'DELETE FROM bookings WHERE id=?',[$id]);
    foreach($rooms as $id) dbRun($pdo,'DELETE FROM rooms WHERE id=?',[$id]);
    if($user) { dbRun($pdo,'DELETE FROM audit_logs WHERE user_id=?',[$user]); dbRun($pdo,'DELETE FROM users WHERE id=?',[$user]); }
    session_destroy();
}
echo implode(PHP_EOL,$messages),PHP_EOL;
