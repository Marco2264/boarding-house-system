<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/database.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS system_settings (
 id TINYINT UNSIGNED PRIMARY KEY,
 system_name VARCHAR(100) NOT NULL,
 logo_filename VARCHAR(50) NULL,
 banner_filename VARCHAR(50) NULL,
 updated_by INT UNSIGNED NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("INSERT IGNORE INTO system_settings(id,system_name) VALUES (1,'Mardia Dorm Nadja')");
echo "System configuration is ready.\n";
