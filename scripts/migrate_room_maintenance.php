<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../config/database.php';
if (!$pdo->query("SHOW COLUMNS FROM rooms LIKE 'under_maintenance'")->fetch()) {
    $pdo->exec('ALTER TABLE rooms ADD under_maintenance TINYINT(1) NOT NULL DEFAULT 0');
}
echo "Room maintenance is ready.\n";
