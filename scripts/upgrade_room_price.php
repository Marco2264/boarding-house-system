<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
if (!$pdo->query("SHOW COLUMNS FROM rooms LIKE 'monthly_price'")->fetch()) $pdo->exec('ALTER TABLE rooms ADD monthly_price DECIMAL(10,2) NULL');
echo "Room monthly price is ready.\n";
