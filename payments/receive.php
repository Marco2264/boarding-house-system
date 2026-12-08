<?php
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/payment_collection.php';
requireLogin();requirePermission('collect_payments');postGuard();
header('Content-Type: application/json; charset=utf-8');
try {
    $id=validId($_POST['boarder_id'] ?? null);
    $amount=moneyCents(inputText('amount'));
    $expected=moneyCents(inputText('expected_balance'));
    if(!$id || $amount===null || $expected===null)throw new RuntimeException('Enter a valid payment amount.');
    syncBoarderBilling($pdo,$id);
    $result=collectBoarderPayment($pdo,$id,$amount,$expected,inputText('departure') === '1');
    echo json_encode(['success'=>true,'message'=>'Remaining balance: '.peso(decimalMoney($result['remaining'])).'.'.($result['change']>0 ? ' Change: '.peso(decimalMoney($result['change'])).'.' : '')]);
}catch(Throwable $error) { http_response_code(422);echo json_encode(['success'=>false,'error'=>friendlyError($error)]); }
