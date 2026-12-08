<?php
if(PHP_SAPI!=='cli') exit;
require __DIR__.'/../config/database.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS history_hidden (
 user_id INT UNSIGNED NOT NULL,
 audit_log_id BIGINT UNSIGNED NOT NULL,
 hidden_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,audit_log_id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(audit_log_id) REFERENCES audit_logs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "History cleanup is ready.\n";
