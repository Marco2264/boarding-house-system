<?php
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/payment_ledger.php';
requirePermission('collect_payments');
if ($legacy=validId($_GET['boarder_id']??null)) {
    $args=['id'=>$legacy];
    if (textValue($_GET,'departure')==='1') $args['departure']='1';
    if ($invoice=validId($_GET['invoice_id']??null)) $args['invoice_id']=$invoice;
    if (in_array($tab=textValue($_GET,'tab'),['payment','bill','history'],true)) $args['payment_tab']=$tab;
    redirect('../boarders/view.php?'.http_build_query($args).'#payment');
}
$room=validId($_GET['room_id']??null);
$tenant=validId($_GET['tenant']??null);
$q=textValue($_GET,'q');
$filter=textValue($_GET,'status');
$history=textValue($_GET,'tab')==='history';
$person=$tenant ? dbOne($pdo,'SELECT full_name FROM boarders WHERE id=? AND deleted_at IS NULL',[$tenant]) : null;
$location=$room ? dbOne($pdo,'SELECT room_name FROM rooms WHERE id=?',[$room]) : null;
if (($tenant && !$person) || ($room && !$location)) failPage('Record unavailable.');
$params=array_filter(['room_id'=>$room,'tenant'=>$tenant,'record_modal'=>recordViewPane()?'1':'','q'=>$q]);
$today=new DateTimeImmutable('today');
if (!$history) {
    syncAllBilling($pdo);
    $bills=outstandingLedger($pdo,$room);
    $total=0;
    foreach ($bills as $key=>&$bill) {
        if ($tenant && !isset($bill['invoices'][$tenant])) {unset($bills[$key]);continue;}
        if ($tenant) $bill['balance']=min($bill['balance'],$bill['caps'][$tenant]);
        $total+=$bill['balance'];
        $bill['status']=$bill['due']<$today->format('Y-m-d')?'Overdue':($bill['due']===$today->format('Y-m-d')?'Due today':'Upcoming');
        if (($filter && $filter!==$bill['status']) || ($q!=='' && stripos($bill['room'].' '.implode(' ',$bill['names']),$q)===false)) unset($bills[$key]);
    }
    unset($bill);
    // A search must never hide an unpaid balance from the eligibility check.
    $canAdvance = $person && !$room && $total === 0 && advanceBillingCycle($pdo, $tenant) !== null;
} else {
    $term='%'.$q.'%';
    $receipts=dbAll($pdo,"SELECT t.*,p.billing_cycle_start,p.payment_month,b.full_name,r.room_name FROM payment_transactions t
        JOIN payments p ON p.id=t.payment_id JOIN boarders b ON b.id=p.boarder_id LEFT JOIN rooms r ON r.id=p.room_id
        WHERE (?=0 OR p.room_id=?) AND (?=0 OR b.id=?) AND (b.full_name LIKE ? OR r.room_name LIKE ? OR t.id=?)
        ORDER BY t.paid_on DESC,t.id DESC",[$room,$room,$tenant,$tenant,$term,$term,validId($q)]);
}
pageStart($tenant?'View balance':'Payments',false,false,topbarTitle:true);
?>
<div class="table-card payment-ledger">
<?php if ($person): ?><h2><?= e($person['full_name']) ?></h2><?php endif; ?>
<?php if ($location): ?><h2><?= e($location['room_name']) ?></h2><?php endif; ?>
<?php if (!$history && $person): ?><p>Total outstanding <strong><?= peso(decimalMoney($total)) ?></strong></p><?php endif; ?>
<nav aria-label="Payment views" class="ledger-tabs">
<?php foreach (['outstanding'=>'Outstanding bills','history'=>'Payment history'] as $tab=>$label): ?>
<a class="ledger-tab" <?= ($tab==='history')===$history ? 'aria-current="page"' : '' ?> href="?<?= e(http_build_query(['tab'=>$tab]+$params)) ?>"><?= e($label) ?></a>
<?php endforeach; ?>
<?php if ($room && !$tenant): ?><a class="btn btn-secondary ledger-room-options" href="?room_id=<?= $room ?>&amp;collect=1">Room payment options</a><?php endif; ?>
<?php if (!$history && $canAdvance): ?>
<button type="button" class="btn ledger-room-options" data-boarder-advance="<?= (int)$tenant ?>" aria-haspopup="dialog">Pay in advance</button>
<?php endif; ?>
</nav>
<form method="get" class="ledger-toolbar" role="search">
<?php foreach (array_diff_key($params,['q'=>1])+['tab'=>$history?'history':'outstanding'] as $name=>$value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e((string)$value) ?>"><?php endforeach; ?>
<input type="search" name="q" value="<?= e($q) ?>" placeholder="Search boarder or room" aria-label="Search boarder or room">
<?php if (!$history): ?><select name="status" aria-label="Due status"><option value="">All due dates</option><?php foreach (['Overdue','Due today','Upcoming'] as $option): ?><option <?= $filter===$option?'selected':'' ?>><?= e($option) ?></option><?php endforeach; ?></select><?php endif; ?>
<button class="btn">Search</button>
<?php if ($q!=='' || (!$history && $filter!=='')): ?><a class="ledger-clear" href="?<?= e(http_build_query(['tab'=>$history?'history':'outstanding']+array_diff_key($params,['q'=>1]))) ?>">Clear filters</a><?php endif; ?>
</form>
<div class="table-wrap"><table class="<?= $history?'ledger-history':'ledger-outstanding' ?>"><thead><tr>
<?php $columns=$history?['Receipt','Paid by','Room','Billing period','Payment date and time','Payment type','Amount paid','Refunded']:['Room','Boarders','Billing period','Due date','Bill amount','Paid','Remaining','Action']; foreach ($columns as $col): ?><th scope="col"><?= e($col) ?></th><?php endforeach; ?>
</tr></thead><tbody>
<?php if ($history): foreach ($receipts as $r):
    [$start,$end]=billPeriod($r);
    $recordedOnPaymentDay = $r['paid_on'] === substr($r['created_at'],0,10);
    $isAdvance = in_array($r['remarks'],['Advance payment','Next due payment'],true)
        || ($r['billing_cycle_start'] && $r['paid_on'] < $r['billing_cycle_start']);
    $type = $r['voided_at'] ? 'Cancelled' : ($isAdvance ? 'Advance payment' : 'Room payment');
?>
<tr>
    <td data-label="<?= e($columns[0]) ?>">#<?= (int)$r['id'] ?></td>
    <td data-label="<?= e($columns[1]) ?>"><?= e($r['full_name']) ?></td>
    <td data-label="<?= e($columns[2]) ?>"><?= e($r['room_name']??'Room unavailable') ?></td>
    <td data-label="<?= e($columns[3]) ?>"><?= e($start->format('M j, Y').' – '.$end->format('M j, Y')) ?></td>
    <td data-label="<?= e($columns[4]) ?>"><?= e($recordedOnPaymentDay ? $r['created_at']:$r['paid_on']) ?></td>
    <td data-label="<?= e($columns[5]) ?>"><?= e($type) ?></td>
    <td data-label="<?= e($columns[6]) ?>"><?= peso($r['amount']) ?></td>
    <td data-label="<?= e($columns[7]) ?>"><?= peso($r['refunded_amount']) ?></td></tr>
<?php endforeach; else: foreach ($bills as $b):
    $period = $b['start']->format('M j, Y').' – '.$b['end']->format('M j, Y');
?>
<tr>
    <td data-label="<?= e($columns[0]) ?>"><strong><?= e($b['room']) ?></strong><?php if ($b['shared']): ?><div class="muted">Shared room</div><?php endif; ?><?php if ($tenant && $b['previous'][$tenant]): ?><small>Previous room</small><?php endif; ?></td>
<td data-label="<?= e($columns[1]) ?>"><div><?php foreach ($b['names'] as $id=>$name): ?><div><?= e($name) ?><?= $b['departed'][$id]?' · Moved out':'' ?></div><?php endforeach; ?></div></td>
<td data-label="<?= e($columns[2]) ?>"><?= e($period) ?></td>
    <td data-label="<?= e($columns[3]) ?>"><?= e((new DateTimeImmutable($b['due']))->format('M j, Y')) ?><div><span class="ledger-status <?= $b['status']==='Overdue'?'ledger-overdue':'' ?>"><?= e(billOverdueLabel($b['due'],$today)??$b['status']) ?></span></div></td>
<td data-label="<?= e($columns[4]) ?>"><?= peso(decimalMoney($b['amount'])) ?></td>
    <td data-label="<?= e($columns[5]) ?>"><?= peso(decimalMoney($b['paid'])) ?></td>
    <td data-label="<?= e($columns[6]) ?>"><strong><?= peso(decimalMoney($b['balance'])) ?></strong></td>
<td data-label="<?= e($columns[7]) ?>"><button class="btn" type="button" data-collect-bill aria-haspopup="dialog" aria-controls="ledger-payment-dialog">Collect payment</button>
<template>
<div class="ledger-bill-summary"><strong><?= e($b['room']) ?></strong>
<span><?= e($period) ?></span>
<span>Balance <strong><?= peso(decimalMoney($b['balance'])) ?></strong></span></div>
<form method="post" data-ledger-payment action="<?= APP_BASE ?>/payments/collect_bill.php">
<?php csrfField(); foreach (['bill'=>$b['id'],'room_id'=>$b['room_id'],'expected'=>$b['balance'],'tenant'=>$tenant,'scope_room'=>$room,'record_modal'=>recordViewPane()?1:0] as $k=>$v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= (int)$v ?>"><?php endforeach; ?>
<label>Paid by<select name="payer"><?php foreach ($b['invoices'] as $id=>$invoice): if ($tenant && $tenant!==$id) continue; ?><option data-balance="<?= min($b['balance'],$b['caps'][$id]) ?>" value="<?= (int)$id ?>"><?= e($b['names'][$id]) ?></option><?php endforeach; ?></select></label>
<label>Amount (₱)<input name="amount" inputmode="decimal" required placeholder="0.00" pattern="[0-9]+([.][0-9]{1,2})?"></label><output aria-live="polite"></output><button type="submit" class="btn">Record payment</button></form></template></td></tr>
<?php endforeach; endif; ?>
<?php if (empty($history?$receipts:$bills)): ?><tr><td colspan="8" class="ledger-empty"><?= ($q!=='' || (!$history && $filter!==''))?'No matching results.':($history?'No payments found.':'No outstanding bills.') ?></td></tr><?php endif; ?>
</tbody></table></div></div>
<?php if (!$history && $bills): ?>
<dialog id="ledger-payment-dialog" aria-labelledby="ledger-payment-title">
    <header class="payment-modal-header"><h2 id="ledger-payment-title">Collect payment</h2>
        <button type="button" class="payment-modal-close" aria-label="Close payment" data-ledger-close>&times;</button>
    </header>
    <div class="ledger-payment-body"></div>
</dialog>
<?php endif; ?>
<script defer src="<?= APP_BASE ?>/assets/js/ledger-payment.js?v=<?= filemtime(__DIR__.'/../assets/js/ledger-payment.js') ?>"></script><?php pageEnd(); ?>
