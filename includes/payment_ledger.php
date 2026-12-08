<?php
require_once __DIR__.'/payment_collection.php';

// Group overlapping shared invoices before applying tenant or name filters.
function outstandingLedger(PDO $pdo, int $room=0): array {
    $rows=dbAll($pdo,"SELECT p.*,b.full_name,b.deleted_at,b.billing_stay AS latest_stay,
        r.room_name,r.billing_type,a.room_id AS current_room,COALESCE(t.paid,0) AS paid
        FROM payments p JOIN boarders b ON b.id=p.boarder_id LEFT JOIN rooms r ON r.id=p.room_id
        LEFT JOIN room_assignments a ON a.boarder_id=b.id AND a.status='active'
        LEFT JOIN (SELECT payment_id,SUM(amount-refunded_amount) paid FROM payment_transactions
            WHERE voided_at IS NULL GROUP BY payment_id)t ON t.payment_id=p.id
        WHERE (?=0 OR p.room_id=?) ORDER BY p.room_id,COALESCE(p.billing_cycle_start,p.payment_month),p.id",[$room,$room]);
    $ended=[];
    foreach ($rows as $r) if (!$r['current_room'] && $r['settled_on']) $ended[$r['boarder_id']]=$r['boarder_id'];
    $departure=array_column(departedTenantBills($pdo,array_values($ended)),'balance_cents','id');
    // An empty room can be re-let before the old tenant's nominal period ends.
    // Limit grouping to the dates on which the bill could still be shared.
    $groups=[]; $last=[];
    foreach ($rows as $r) {
        [$start,$end]=billPeriod($r);
        $shared=$r['billing_type']==='per_room';
        $id=(int)$r['id']; $tenant=(int)$r['boarder_id']; $rid=(int)$r['room_id'];
        $sharedUntil=$r['settled_on'] ? min($end,new DateTimeImmutable($r['settled_on'])) : $end;
        $key=$id;
        if ($shared && isset($last[$rid])) {
            $previous=$last[$rid];
            if ($groups[$previous]['overlap_end'] >= $start && !isset($groups[$previous]['names'][$tenant])) $key=$previous;
        }
        if (!isset($groups[$key])) {
            $groups[$key]=['id'=>$id,'room_id'=>$rid,'room'=>$r['room_name']??'Room unavailable','start'=>$start,'end'=>$end,
                'due'=>$r['due_date'],'overlap_end'=>$sharedUntil,'shared'=>$shared,'names'=>[],'invoices'=>[],'caps'=>[],
                'amount'=>0,'paid'=>0,'open'=>false,'previous'=>[],'departed'=>[]];
        }
        if ($shared) $last[$rid]=$key;
        $g=&$groups[$key];
        $g['overlap_end']=min($g['overlap_end'],$sharedUntil);
        $g['names'][$tenant]=$r['full_name'];
        $g['previous'][$tenant]=$r['current_room'] && $rid!=(int)$r['current_room'];
        $g['departed'][$tenant]=!$r['current_room'] && $r['settled_on'];
        $amount=moneyCents((string)$r['amount']); $paid=moneyCents((string)$r['paid']);
        $g['paid']+=$paid;
        $open=!$r['deleted_at'] && !$r['settled_on'] && $r['billing_stay']===$r['latest_stay'];
        if ($open && !$g['open']) {
            $g['amount']=$amount; $g['start']=$start; $g['end']=$end; $g['due']=$r['due_date']; $g['open']=true;
        } elseif (!$g['open']) $g['amount']=max($g['amount'],$amount);
        if ($open || isset($departure[$id])) {
            $g['invoices'][$tenant]=$id;
            $g['caps'][$tenant]=$open ? $amount : $departure[$id];
        }
        unset($g);
    }
    foreach ($groups as $key=>&$g) {
        $g['balance']=$g['open'] ? max(0,$g['amount']-$g['paid']) : max([0,...array_values($g['caps'])]);
        if (!$g['open']) $g['amount']=$g['paid']+$g['balance'];
        if (!$g['balance'] || !$g['invoices']) unset($groups[$key]);
    }
    unset($g);
    uasort($groups,static fn($a,$b)=>[$a['due'],$a['id']]<=>[$b['due'],$b['id']]);
    return $groups;
}
