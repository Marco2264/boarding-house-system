<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
session_save_path(__DIR__);
require_once __DIR__.'/../includes/app.php';
$suffix=bin2hex(random_bytes(5));
$user=$boarder=$room=0;
function billingCheck(bool $ok,string $label): void { if (!$ok) throw new RuntimeException($label); echo "PASS: $label\n"; }
try {
    dbRun($pdo,"INSERT INTO users (name,username,password,role,status) VALUES (?,?,'unused','staff','active')",['Billing test','billing_test_'.$suffix]);
    $user=(int)$pdo->lastInsertId();
    $_SESSION['user']=['id'=>$user];
    dbRun($pdo,"INSERT INTO boarders (full_name,permanent_address,boarder_type,created_at) VALUES (?,'Test address','student','2024-01-31 10:00:00')",['Billing '.$suffix]);
    $boarder=(int)$pdo->lastInsertId();
    dbRun($pdo,'INSERT INTO rooms (room_name,capacity,monthly_price) VALUES (?,2,3000)', ['BILL-'.$suffix]);
    $room=(int)$pdo->lastInsertId();
    dbRun($pdo,"INSERT INTO room_assignments (boarder_id,room_id,assigned_at,monthly_rent,status) VALUES (?,?,'2024-01-31',3000,'active')",[$boarder,$room]);
    syncBoarderBilling($pdo,$boarder,'2024-01-31');
    $first=dbOne($pdo,'SELECT * FROM payments WHERE boarder_id=?',[$boarder]);
    billingCheck($first['due_date']==='2024-03-01' && $first['billing_cycle_start']==='2024-01-31','First due date is exactly 30 days later across leap February');
    syncBoarderBilling($pdo,$boarder,'2024-02-29');
    billingCheck(count(dbAll($pdo,'SELECT id FROM payments WHERE boarder_id=?',[$boarder]))===1,'Repeated visits before renewal create no duplicate');
    syncBoarderBilling($pdo,$boarder,'2024-03-01');
    $bills=dbAll($pdo,'SELECT * FROM payments WHERE boarder_id=? ORDER BY due_date',[$boarder]);
    billingCheck(count($bills)===2 && $bills[1]['due_date']==='2024-03-31','Two distinct 30-day bills can fall in the same calendar month');
    dbRun($pdo,"UPDATE room_assignments SET move_out_date='2024-03-15',status='ended' WHERE boarder_id=?",[$boarder]);
    dbRun($pdo,"INSERT INTO room_assignments (boarder_id,room_id,assigned_at,monthly_rent,status) VALUES (?,?,'2024-03-15',3500,'active')",[$boarder,$room]);
    syncBoarderBilling($pdo,$boarder,'2024-04-01');
    $bills=dbAll($pdo,'SELECT * FROM payments WHERE boarder_id=? ORDER BY due_date',[$boarder]);
    billingCheck(count($bills)===3 && $bills[2]['due_date']==='2024-04-30' && $bills[2]['amount']==='3500.00' && $bills[1]['amount']==='3000.00','Transfer preserves schedule and existing bills; new cycle uses updated rent');
    dbRun($pdo,"UPDATE room_assignments SET move_out_date='2024-04-15',status='ended' WHERE boarder_id=? AND status='active'",[$boarder]);
    syncBoarderBilling($pdo,$boarder,'2024-06-01');
    billingCheck(count(dbAll($pdo,'SELECT id FROM payments WHERE boarder_id=?',[$boarder]))===3,'No new billing cycles after move-out');
    billingCheck(nextBoarderBillingDate(['created_at'=>'2024-01-31 10:00:00'],'2024-03-01')==='2024-03-31','Next billing date follows registration rather than calendar months');
} finally {
    if ($boarder) {
        foreach(dbAll($pdo,'SELECT id FROM payments WHERE boarder_id=?',[$boarder]) as $invoice) dbRun($pdo,"DELETE FROM audit_logs WHERE entity_type='payment' AND entity_id=?",[$invoice['id']]);
        dbRun($pdo,'DELETE FROM payments WHERE boarder_id=?',[$boarder]);
        dbRun($pdo,'DELETE FROM room_assignments WHERE boarder_id=?',[$boarder]);
        dbRun($pdo,'DELETE FROM boarders WHERE id=?',[$boarder]);
    }
    if ($room) dbRun($pdo,'DELETE FROM rooms WHERE id=?',[$room]);
    if ($user) dbRun($pdo,'DELETE FROM users WHERE id=?',[$user]);
    if (session_status()===PHP_SESSION_ACTIVE) session_destroy();
}
