<?php
$receipts=dbAll($pdo,'SELECT t.*, u.name AS recorder, p.due_date FROM payment_transactions t JOIN payments p ON p.id=t.payment_id JOIN users u ON u.id=t.recorded_by WHERE p.boarder_id=? ORDER BY t.paid_on DESC,t.id DESC',[$id]);
?>
<h3 class="section-title">Payment history</h3>
<div class="table-card"><div class="table-wrap"><table>
<thead><tr><th scope="col" class="record-number">ID</th> <th>Payment Date</th><th>Bill Due Date</th><th>Amount Given</th><th>Applied to Bill</th><th>Change</th><th>Balance After Payment</th><th>Status</th><th>Handled By</th></tr></thead>
<tbody>
<?php if (!$receipts): ?><tr><td colspan="9"><div class="empty-state"><p>No payments recorded yet.</p></div></td></tr><?php endif; ?>
<?php foreach ($receipts as $receipt): ?>
<tr>
    <td class="record-number"><?= (int)$receipt['id'] ?></td><td><?= e(date('M j, Y',strtotime($receipt['paid_on']))) ?><?php if ($receipt['remarks']==='Advance payment'): ?><div class="muted">Advance payment</div><?php endif; ?></td>
    <td><?= e(date('M j, Y',strtotime($receipt['due_date']))) ?></td>
    <td><?= peso($receipt['amount_given'] ?? $receipt['amount']) ?></td>
    <td><?= peso($receipt['amount']) ?><?php if (!$receipt['voided_at'] && moneyCents((string)$receipt['refunded_amount']) > 0): ?><div class="muted">Refunded <?= peso($receipt['refunded_amount']) ?></div><?php endif; ?></td>
    <td><?= peso($receipt['change_amount']) ?></td>
    <td><?= $receipt['balance_after']!==null ? peso($receipt['balance_after']) : '—' ?></td>
    <td><?php $receiptState=$receipt['voided_at'] ? 'inactive' : ($receipt['balance_after']!==null && moneyCents((string)$receipt['balance_after'])===0 ? 'paid' : 'unpaid'); ?><span class="badge <?= e($receiptState) ?>"><?= $receipt['voided_at'] ? 'Cancelled' : ($receipt['balance_after']===null ? 'Recorded' : ($receiptState==='paid' ? 'Paid' : 'Partially paid')) ?></span></td>
    <td><?= e($receipt['recorder']) ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
