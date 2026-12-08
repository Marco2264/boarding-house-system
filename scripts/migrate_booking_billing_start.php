<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../config/database.php';
if (!$pdo->query("SHOW COLUMNS FROM boarders LIKE 'billing_start_date'")->fetch()) {
    $pdo->exec('ALTER TABLE boarders ADD billing_start_date DATE NULL');
}
echo "Booking billing start date is ready.\n";
