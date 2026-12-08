<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../config/database.php';
if (!$pdo->query("SHOW COLUMNS FROM rooms LIKE 'deleted_at'")->fetch()) {
    $pdo->exec('ALTER TABLE rooms ADD deleted_at DATETIME NULL');
}
echo "Room deletion archive ready.\n";
