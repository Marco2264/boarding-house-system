<?php
require_once __DIR__.'/app.php';

function bookingApplicantMatches(PDO $pdo,array $booking): array {
    return dbAll($pdo,"SELECT b.id,b.full_name FROM boarders b WHERE b.deleted_at IS NULL AND b.full_name=?
        AND ((?<>'' AND b.contact_number=?) OR (?<>'' AND b.email=?) OR (?<>'' AND b.birthday=NULLIF(?,'')))
        ORDER BY b.id",[$booking['full_name'],$booking['contact_number'] ?? '',$booking['contact_number'] ?? '',$booking['email'] ?? '',$booking['email'] ?? '',$booking['birthday'] ?? '',$booking['birthday'] ?? '']);
}

function rejectBooking(PDO $pdo,int $bookingId): void {
    $booking=dbOne($pdo,'SELECT room_id FROM bookings WHERE id=?',[$bookingId]);
    if (!$booking) throw new RuntimeException('Booking not found.');
    transaction($pdo,function() use($pdo,$bookingId,$booking) {
        lockRooms($pdo,[(int)$booking['room_id']]);
        $fresh=dbOne($pdo,'SELECT * FROM bookings WHERE id=? FOR UPDATE',[$bookingId]);
        if (!$fresh || !in_array($fresh['status'],['pending','approved'],true)) throw new RuntimeException('This booking has already been processed.');
        dbRun($pdo,"UPDATE bookings SET status='rejected',reviewed_by=?,reviewed_at=NOW() WHERE id=?",[currentUser()['id'],$bookingId]);
        audit($pdo,'booking',$bookingId,'rejected',['from'=>$fresh['status'],'to'=>'rejected']);
    });
}

function acceptBooking(PDO $pdo,int $bookingId,array $additionalIds=[],int $applicantId=0): array {
    $booking=dbOne($pdo,'SELECT * FROM bookings WHERE id=?',[$bookingId]);
    if (!$booking) throw new RuntimeException('Booking not found.');
    if (!in_array($booking['status'],['pending','approved'],true)) throw new RuntimeException('This booking has already been processed.');
    $matches=bookingApplicantMatches($pdo,$booking);
    if (!$applicantId && count($matches)===1) $applicantId=(int)$matches[0]['id'];
    if (!$applicantId && count($matches)>1) throw new RuntimeException('More than one profile matches this applicant. Choose the correct applicant profile.');
    if ($applicantId && !in_array($applicantId,array_map('intval',array_column($matches,'id')),true)) throw new RuntimeException('The selected profile does not match the booking applicant.');
    if (!$applicantId && !((currentUser()['role'] ?? '') === 'admin')) {
        throw new RuntimeException('An administrator must accept bookings that create a boarder profile.');
    }
    $additional=[];
    foreach($additionalIds as $value) {
        $id=validId($value);
        if (!$id) throw new RuntimeException('Invalid additional occupant.');
        $additional[]=$id;
    }
    if (count($additional)!==max(0,(int)$booking['number_of_occupants']-1)) throw new RuntimeException('Choose one boarder profile for each additional reserved occupant.');
    $existing=array_merge($applicantId ? [$applicantId] : [],$additional);
    if (count($existing)!==count(array_unique($existing))) throw new RuntimeException('Each occupant must be a different boarder.');
    $assigned=[];
    transaction($pdo,function() use($pdo,$bookingId,$booking,$applicantId,$additional,$existing,&$assigned) {
        lockBoarders($pdo,$existing);
        lockRooms($pdo,[(int)$booking['room_id']]);
        $fresh=dbOne($pdo,'SELECT * FROM bookings WHERE id=? FOR UPDATE',[$bookingId]);
        if (!$fresh || !in_array($fresh['status'],['pending','approved'],true)) throw new RuntimeException('This booking has already been processed.');
        if ((int)$fresh['room_id']!==(int)$booking['room_id'] || (int)$fresh['number_of_occupants']!==(int)$booking['number_of_occupants']) throw new RuntimeException('This booking changed. Refresh it before accepting.');
        $count=(int)$fresh['number_of_occupants'];
        $available=availableSpaces($pdo,(int)$fresh['room_id'])+($fresh['status']==='approved' ? $count : 0);
        if ($available<$count) throw new RuntimeException('The requested room no longer has enough spaces. No profiles or assignments were changed.');
        $rent=roomMonthlyRent($pdo,(int)$fresh['room_id']);
        $date=date('Y-m-d');
        foreach($existing as $id) {
            if (dbOne($pdo,"SELECT id FROM room_assignments WHERE boarder_id=? AND status='active'",[$id])) throw new RuntimeException('An occupant already has a room. Manage their room transfer before accepting this booking.');
            $last=dbOne($pdo,'SELECT COALESCE(move_out_date,assigned_at) AS last_date FROM room_assignments WHERE boarder_id=? ORDER BY id DESC LIMIT 1',[$id]);
            if ($last && $date<$last['last_date']) throw new RuntimeException('The acceptance date conflicts with an occupant’s room history.');
        }
        $primary=$applicantId;
        if (!$primary) {
            $fields=['full_name','first_name','middle_initial','last_name','birthday','contact_number','email','boarder_type','occupation','occupation_uri','parents_name','province_code','province_name','city_code','city_name','barangay_code','barangay_name','address_line','father_first_name','father_middle_initial','father_last_name','mother_first_name','mother_middle_initial','mother_last_name','father_contact_number','mother_contact_number'];
            $values=[];
            foreach($fields as $field) $values[]=$field==='boarder_type' ? ($fresh[$field] ?: 'student') : ($fresh[$field] ?? null);
            $fields[]='permanent_address'; $values[]=$fresh['address'] ?? '';
            $fields[]='age'; $values[]=!empty($fresh['birthday']) ? (int)(new DateTimeImmutable($fresh['birthday']))->diff(new DateTimeImmutable('today'))->y : null;
            dbRun($pdo,'INSERT INTO boarders ('.implode(',',$fields).') VALUES ('.implode(',',array_fill(0,count($fields),'?')).')',$values);
            $primary=(int)$pdo->lastInsertId();
            audit($pdo,'boarder',$primary,'created',['booking_id'=>$bookingId]);
        }
        $assigned=array_merge([$primary],$additional);
        // A completed booking no longer reserves spaces; its assignments now occupy them.
        dbRun($pdo,"UPDATE bookings SET status='checked_in',reviewed_by=?,reviewed_at=NOW() WHERE id=?",[currentUser()['id'],$bookingId]);
        foreach($assigned as $boarder) {
            startBoarderBillingStay($pdo,$boarder,$date);
            dbRun($pdo,"INSERT INTO room_assignments(room_id,boarder_id,assigned_at,monthly_rent,status) VALUES (?,?,?,?,'active')",[$fresh['room_id'],$boarder,$date,decimalMoney($rent)]);
            audit($pdo,'assignment',(int)$pdo->lastInsertId(),'booking_checkin',['booking_id'=>$bookingId,'boarder_id'=>$boarder,'room_id'=>(int)$fresh['room_id']]);
        }
        audit($pdo,'booking',$bookingId,'accepted',['from'=>$fresh['status'],'to'=>'checked_in','boarder_ids'=>$assigned,'room_id'=>(int)$fresh['room_id']]);
    });
    return $assigned;
}
