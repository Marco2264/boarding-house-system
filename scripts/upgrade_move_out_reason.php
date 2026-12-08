<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
if (!$pdo->query("SHOW COLUMNS FROM room_assignments LIKE 'move_out_reason'")->fetch()) $pdo->exec('ALTER TABLE room_assignments ADD move_out_reason VARCHAR(1000) NULL');
echo "Optional move-out reasons are ready.\n";
