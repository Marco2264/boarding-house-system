<?php
// Run from the command line; never expose database upgrades through a web request.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
$column = $pdo->query("SHOW COLUMNS FROM rooms LIKE 'is_published'")->fetch();
if (!$column) $pdo->exec('ALTER TABLE rooms ADD is_published TINYINT(1) NOT NULL DEFAULT 0');
$pdo->exec("CREATE TABLE IF NOT EXISTS room_images (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 room_id INT UNSIGNED NOT NULL,
 filename VARCHAR(80) NOT NULL UNIQUE,
 mime_type VARCHAR(30) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
 INDEX idx_room_images_room (room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Room photo and publication schema is ready.\n";
