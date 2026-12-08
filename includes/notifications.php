<?php
require_once __DIR__.'/app.php';
function notificationFeed(PDO $pdo,int $userId): array {
    $items=[];$today=date('Y-m-d');$soon=date('Y-m-d',strtotime('+7 days'));$since=date('Y-m-d',strtotime('-30 days'));
    $bookings=dbAll($pdo,"SELECT b.id,b.full_name,b.created_at,r.room_name FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.status='pending' ORDER BY b.created_at DESC,b.id DESC LIMIT 10");
    foreach($bookings as $b)$items[]=['key'=>'booking:'.$b['id'],'type'=>'booking','title'=>'New booking request','text'=>$b['full_name'].' · '.$b['room_name'],'date'=>date('M j, g:i A',strtotime($b['created_at'])),'url'=>APP_BASE.'/bookings/view.php?id='.$b['id']];
    $bills=dbAll($pdo,"SELECT p.id,p.boarder_id,p.due_date,p.amount,b.full_name,COALESCE(t.paid,0) AS paid
        FROM payments p JOIN boarders b ON b.id=p.boarder_id
        LEFT JOIN (SELECT payment_id,SUM(amount-refunded_amount) AS paid FROM payment_transactions WHERE voided_at IS NULL GROUP BY payment_id) t ON t.payment_id=p.id
        WHERE b.deleted_at IS NULL AND p.billing_stay=b.billing_stay AND p.settled_on IS NULL AND p.amount>COALESCE(t.paid,0) AND p.due_date<=?
        ORDER BY p.due_date,p.id LIMIT 10",[$soon]);
    foreach($bills as $p) {
        $phase=$p['due_date']<$today ? 'overdue' : ($p['due_date']===$today ? 'today' : 'upcoming');
        $remaining=moneyCents((string)$p['amount'])-moneyCents((string)$p['paid']);
        $items[]=['key'=>'due:'.$p['id'].':'.$phase,'type'=>'due','title'=>$phase==='overdue' ? 'Overdue bill' : ($phase==='today' ? 'Bill due today' : 'Upcoming due date'),'text'=>$p['full_name'].' · '.peso(decimalMoney($remaining)).' remaining','date'=>'Due '.date('M j, Y',strtotime($p['due_date'])),'url'=>APP_BASE.'/payments/index.php?boarder_id='.$p['boarder_id'].'&invoice_id='.$p['id']];
    }
    $payments=dbAll($pdo,"SELECT t.id,t.amount,t.refunded_amount,t.paid_on,p.boarder_id,p.due_date,b.full_name
        FROM payment_transactions t JOIN payments p ON p.id=t.payment_id JOIN boarders b ON b.id=p.boarder_id
        WHERE t.voided_at IS NULL AND t.amount>0 AND t.paid_on>=? AND b.deleted_at IS NULL
        ORDER BY t.id DESC LIMIT 10",[$since]);
    foreach($payments as $p)$items[]=['key'=>'payment:'.$p['id'],'type'=>'payment','title'=>'Payment received','text'=>$p['full_name'].' · '.peso($p['amount']).' paid'.(moneyCents((string)$p['refunded_amount'])>0 ? ' · '.peso($p['refunded_amount']).' refunded' : ''),'date'=>date('M j, Y',strtotime($p['paid_on'])).' · Bill due '.date('M j',strtotime($p['due_date'])),'url'=>APP_BASE.'/payments/index.php?boarder_id='.$p['boarder_id'].'&tab=history'];
    $departures=dbAll($pdo,"SELECT id,entity_type,entity_id,action,details,created_at FROM audit_logs WHERE created_at>=? AND ((entity_type='boarder' AND action='deleted') OR (entity_type='assignment' AND action='ended')) ORDER BY id DESC LIMIT 30",[$since]);
    $departureCount=0;
    foreach($departures as $event) {
        $detail=json_decode($event['details'] ?? '',true);if(!is_array($detail))continue;
        $deleted=$event['entity_type']==='boarder';
        if(!$deleted && empty($detail['is_move_out']))continue;
        $name=is_string($detail['name'] ?? null) ? $detail['name'] : 'Boarder';
        $refund=is_string($detail['refund_amount'] ?? null) ? moneyCents($detail['refund_amount']) : 0;
        $items[]=['key'=>'departure:'.$event['id'],'type'=>'departure','title'=>$deleted ? 'Boarder deleted' : 'Boarder moved out','text'=>$name.($refund>0 ? ' · '.peso(decimalMoney($refund)).' refunded' : ''),'date'=>date('M j, g:i A',strtotime($event['created_at'])),'url'=>$deleted ? APP_BASE.'/boarders/index.php' : APP_BASE.'/boarders/view.php?id='.(int)($detail['boarder_id'] ?? 0)];
        if(++$departureCount>=10)break;
    }
    $activity=dbAll($pdo,"SELECT l.id,l.entity_type,l.entity_id,l.action,l.details,l.created_at,b.full_name,b.deleted_at,COALESCE(a.boarder_id,p.boarder_id) AS boarder_id,a.room_id,r.room_name
        FROM audit_logs l
        LEFT JOIN room_assignments a ON l.entity_type='assignment' AND a.id=l.entity_id
        LEFT JOIN payments p ON l.entity_type='payment' AND p.id=l.entity_id
        LEFT JOIN boarders b ON b.id=CASE WHEN l.entity_type='boarder' THEN l.entity_id WHEN l.entity_type='payment' THEN p.boarder_id ELSE a.boarder_id END
        LEFT JOIN rooms r ON r.id=a.room_id
        WHERE l.created_at>=? AND ((l.entity_type='boarder' AND l.action IN ('created','updated')) OR (l.entity_type='assignment' AND l.action IN ('assigned','booking_checkin')) OR (l.entity_type='payment' AND l.action IN ('charge_updated','receipt_voided')))
        ORDER BY l.id DESC LIMIT 10",[$since]);
    foreach($activity as $event) {
        $detail=json_decode($event['details'] ?? '',true) ?: [];
        // Booking check-in has its own move-in event, so avoid a duplicate profile notice.
        if($event['action']==='created' && isset($detail['booking_id']))continue;
        $id=$event['entity_type']==='boarder' ? (int)$event['entity_id'] : (int)($event['boarder_id'] ?? 0);
        $title=match($event['action']) {
            'created'=>'Boarder created','updated'=>'Boarder profile updated','booking_checkin'=>'Boarder moved in',
            'charge_updated'=>'Boarder bill updated','receipt_voided'=>'Boarder payment cancelled',
            default=>empty($detail['previous_room_id']) ? 'Boarder moved in' : ((int)$detail['previous_room_id']===(int)$event['room_id'] ? 'Room assignment updated' : 'Boarder changed rooms'),
        };
        $text=$event['full_name'] ?? 'Boarder';
        if($event['room_name'])$text.=' · '.$event['room_name'];
        $items[]=['key'=>'activity:'.$event['id'],'type'=>'activity','title'=>$title,'text'=>$text,'date'=>date('M j, g:i A',strtotime($event['created_at'])),'url'=>$id && !$event['deleted_at'] ? APP_BASE.'/boarders/view.php?id='.$id : APP_BASE.'/boarders/index.php'];
    }
    if($items) {
        $keys=array_column($items,'key');
        $states=dbAll($pdo,'SELECT notification_key,dismissed FROM notification_reads WHERE user_id=? AND notification_key IN ('.implode(',',array_fill(0,count($keys),'?')).')',array_merge([$userId],$keys));
        $hidden=array_fill_keys(array_column(array_filter($states,static fn($row)=>(bool)$row['dismissed']),'notification_key'),true);
        $items=array_values(array_filter($items,static fn($item)=>!isset($hidden[$item['key']])));
        $read=array_fill_keys(array_column($states,'notification_key'),true);
        foreach($items as &$item)$item['unread']=!isset($read[$item['key']]);unset($item);
    }
    return ['items'=>$items,'unread'=>count(array_filter($items,static fn($item)=>$item['unread']))];
}
function deleteNotifications(PDO $pdo,int $userId,array $keys): void {
    if(count($keys)>100)throw new RuntimeException('Too many notifications selected.');
    $allowed=array_column(notificationFeed($pdo,$userId)['items'],'key');
    $accepted=[];
    foreach($keys as $key)if(is_string($key) && in_array($key,$allowed,true))$accepted[$key]=true;
    transaction($pdo,function()use($pdo,$userId,$accepted){foreach(array_keys($accepted) as $key)dbRun($pdo,'INSERT INTO notification_reads(user_id,notification_key,dismissed) VALUES (?,?,1) ON DUPLICATE KEY UPDATE dismissed=1',[$userId,$key]);});
}
function markNotificationsRead(PDO $pdo,int $userId,array $keys): void {
    if(count($keys)>100)throw new RuntimeException('Too many notifications selected.');
    $allowed=array_column(notificationFeed($pdo,$userId)['items'],'key');
    $accepted=[];
    foreach($keys as $key) {
        if(!is_string($key) || !in_array($key,$allowed,true))continue;
        $accepted[$key]=true;
    }
    transaction($pdo,function()use($pdo,$userId,$accepted){foreach(array_keys($accepted) as $key)dbRun($pdo,'INSERT INTO notification_reads(user_id,notification_key) VALUES (?,?) ON DUPLICATE KEY UPDATE notification_key=VALUES(notification_key)',[$userId,$key]);});
}
