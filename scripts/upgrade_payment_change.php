<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
foreach (['amount_given'=>'DECIMAL(10,2) NULL','change_amount'=>'DECIMAL(10,2) NOT NULL DEFAULT 0.00','balance_after'=>'DECIMAL(10,2) NULL'] as $column=>$definition) {
    if (!$pdo->query("SHOW COLUMNS FROM payment_transactions LIKE '$column'")->fetch()) $pdo->exec("ALTER TABLE payment_transactions ADD $column $definition");
}
echo "Payment amount and change fields ready.\n";
