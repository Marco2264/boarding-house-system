<?php
require_once __DIR__.'/../includes/notifications.php';
require_once __DIR__.'/../includes/dashboard_data.php';
requireLogin();
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
try {
    if($_SERVER['REQUEST_METHOD']==='POST') {
        postGuard();$keys=$_POST['keys'] ?? [];
        if(!is_array($keys))throw new RuntimeException('Invalid notifications.');
        $action=inputText('action') ?: 'read';
        if($action==='delete')deleteNotifications($pdo,(int)currentUser()['id'],$keys);
        elseif($action==='read')markNotificationsRead($pdo,(int)currentUser()['id'],$keys);
        else throw new RuntimeException('Invalid notification action.');
    } else {
        syncAllBilling($pdo);
    }
    $userId = (int)currentUser()['id'];
    $bookingPing = userCan('manage_bookings') && (bool)dbOne($pdo, "SELECT b.id FROM bookings b
        WHERE b.status='pending' AND NOT EXISTS (SELECT 1 FROM notification_reads n
            WHERE n.user_id=? AND n.notification_key=CONCAT('booking-view:',b.id)) LIMIT 1", [$userId]);
    $billingPing = false;
    if (userCan('collect_payments')) {
        $today = date('Y-m-d');
        [, $summary] = dashboardDueItems($pdo, '1000-01-01', $today, $today, 1);
        $billingPing = (int)$summary['pending_count'] > 0;
    }
    echo json_encode(['success'=>true,'sidebarPings'=>['bookings'=>$bookingPing,'billings'=>$billingPing]]+notificationFeed($pdo,$userId),JSON_UNESCAPED_UNICODE);
}catch(Throwable $error){http_response_code(422);echo json_encode(['success'=>false,'error'=>friendlyError($error)]);}
