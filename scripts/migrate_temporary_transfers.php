<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../config/database.php';
if (!$pdo->query("SHOW COLUMNS FROM room_assignments LIKE 'temporary_from_room_id'")->fetch()) {
    $pdo->exec('ALTER TABLE room_assignments ADD temporary_from_room_id INT UNSIGNED NULL');
}
