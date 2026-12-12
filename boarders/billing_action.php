<?php
require_once __DIR__.'/../includes/app.php'; 
requirePermission('collect_payments');

postGuard();
$boarderId=validId($_GET['boarder_id'] ?? null);
$id=validId($_GET['invoice_id'] ?? null);
if (!$boarderId || !dbOne($pdo,'SELECT id FROM payments WHERE id=? AND boarder_id=?',[$id,$boarderId])) failPage('Charge not found.',404);
if (!$id) failPage('Invalid payment ID.', 400);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    postGuard();
    try {
        $confirmation='Payment recorded.';
        transaction($pdo, function() use ($pdo, $id, $boarderId, &$confirmation) {
            lockBoarders($pdo,[$boarderId]);
            $invoice = dbOne($pdo, 'SELECT * FROM payments WHERE id=? FOR UPDATE', [$id]);
            if (!$invoice) throw new RuntimeException('Charge not found.');
            if ($invoice['settled_on']) throw new RuntimeException('This bill was settled at departure and cannot be changed.');
            
            $tot = dbOne($pdo, 'SELECT COALESCE(SUM(amount-refunded_amount),0) AS paid FROM payment_transactions WHERE payment_id=? AND voided_at IS NULL', [$id]);
            $paid = moneyCents((string)$tot['paid']);
            $amount = moneyCents((string)$invoice['amount']);
            $action = inputText('action');
            
            if ($action === 'receive') {
                $value = moneyCents(inputText('amount'));
                $date = inputText('paid_on');
                $remarks = checkedText(inputText('remarks'), 255, 'Remarks', false);
                
                if ($value === null || $value <= 0) {
                    throw new RuntimeException('Enter a positive payment amount with up to two decimal places.');
                }
                $remaining=max(0,$amount-$paid);
                if (!$remaining) throw new RuntimeException('This bill is already fully paid.');
                $applied=min($value,$remaining);
                $change=$value-$applied;
                $confirmation='Remaining balance: '.peso(decimalMoney($remaining-$applied)).'.'.($change>0 ? ' Change: '.peso(decimalMoney($change)).'.' : '');
                if (!validDate($date) || $date > date('Y-m-d')) {
                    throw new RuntimeException('Enter a valid payment date no later than today.');
                }
                
                dbRun($pdo, 'INSERT INTO payment_transactions (payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by,remarks) VALUES (?,?,?,?,?,?,?,?)', [
                    $id, decimalMoney($applied), decimalMoney($value), decimalMoney($change), decimalMoney($remaining-$applied), $date, currentUser()['id'], $remarks ?: null
                ]);
                audit($pdo, 'payment', $id, 'receipt_recorded', ['receipt_id' => (int)$pdo->lastInsertId(), 'amount' => decimalMoney($applied),'amount_given'=>decimalMoney($value),'change'=>decimalMoney($change),'balance'=>decimalMoney($remaining-$applied)]);
            } elseif ($action === 'edit') {
                $value = moneyCents(inputText('charge'));
                $due = inputText('due_date');
                $extension = inputText('extension_until');
                $remarks = checkedText(inputText('remarks'), 255, 'Remarks', false);
                
                if ($value === null || $value <= 0 || $value < $paid) {
                    throw new RuntimeException('Charge must be positive and cannot be less than payments received.');
                }
                if (!validDate($due) || $due < ($invoice['billing_cycle_start'] ?: $invoice['payment_month']) || ($extension !== '' && (!validDate($extension) || $extension < $due))) {
                    throw new RuntimeException('Enter valid due and extension dates. Extension must be on or after the due date.');
                }
                
                dbRun($pdo, 'UPDATE payments SET amount=?,due_date=?,extension_until=?,remarks=? WHERE id=?', [
                    decimalMoney($value), $due, $extension ?: null, $remarks ?: null, $id
                ]);
                audit($pdo, 'payment', $id, 'charge_updated', [
                    'before' => $invoice,
                    'after' => ['amount' => decimalMoney($value), 'due_date' => $due, 'extension_until' => $extension, 'remarks' => $remarks]
                ]);
            } elseif ($action === 'void') {
                $receipt = validId($_POST['receipt_id'] ?? null);
                $reason = checkedText(inputText('reason'), 255, 'Void reason');
                $row = dbOne($pdo, 'SELECT * FROM payment_transactions WHERE id=? AND payment_id=? AND voided_at IS NULL', [$receipt, $id]);
                if (!$row) throw new RuntimeException('Receipt is already voided or does not exist.');
                
                dbRun($pdo, 'UPDATE payment_transactions SET voided_at=NOW(),voided_by=?,void_reason=? WHERE id=?', [
                    currentUser()['id'], $reason, $receipt
                ]);
                audit($pdo, 'payment', $id, 'receipt_voided', ['receipt_id' => $receipt, 'reason' => $reason]);
            } else {
                throw new RuntimeException('Invalid payment action.');
            }
            
            $fresh = dbOne($pdo, 'SELECT * FROM payments WHERE id=?', [$id]);
            $total = dbOne($pdo, 'SELECT COALESCE(SUM(amount-refunded_amount),0) AS paid, MAX(paid_on) AS last_date FROM payment_transactions WHERE payment_id=? AND voided_at IS NULL', [$id]);
            dbRun($pdo, 'UPDATE payments SET status=?,payment_date=? WHERE id=?', [
                paymentStatus($fresh, moneyCents((string)$total['paid'])), $total['last_date'], $id
            ]);
        });
        
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success'=>true,'message'=>$confirmation]);
            exit;
        }
        setFlash('success', 'Payment record updated.');
        redirect('../payments/index.php?boarder_id='.$boarderId.'&invoice_id='. $id);
    } catch (Throwable $error) {
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success'=>false,'error'=>friendlyError($error)]);
            exit;
        }
        setFlash('error',friendlyError($error));
        redirect('../payments/index.php?boarder_id='.$boarderId.'&invoice_id='. $id);
    }
}




