<?php
if (!defined('APP_BASE')) exit;
function auditLabel(string $value): string { return match ($value) { 'boarder'=>'Boarder', 'departure_settled'=>'Move-out', 'receipt_recorded'=>'Payment', default=>ucwords(str_replace('_',' ',$value)) }; }
function auditDetailFields(array $details, array $other=[], string $side=''): void {
    $rows=[]; $groups=[];
    if ($side !== '') $details += array_fill_keys(array_keys($other), null);
    foreach($details as $key=>$value) {
        $key=(string)$key;
        if ($key==='id' || preg_match('/_ids?$/',$key) || in_array($key,['password','password_hash','recorded_by','reviewed_by','voided_by','created_at','occupation_uri'],true)) continue;
        if (($value===null || $value==='') && ($side==='' || ($other[$key] ?? null)===$value)) continue;
        if (is_array($value)) { if($value) $groups[$key]=$value; continue; }
        $rows[$key]=$value;
    }
    if($rows) {
        echo '<dl class="audit-detail-fields">';
        foreach($rows as $key=>$value) {
            $changed = $side !== '' && $value !== ($other[$key] ?? null);
            echo '<div><dt>'.e(auditLabel($key)).'</dt><dd'.($changed ? ' class="audit-change-'.$side.'"' : '').'>';
            if ($value===null || $value==='') echo '—';
            elseif(is_bool($value) || in_array($key,['is_published','password_reset'],true)) echo $value ? 'Yes' : 'No';
            elseif(is_numeric($value) && in_array($key,['amount','paid','amount_given','change','balance','monthly_rent','monthly_price','charge','refund_amount','charge_after','balance_after','refunded_amount'],true)) echo e(peso($value));
            elseif(is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value) && validDate($value)) echo e(date('M j, Y',strtotime($value)));
            else echo e((string)$value);
            echo '</dd></div>';
        }
        echo '</dl>';
    }
    foreach($groups as $key=>$values) {
        if (in_array($key, ['before','after'], true)) {
            $counterpart = $details[$key==='before' ? 'after' : 'before'] ?? [];
            echo '<section class="audit-snapshot"><h3>'.e(auditLabel($key)).'</h3>';
            auditDetailFields($values, is_array($counterpart) ? $counterpart : [], $key);
            echo '</section>';
            continue;
        }
        echo '<details class="history-detail-section"><summary>'.e(is_numeric($key) ? 'Record '.((int)$key+1) : auditLabel($key)).'</summary><div>';
        auditDetailFields($values, is_array($other[$key] ?? null) ? $other[$key] : [], $side);
        echo '</div></details>';
    }
}
function auditEventDetails(array $details,array $log): void {
    if($log['action']!=='departure_settled') { auditDetailFields($details); return; }
    $before=$details['before'] ?? [];
    $fields=[];
    if(!empty($details['departure_date'])) $fields['move_out_date']=$details['departure_date'];
    if(!empty($before['billing_cycle_start'])) {
        $fields['coverage']=date('M j, Y',strtotime($before['billing_cycle_start'])).' – '.date('M j, Y',strtotime($before['billing_cycle_start'].' +29 days'));
    }
    if(isset($before['amount'])) $fields['original_bill']=$before['amount'];
    if(isset($details['unused_days'])) $fields['unused_days']=$details['unused_days'].' of 30 days';
    if(isset($details['charge_after'])) $fields['rent_for_used_days']=$details['charge_after'];
    if(isset($details['refund_amount'])) $fields['refund_amount']=$details['refund_amount'];
    if(isset($details['refund_return_confirmed'])) $fields['refund_returned']=(bool)$details['refund_return_confirmed'];
    // Keep this summary focused on the settlement rather than its raw receipt snapshots.
    foreach(['original_bill','rent_for_used_days'] as $key) if(isset($fields[$key])) $fields[$key]=peso($fields[$key]);
    auditDetailFields($fields);
}
