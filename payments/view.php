<?php
require_once __DIR__.'/../includes/app.php';
requireLogin();
$invoice=dbOne($pdo,'SELECT id,boarder_id FROM payments WHERE id=?',[validId($_GET['id'] ?? null)]);
if (!$invoice) failPage('Charge not found.');
redirect('index.php?boarder_id='.(int)$invoice['boarder_id'].'&invoice_id='.(int)$invoice['id']);
