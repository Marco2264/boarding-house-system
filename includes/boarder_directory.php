<?php
require_once __DIR__.'/app.php';
require_once __DIR__.'/payment_collection.php';
function boarderDirectoryRows(PDO $pdo,string $q='',?int $roomId=null,bool $longestFirst=false): array {
$rows = dbAll($pdo, "SELECT b.*, a.assigned_at, a.temporary_from_room_id, origin.room_name AS origin_name, r.room_name, r.id AS room_id,a.billed_room_id, billed.billing_type,
    stay.first_move_in, CASE WHEN a.id IS NULL THEN stay.last_move_out END AS boarded_until,
    COALESCE(billing.bills,0) AS bills, COALESCE(billing.outstanding,0) AS outstanding,
    COALESCE(billing.overdue,0) AS overdue, COALESCE(billing.partial,0) AS partial,
    billing.bill_due_date, billing.next_paid_due
    FROM boarders b 
    LEFT JOIN ".BILLING_ASSIGNMENTS_SQL." a ON a.boarder_id=b.id AND a.status='active' 
    LEFT JOIN rooms billed ON billed.id=a.billed_room_id LEFT JOIN rooms origin ON origin.id=a.temporary_from_room_id LEFT JOIN rooms r ON r.id=a.room_id 
    LEFT JOIN (SELECT boarder_id, MIN(assigned_at) AS first_move_in, MAX(move_out_date) AS last_move_out
        FROM room_assignments GROUP BY boarder_id) stay ON stay.boarder_id=b.id
    LEFT JOIN (
        SELECT p.boarder_id, SUM(p.billing_cycle_start IS NULL OR p.billing_cycle_start<=?) AS bills,
            SUM(GREATEST(p.amount-COALESCE(t.paid,0),0)) AS outstanding,
            SUM(p.amount>COALESCE(t.paid,0) AND COALESCE(p.extension_until,p.due_date)<?) AS overdue,
            SUM((p.billing_cycle_start IS NULL OR p.billing_cycle_start<=?) AND COALESCE(t.paid,0)>0 AND COALESCE(t.paid,0)<p.amount) AS partial,
            MIN(CASE WHEN p.amount>COALESCE(t.paid,0) THEN p.due_date END) AS bill_due_date,
            MAX(CASE WHEN p.billing_cycle_start IS NOT NULL AND COALESCE(t.paid,0)>=p.amount THEN DATE_ADD(p.payment_month, INTERVAL 30 DAY) END) AS next_paid_due
        FROM payments p JOIN boarders scope ON scope.id=p.boarder_id AND scope.billing_stay=p.billing_stay
        LEFT JOIN (SELECT payment_id,SUM(amount-refunded_amount) AS paid FROM payment_transactions WHERE voided_at IS NULL GROUP BY payment_id) t ON t.payment_id=p.id
        WHERE p.settled_on IS NULL AND (? IS NOT NULL OR NOT EXISTS (
            SELECT 1 FROM ".BILLING_ASSIGNMENTS_SQL." active JOIN rooms shared ON shared.id=active.billed_room_id AND shared.billing_type='per_room'
            WHERE active.boarder_id=p.boarder_id AND active.billed_room_id=p.room_id AND active.status='active'
        )) GROUP BY p.boarder_id
    ) billing ON billing.boarder_id=b.id
    WHERE b.deleted_at IS NULL AND b.full_name LIKE ? AND (? IS NULL OR a.room_id=?)
    ORDER BY CASE WHEN ?=1 THEN DATEDIFF(CASE WHEN a.id IS NULL THEN COALESCE(stay.last_move_out,CURDATE()) ELSE CURDATE() END, stay.first_move_in) END DESC, b.full_name,b.id", [date('Y-m-d'),date('Y-m-d'),date('Y-m-d'),$roomId, '%' . $q . '%',$roomId,$roomId,(int)$longestFirst]);
    $departed = array_filter($rows, static fn($row) => $row['boarded_until'] !== null);
    $unpaid = array_column(departedTenantBills($pdo, array_column($departed,'id')), 'boarder_id','boarder_id');
    foreach ($rows as &$row) $row['has_departure_balance'] = isset($unpaid[$row['id']]);
    return $rows;
}
