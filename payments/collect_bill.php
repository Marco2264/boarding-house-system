<?php
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/payment_ledger.php';
requirePermission('collect_payments');
postGuard();
$payer=validId($_POST['payer']??null);
$tenant=validId($_POST['tenant']??null);
$room=validId($_POST['room_id']??null);
try {
    transaction($pdo,function() use($pdo,$room,$tenant,$payer){
        lockBoarders($pdo,[$payer]);
        lockRooms($pdo,[$room]);
        $bill=outstandingLedger($pdo,$room)[validId($_POST['bill']??null)]??null;
        if (!$bill || !isset($bill['invoices'][$payer]) || ($tenant && $tenant!==$payer)) throw new RuntimeException('This bill changed. Review its balance.');
        $balance=min($bill['balance'],$bill['caps'][$payer]);
        if ((int)inputText('expected')!==($tenant?$balance:$bill['balance'])) throw new RuntimeException('The balance changed. Review this bill before paying.');
        $given=moneyCents(inputText('amount'));
        if (!$given || !$balance) throw new RuntimeException('Enter a positive payment for an outstanding bill.');
        $applied=min($given,$balance);
        $invoice=$bill['invoices'][$payer];
        $row=dbOne($pdo,'SELECT p.*,COALESCE((SELECT SUM(amount-refunded_amount) FROM payment_transactions WHERE payment_id=p.id AND voided_at IS NULL),0) paid FROM payments p WHERE id=? FOR UPDATE',[$invoice]);
        dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by) VALUES (?,?,?,?,?,CURDATE(),?)',
            [$invoice,decimalMoney($applied),decimalMoney($given),decimalMoney($given-$applied),decimalMoney($balance-$applied),currentUser()['id']]);
        $receipt=(int)$pdo->lastInsertId();
        dbRun($pdo,'UPDATE payments SET status=?,payment_date=CURDATE() WHERE id=?',[paymentStatus($row,moneyCents((string)$row['paid'])+$applied),$invoice]);
        audit($pdo,'payment',$invoice,'receipt_recorded',['receipt_id'=>$receipt,'amount'=>decimalMoney($applied)]);
        setFlash('success','Payment recorded. Change: '.peso(decimalMoney($given-$applied)).'.');
    });
} catch(Throwable $error) {setFlash('error',friendlyError($error));}
redirect('index.php?'.http_build_query(array_filter(['tenant'=>$tenant,'room_id'=>validId($_POST['scope_room']??null),'record_modal'=>inputText('record_modal')==='1'?1:0])));
