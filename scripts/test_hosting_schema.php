<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config/database.php';
$temporary='hosting_check_'.bin2hex(random_bytes(6));
try {
    $pdo->exec("CREATE DATABASE `$temporary` CHARACTER SET utf8mb4");
    $pdo->exec("USE `$temporary`");
    $pdo->exec(file_get_contents(__DIR__.'/../database.sql'));
    $count=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchColumn();
    if($count!==14)throw new RuntimeException('Unexpected fresh table count');
    // Resolve the same view columns used by the logs and room billing pages.
    $pdo->query('SELECT action_label, description FROM activity_logs LIMIT 0');
    $pdo->query('SELECT billed_room_id, billed_rent FROM billing_assignments LIMIT 0');
    if((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()!==0)throw new RuntimeException('Fresh schema includes accounts');
    if(!$pdo->query('SELECT system_name FROM system_settings WHERE id=1')->fetchColumn())throw new RuntimeException('Missing default settings');
    $foreignKeys=(int)$pdo->query('SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()')->fetchColumn();
    if($foreignKeys!==16)throw new RuntimeException('Missing foreign keys');
    echo "PASS: Fresh schema imports with 14 tables, both application views, 16 foreign keys, default settings, and no default accounts.\n";
} finally {
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $pdo->exec("DROP DATABASE IF EXISTS `$temporary`");
}
