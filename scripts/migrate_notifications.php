<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/database.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS notification_reads (
 user_id INT UNSIGNED NOT NULL,
 notification_key VARCHAR(100) NOT NULL,
 read_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,notification_key),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Notification read status is ready.\n";
