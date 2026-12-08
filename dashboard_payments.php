<?php
require_once __DIR__.'/includes/app.php';
requireRole('admin');
header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');
$month=textValue($_GET,'month');
$from = textValue($_GET, 'from');
$to = textValue($_GET, 'to');
if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) && validDate($month.'-01')) {
    $start = $month.'-01';
    $end = (new DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
} elseif (validDate($from) && validDate($to) && $from <= $to && (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days <= 365) {
    $start = $from;
    $end = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
} else {
    failPage('Choose a valid date range.', 400);
}
$receipts=dbAll($pdo,'SELECT t.id,t.paid_on,t.amount,t.refunded_amount,b.full_name FROM payment_transactions t JOIN payments p ON p.id=t.payment_id JOIN boarders b ON b.id=p.boarder_id WHERE t.voided_at IS NULL AND t.paid_on>=? AND t.paid_on<? ORDER BY t.paid_on DESC,t.id DESC',[$start,$end]);
$total=0;foreach($receipts as $receipt)$total+=moneyCents((string)$receipt['amount'])-moneyCents((string)$receipt['refunded_amount']);
?>
<div class="collection-total">
    <div><span>Total rent collected</span><strong><?= peso(decimalMoney($total)) ?></strong></div>
    <p><?= e(date('M j, Y', strtotime($start))) ?> – <?= e((new DateTimeImmutable($end))->modify('-1 day')->format('M j, Y')) ?></p>
</div>
<?php if($receipts): ?><div class="table-wrap"><table><thead><tr><th scope="col" class="record-number">ID</th> <th>Boarder</th><th>Payment date</th><th>Rent collected</th></tr></thead><tbody>
<?php foreach($receipts as $receipt): ?><tr><td class="record-number"><?= (int)$receipt['id'] ?></td><td><?= e($receipt['full_name']) ?></td><td><?= e(date('M j, Y',strtotime($receipt['paid_on']))) ?></td><td><strong><?= peso(decimalMoney(moneyCents((string)$receipt['amount'])-moneyCents((string)$receipt['refunded_amount']))) ?></strong><?php if(moneyCents((string)$receipt['refunded_amount'])>0): ?><div class="muted">Refunded <?= peso($receipt['refunded_amount']) ?></div><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php else: ?><p class="collection-empty">No payments recorded for this period.</p><?php endif; ?>
