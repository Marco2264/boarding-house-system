<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../config/database.php';
$pdo->exec('ALTER TABLE room_assignments
    ADD COLUMN IF NOT EXISTS prior_billing_room_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS prior_monthly_rent DECIMAL(10,2) NULL,
    ADD COLUMN IF NOT EXISTS billing_switch_on DATE NULL');
$pdo->exec(file_get_contents(__DIR__.'/billing_assignments.sql'));
// Repair bills issued against the physical room during an active temporary relocation.
// Keep the invoice, installment amounts, and linked receipts intact.
$pdo->exec("UPDATE payments p JOIN room_assignments a ON a.boarder_id=p.boarder_id AND a.room_id=p.room_id
    JOIN boarders b ON b.id=p.boarder_id AND b.billing_stay=p.billing_stay
    SET p.room_id=a.temporary_from_room_id
    WHERE a.status='active' AND a.temporary_from_room_id IS NOT NULL AND p.settled_on IS NULL
      AND p.created_at>=a.created_at AND p.due_date>a.assigned_at");
