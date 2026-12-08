<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
if (!$pdo->query("SHOW COLUMNS FROM payments LIKE 'billing_cycle_start'")->fetch()) {
    $pdo->exec('ALTER TABLE payments ADD billing_cycle_start DATE NULL, ADD UNIQUE KEY uq_boarder_cycle (boarder_id,billing_cycle_start)');
}
echo "30-day billing schema ready. Existing invoices preserved.\n";
