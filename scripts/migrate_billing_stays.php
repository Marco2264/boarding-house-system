<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/database.php';
foreach(['boarders','payments'] as $table) {
    if(!$pdo->query("SHOW COLUMNS FROM $table LIKE 'billing_stay'")->fetch())$pdo->exec("ALTER TABLE $table ADD billing_stay INT UNSIGNED NOT NULL DEFAULT 0");
}
$indexes=$pdo->query('SHOW INDEX FROM payments')->fetchAll();
foreach(['uq_boarder_month'=>['payment_month','billing_stay'],'uq_boarder_cycle'=>['billing_cycle_start','billing_stay']] as $name=>$fields) {
    $columns=[];foreach($indexes as $index)if($index['Key_name']===$name)$columns[]=$index['Column_name'];
    if(!in_array('billing_stay',$columns,true))$pdo->exec('ALTER TABLE payments '.($columns ? "DROP INDEX $name, " : '')."ADD UNIQUE KEY $name (boarder_id,".implode(',',$fields).')');
}
// Repair the reported legacy case: a returned resident has only closed bills.
// Paid/open bills are never rewritten and the former receipts remain untouched.
$pdo->exec("UPDATE boarders b JOIN room_assignments a ON a.boarder_id=b.id AND a.status='active'
    SET b.billing_start_date=a.assigned_at,b.billing_stay=b.billing_stay+1
    WHERE b.deleted_at IS NULL AND b.billing_stay=0
    AND EXISTS(SELECT 1 FROM payments p WHERE p.boarder_id=b.id AND p.settled_on IS NOT NULL AND p.settled_on<=a.assigned_at)
    AND NOT EXISTS(SELECT 1 FROM payments p WHERE p.boarder_id=b.id AND p.settled_on IS NULL)");
echo "Separate billing stays ready. Historical payments and refunds preserved.\n";
