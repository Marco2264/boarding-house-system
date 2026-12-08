<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../config/database.php';
if (!$pdo->query("SHOW COLUMNS FROM rooms LIKE 'billing_type'")->fetch()) {
    $pdo->exec("ALTER TABLE rooms ADD billing_type ENUM('per_occupant','per_room') NOT NULL DEFAULT 'per_occupant'");
}
echo "Room billing types ready.\n";
