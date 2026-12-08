<?php
if (!defined('APP_BASE')) exit;
$stays = dbAll($pdo, "SELECT a.id, (a.temporary_from_room_id IS NOT NULL OR EXISTS (SELECT 1 FROM audit_logs l WHERE l.entity_type='assignment' AND l.entity_id=a.id AND l.action='assigned' AND JSON_UNQUOTE(JSON_EXTRACT(l.details,'$.reason'))='Temporary maintenance transfer')) AS temporary_from_room_id, b.full_name, a.assigned_at, a.move_out_date, a.created_at,
        EXISTS (SELECT 1 FROM audit_logs l
            WHERE l.entity_type='assignment' AND l.entity_id=a.id AND l.action='assigned'
                AND JSON_UNQUOTE(JSON_EXTRACT(l.details,'$.previous_room_id')) REGEXP '^[1-9][0-9]*$') AS transferred_in,
        EXISTS (SELECT 1 FROM audit_logs l
            WHERE l.entity_type='assignment' AND l.entity_id=a.id AND l.action='ended'
                AND JSON_UNQUOTE(JSON_EXTRACT(l.details,'$.is_move_out'))='false') AS transferred_out,
        (SELECT MAX(l.created_at) FROM audit_logs l
         WHERE l.entity_type='assignment' AND l.entity_id=a.id AND l.action='ended') AS ended_at
    FROM room_assignments a JOIN boarders b ON b.id=a.boarder_id
    WHERE a.room_id=? ORDER BY a.assigned_at DESC, a.id DESC", [$id]);
$clientEvents = [];
foreach ($stays as $stay) {
    $clientEvents[] = [
        'id'=>$stay['id'], 'name'=>$stay['full_name'], 'status'=>$stay['temporary_from_room_id'] ? 'Temporary relocation' : ($stay['transferred_in'] ? 'Transferred in' : 'Move in'),
        'date'=>$stay['assigned_at'], 'time'=>$stay['created_at'],
    ];
    if ($stay['move_out_date']) {
        $clientEvents[] = [
            'id'=>$stay['id'], 'name'=>$stay['full_name'], 'status'=>$stay['transferred_out'] ? 'Transferred out' : 'Move out',
            'date'=>$stay['move_out_date'], 'time'=>$stay['ended_at'],
        ];
    }
}
usort($clientEvents, static fn (array $a, array $b): int => [$b['date'], $b['time']] <=> [$a['date'], $a['time']]);
$rentReceipts = dbAll($pdo, 'SELECT t.id, b.full_name, p.due_date, t.paid_on, t.created_at, t.amount, t.voided_at
    FROM payment_transactions t JOIN payments p ON p.id=t.payment_id JOIN boarders b ON b.id=p.boarder_id
    WHERE p.room_id=? ORDER BY t.paid_on DESC, t.id DESC', [$id]);
$historyDate = static fn (?string $value): string => $value ? date('M j, Y', strtotime($value)) : '—';
$historyTime = static function (?string $day, ?string $recordedAt) use ($historyDate): string {
    return $day && $recordedAt && substr($recordedAt, 0, 10) === $day
        ? date('M j, Y · g:i:s A', strtotime($recordedAt))
        : $historyDate($day);
};
?>
<section aria-labelledby="room-stay-history-title">
    <h2 class="section-title" id="room-stay-history-title">Boarder history</h2>
    <div class="table-card"><div class="table-wrap">
        <table>
            <thead><tr><th scope="col" class="record-number">Assignment ID</th><th scope="col">Boarder</th><th scope="col">Status</th><th scope="col">Date &amp; time</th></tr></thead>
            <tbody>
                <?php if (!$clientEvents): ?><tr><td colspan="4">No boarder activity recorded.</td></tr><?php endif; ?>
                <?php foreach ($clientEvents as $event): ?>
                    <tr>
                        <td class="record-number"><?= (int)$event['id'] ?></td>
                        <td><?= e($event['name']) ?></td>
                        <td><?php if ($event['status'] === 'Temporary relocation'): ?><span class="relocation-badge">Temporary relocation</span><?php else: ?><?= e($event['status']) ?><?php endif; ?></td>
                        <td><?= e($historyTime($event['date'], $event['time'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div></div>
</section>
<section aria-labelledby="room-payment-history-title">
    <h2 class="section-title" id="room-payment-history-title">Rent payment history</h2>
    <div class="table-card"><div class="table-wrap">
        <table>
            <thead><tr><th scope="col" class="record-number">ID</th><th scope="col">Boarder</th><th scope="col">Payment time</th><th scope="col">Bill due date</th><th scope="col">Amount</th><th scope="col">Status</th></tr></thead>
            <tbody>
                <?php if (!$rentReceipts): ?><tr><td colspan="6">No rent payments recorded.</td></tr><?php endif; ?>
                <?php foreach ($rentReceipts as $receipt): ?>
                    <tr>
                        <td class="record-number"><?= (int)$receipt['id'] ?></td>
                        <td><?= e($receipt['full_name']) ?></td>
                        <td><?= e($historyTime($receipt['paid_on'], $receipt['created_at'])) ?></td>
                        <td><?= e($historyDate($receipt['due_date'])) ?></td>
                        <td><?= peso($receipt['amount']) ?></td>
                        <td><?= $receipt['voided_at'] ? 'Cancelled' : 'Recorded' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div></div>
</section>
