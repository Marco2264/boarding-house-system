<?php
if(PHP_SAPI!=='cli') exit;
require __DIR__.'/../config/database.php';
if(!$pdo->query("SHOW COLUMNS FROM payment_transactions LIKE 'refunded_amount'")->fetch()) $pdo->exec('ALTER TABLE payment_transactions ADD refunded_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00');
if(!$pdo->query("SHOW COLUMNS FROM payments LIKE 'settled_on'")->fetch()) $pdo->exec('ALTER TABLE payments ADD settled_on DATE NULL');
echo "Departure refund fields ready.\n";
