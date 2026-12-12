<?php
require_once __DIR__.'/../includes/boarder_deletion.php'; 
requirePermission('manage_clients');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && textValue($_GET, 'action') === 'refund_quote') {
    requireRole('admin');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $id = validId($_GET['boarder_id'] ?? null);
        syncBoarderBilling($pdo, (int)$id);
        $summary = boarderDepartureSummary($pdo, (int)$id, date('Y-m-d'), false);
        $balanceCents = $summary['balance_cents'];
        $refund = departureHasCurrentPayment($summary)
            ? array_sum(array_map('departureRefundCents', $summary['lines'])) : 0;
        echo json_encode([
            'success'=>true,
            'cents'=>$refund,
            'amount'=>peso(decimalMoney($refund)),
            'balance_cents'=>$balanceCents,
            'balance_amount'=>peso(decimalMoney($balanceCents))
        ]);
    } catch (Throwable $error) {
        http_response_code(422);
        echo json_encode(['success'=>false, 'error'=>friendlyError($error)]);
    }
    exit;
}

postGuard();
$boarder = validId($_POST['boarder_id'] ?? null);
if (!$boarder) failPage('Invalid boarder ID.',400);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    postGuard();
    try {
        $boarder = validId($_POST['boarder_id'] ?? null);
        $room = validId($_POST['room_id'] ?? null);
        $action = inputText('action');
        $date = inputText('date');
        if ($action === 'set_tenant_rent') {
            requireRole('admin');
            $assignment = validId($_POST['assignment_id'] ?? null);
            $cents = moneyCents(inputText('tenant_rent'));
            if (!$cents || $cents > 9999999999) throw new RuntimeException('Enter a positive monthly rent with up to two decimal places.');
            $includeCurrent = inputText('include_current_bill') === '1';
            transaction($pdo, function () use ($pdo,$boarder,$assignment,$cents,$includeCurrent) {
                lockBoarders($pdo,[$boarder]);
                $stay = dbOne($pdo,"SELECT a.*,r.billing_type AS rent_type FROM room_assignments a JOIN rooms r
                    ON r.id=COALESCE(a.temporary_from_room_id,a.room_id)
                    WHERE a.id=? AND a.boarder_id=? AND a.status='active' FOR UPDATE",[$assignment,$boarder]);
                if (!$stay || !canSetTenantRent($pdo,$stay)) throw new RuntimeException('For per-room billing, only a sole boarder can have an individual rent.');
                // Issue any missing current or older bills at their agreed rate first.
                syncBoarderBilling($pdo,$boarder);
                if ($includeCurrent) adjustCurrentTenantBill($pdo,$stay,$cents);
                $rent = decimalMoney($cents);
                dbRun($pdo,'UPDATE room_assignments SET monthly_rent=? WHERE id=?',[$rent,$assignment]);
                audit($pdo,'assignment',$assignment,'updated',['boarder_id'=>$boarder,'previous_monthly_rent'=>$stay['monthly_rent'],'monthly_rent'=>$rent]);
            });
            setFlash('success',$includeCurrent ? 'Rent updated for the current bill and future bills.' : 'Monthly rent saved for future bills.');
            redirect('view.php?id='.$boarder.'&record_modal=1&manage_room=1#room-management');
        }
        if ($action === 'keep_temporary_room') {
            requirePermission('manage_clients');
            $assignment = validId($_POST['assignment_id'] ?? null);
            transaction($pdo, function () use ($pdo, $boarder, $assignment) {
                lockBoarders($pdo, [$boarder]);
                $stay = dbOne($pdo, "SELECT * FROM room_assignments WHERE id=? AND boarder_id=? AND status='active' FOR UPDATE", [$assignment,$boarder]);
                if (empty($stay['temporary_from_room_id'])) throw new RuntimeException('This temporary assignment is no longer active.');
                lockRooms($pdo, [(int)$stay['room_id']]);
                makeRelocationPermanent($pdo,$stay);
                audit($pdo,'assignment',$assignment,'updated',['reason'=>'Temporary relocation made permanent','previous_room_id'=>$stay['temporary_from_room_id'],'room_id'=>$stay['room_id'],'boarder_id'=>$boarder]);
            });
            setFlash('success','The boarder is staying in this room permanently.');
            redirect('index.php');
        }
        if ($action === 'end' && $date === '') $date = date('Y-m-d');
        $reason = $action === 'end' ? checkedText(inputText('move_out_reason'),1000,'Move-out reason',false) : '';
        $applyCurrentRate = $action === 'assign' && inputText('apply_current_rate') === '1';
        if ($applyCurrentRate) requireRole('admin');
        
        if (!$boarder || !in_array($action, ['assign', 'end'], true) || !validDate($date) || $date > date('Y-m-d')) {
            throw new RuntimeException('Select a boarder and a valid date no later than today.');
        }
        
        if ($action === 'assign' && !$room) {
            throw new RuntimeException('Choose a room.');
        }

        if ($action === 'assign') {
            requirePermission('manage_clients');
        }
        if ($action === 'end') {
            requireRole('admin');
            verifyCurrentPassword($pdo, (string)($_POST['confirm_password'] ?? ''));
        }
        
        $lastRoomDay = (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
        transaction($pdo, function() use ($pdo, $boarder, $room, $action, $date, $lastRoomDay, $reason, $applyCurrentRate) {
            lockBoarders($pdo, [$boarder]);
            $old = dbOne($pdo, "SELECT * FROM room_assignments WHERE boarder_id=? AND status='active'", [$boarder]);
            
            if ($action === 'end' && !$old) throw new RuntimeException('This boarder has no active assignment.');
            
            $rooms = $action === 'assign' ? [$room] : [];
            if ($old) $rooms[] = (int)$old['room_id'];
            lockRooms($pdo, $rooms);
            $rent = $action === 'assign' ? roomMonthlyRent($pdo, $room) : null;
            
            $latest = dbOne($pdo, 'SELECT COALESCE(move_out_date,assigned_at) AS last_date FROM room_assignments WHERE boarder_id=? ORDER BY id DESC LIMIT 1', [$boarder]);
            if ($latest && $date < $latest['last_date']) {
                throw new RuntimeException('Date cannot precede this boarder’s latest assignment date.');
            }
            syncBoarderBilling($pdo,$boarder,$action === 'assign' ? ($applyCurrentRate ? $date : $lastRoomDay) : null);
            
            if ($action==='end') {
                $summary=boarderDepartureSummary($pdo,$boarder,$date,false);
                if ($summary['balance_cents'] > 0 && inputText('override_unpaid') !== '1') {
                    throw new RuntimeException('Settle the remaining balance of '.peso(decimalMoney($summary['balance_cents'])).' before moving out this boarder, or confirm an admin override.');
                }
                $refund = inputText('refund_payment') === '1';
                if ($refund) {
                    $amount = array_sum(array_map('departureRefundCents', $summary['lines']));
                    if (!departureHasCurrentPayment($summary) || $amount <= 0 || inputText('refund_quote') !== (string)$amount) {
                        throw new RuntimeException('The refundable amount changed. Review the move-out again.');
                    }
                }
                settleBoarderDeparture($pdo,$summary,'move_out',$refund);
            }

            $sameRoom = $old && (int)$old['room_id'] === $room;
            if ($action === 'assign' && $sameRoom) {
                throw new RuntimeException('This boarder is already assigned to that room.');
            }
            $replacementBill = null;
            if ($action === 'assign' && $old) {
                $unpaidCents = transferRentBalance($pdo, $boarder, $old, $date);
                if ($applyCurrentRate) {
                    $replacementBill = roomTransferReplacementBill($pdo, $boarder, (int)$old['room_id'], $room, $rent, $date);
                    $paid = moneyCents((string)$replacementBill['transfer_paid']) ?? 0;
                    if (inputText('quoted_paid_cents') !== (string)$paid || inputText('quoted_rate_cents') !== (string)$rent) {
                        throw new RuntimeException('The payment or room price changed. Review the transfer and try again.');
                    }
                    [$periodStart] = billPeriod($replacementBill);
                    if ($periodStart->format('Y-m-d') <= $lastRoomDay) {
                        $currentBalance = max(0, (moneyCents((string)$replacementBill['amount']) ?? 0) - $paid);
                        $unpaidCents = max(0, $unpaidCents - $currentBalance);
                    }
                }
                if ($unpaidCents > 0) {
                    throw new RuntimeException('Pay '.peso(decimalMoney($unpaidCents)).' for the current room before transferring.');
                }
                $sharedBill = roomCurrentBill($pdo, (int)$old['room_id'], $lastRoomDay);
                if (!$replacementBill && $sharedBill && $sharedBill['due']) {
                    // The shared bill belongs to the old room. Keep receipts for its remaining occupants.
                    dbRun($pdo, 'UPDATE payments p JOIN boarders b ON b.id=p.boarder_id AND b.billing_stay=p.billing_stay
                        SET p.settled_on=? WHERE p.boarder_id=? AND p.room_id=? AND p.settled_on IS NULL
                        AND COALESCE(p.billing_cycle_start, DATE_SUB(p.payment_month, INTERVAL DAYOFMONTH(p.payment_month)-1 DAY))<=?
                        AND COALESCE(DATE_ADD(p.billing_cycle_start, INTERVAL 29 DAY), LAST_DAY(p.payment_month))>=?',
                        [$date, $boarder, $old['room_id'], $lastRoomDay, $lastRoomDay]);
                }
            }
            if ($action === 'assign' && !$sameRoom && availableSpaces($pdo, $room) < 1) {
                throw new RuntimeException('This room has no available capacity.');
            }
            
            if ($old) {
                dbRun($pdo, "UPDATE room_assignments SET status='ended',move_out_date=?,move_out_reason=? WHERE id=?", [$date, $reason === '' ? null : $reason, $old['id']]);
                audit($pdo, 'assignment', (int)$old['id'], 'ended', ['move_out_date' => $date,'move_out_reason'=>$reason === '' ? null : $reason,'is_move_out'=>$action==='end','boarder_id'=>$boarder,'name'=>dbOne($pdo,'SELECT full_name FROM boarders WHERE id=?',[$boarder])['full_name']]);
            }
            
            if ($action === 'assign') {
                if(!$old)startBoarderBillingStay($pdo,$boarder,$date);
                dbRun($pdo, "INSERT INTO room_assignments (room_id,boarder_id,assigned_at,monthly_rent,status) VALUES (?,?,?,?,'active')", [
                    $room, $boarder, $date, decimalMoney($rent)
                ]);
                audit($pdo, 'assignment', (int)$pdo->lastInsertId(), 'assigned', ['room_id' => $room, 'boarder_id' => $boarder,'previous_room_id'=>$old ? (int)$old['room_id'] : null]);
                if ($replacementBill) {
                    $billId = (int)$replacementBill['id'];
                    $paid = moneyCents((string)$replacementBill['transfer_paid']) ?? 0;
                    $refund = max(0, $paid - $rent);
                    if ($refund > 0) recordTransferRefund($pdo, $billId, $refund);
                    // Keep existing receipts attributed to their original room.
                    $hasReceipts = (bool)dbOne($pdo, 'SELECT id FROM payment_transactions WHERE payment_id=? LIMIT 1', [$billId]);
                    $billedRoom = $hasReceipts ? (int)$replacementBill['room_id'] : $room;
                    $newAmount = decimalMoney($rent);
                    dbRun($pdo, 'UPDATE payments SET room_id=?, amount=?, status=? WHERE id=?',
                        [$billedRoom, $newAmount, paymentStatus(array_replace($replacementBill, ['amount'=>$newAmount]), $paid - $refund), $billId]);
                    audit($pdo, 'payment', $billId, 'charge_updated', [
                        'reason'=>'Room transfer rate applied to current bill',
                        'destination_room_id'=>$room,
                        'paid_before'=>decimalMoney($paid),
                        'refund_amount'=>decimalMoney($refund),
                        'remaining_balance'=>decimalMoney(max(0, $rent - $paid)),
                        'before'=>['room_id'=>$old['room_id'],'amount'=>$replacementBill['amount']],
                        'after'=>['room_id'=>$billedRoom,'amount'=>$newAmount],
                    ]);
                }
            }
        });
        
        setFlash('success', $action === 'end' ? 'Boarder successfully moved out.' : 'Room assignment saved successfully.', $action === 'end');
        $manageRoom = inputText('manage_room') === '1' ? '&manage_room=1' : '';
        if ($action === 'assign' && inputText('choose_room') === '1') redirect('../rooms/index.php');
        redirect($action === 'end' ? 'index.php' : 'view.php?id='.$boarder.'&record_modal=1'.$manageRoom.'#room-management');
    } catch (Throwable $error) {
        $manageRoom = inputText('manage_room') === '1' ? '&manage_room=1' : '';
        if (inputText('choose_room') === '1') $manageRoom = '&manage_room=1&choose_room=1';
        setFlash('error',friendlyError($error),$manageRoom === '');
        redirect('view.php?id='.$boarder.'&record_modal=1'.$manageRoom.(inputText('action') === 'end' ? '' : '#room-management'));
    }
}


