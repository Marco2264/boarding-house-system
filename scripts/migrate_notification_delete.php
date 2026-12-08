<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config/database.php';
$columns=$pdo->query('SHOW COLUMNS FROM notification_reads')->fetchAll(PDO::FETCH_COLUMN);
if(!in_array('dismissed',$columns,true))$pdo->exec('ALTER TABLE notification_reads ADD dismissed TINYINT(1) NOT NULL DEFAULT 0');
echo "Notification dismissal is ready.\n";
