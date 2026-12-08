<?php
function clientBillHistory(PDO $pdo, array $client, ?array $active, ?array $shared): array
{
    $rows = dbAll($pdo, 'SELECT p.*, r.room_name, r.billing_type, COALESCE(t.paid,0) AS paid
        FROM payments p LEFT JOIN rooms r ON r.id=p.room_id
        LEFT JOIN (SELECT payment_id,SUM(amount-refunded_amount) AS paid FROM payment_transactions
            WHERE voided_at IS NULL GROUP BY payment_id) t ON t.payment_id=p.id
        WHERE p.boarder_id=? ORDER BY COALESCE(p.billing_cycle_start,p.payment_month) DESC,p.id DESC', [$client['id']]);
    $priorShared = dbAll($pdo,"SELECT prior_billing_room_id AS room_id,assigned_at,billing_switch_on FROM room_assignments
        WHERE boarder_id=? AND billing_switch_on IS NOT NULL",[$client['id']]);
    $today = new DateTimeImmutable('today');
    $insertedShared = false;
    foreach ($rows as &$row) {
        $row['balance_cents'] = max(0, moneyCents((string)$row['amount']) - moneyCents((string)$row['paid']));
        $row['included'] = !$row['settled_on'] && (int)$row['billing_stay'] === (int)$client['billing_stay'];
        if ($row['included'] && $row['billing_type'] === 'per_room' && (int)$row['room_id'] !== (int)($active['room_id'] ?? 0)) {
            [$start,$end] = billPeriod($row);
            foreach ($priorShared as $prior) {
                if ((int)$prior['room_id'] !== (int)$row['room_id'] || $end->format('Y-m-d') < $prior['assigned_at'] || $start->format('Y-m-d') >= $prior['billing_switch_on']) continue;
                $period = min($end->format('Y-m-d'),date('Y-m-d'));
                $historic = roomCurrentBill($pdo,(int)$row['room_id'],$period);
                if ($historic && $historic['due']) {
                    $row['amount'] = decimalMoney($historic['amount']);
                    $row['paid'] = decimalMoney($historic['paid']);
                    $row['balance_cents'] = $historic['balance'];
                }
                break;
            }
        }
        if ($row['included'] && $shared && (int)$row['room_id'] === (int)$active['room_id']) {
            $row['included'] = false;
            [$start,$end] = billPeriod($row);
            if (!$insertedShared && $shared['due'] && $start <= $today && $today <= $end) {
                $row['amount'] = decimalMoney($shared['amount']);
                $row['paid'] = decimalMoney($shared['paid']);
                $row['balance_cents'] = $shared['balance'];
                $row['due_date'] = $shared['due'];
                $row['billing_cycle_start'] = $shared['billing_cycle_start'];
                $row['payment_month'] = $shared['payment_month'];
                $row['included'] = true;
                $insertedShared = true;
            }
        }
    }
    unset($row);
    $open = array_filter($rows, static fn($row) => $row['included'] && $row['balance_cents'] > 0);
    if ($open) {
        $firstDue = min(array_column($open, 'due_date'));
        foreach ($rows as &$row) {
            $row['upcoming'] = $row['included'] && $row['due_date'] > $firstDue;
        }
        unset($row);
    }
    $preview = nextUnpaidBillPreview($client, $active, array_filter($rows, static fn($row) => (int)$row['billing_stay'] === (int)$client['billing_stay']), $today);
    if ($preview) {
        $preview['included'] = false;
        array_unshift($rows, $preview);
    }
    return $rows;
}

function clientBillStatus(array $bill, DateTimeImmutable $today): array
{
    if (!empty($bill['preview'])) return ['Upcoming','upcoming'];
    if ($bill['balance_cents'] === 0) return ['Paid','paid'];
    if ($bill['settled_on']) return ['Settled','settled'];
    if ($overdue = billOverdueLabel($bill['due_date'], $today)) return [$overdue,'overdue'];
    [$start] = billPeriod($bill);
    return $start > $today || !empty($bill['upcoming']) ? ['Upcoming','upcoming'] : ['Unpaid','unpaid'];
}

function renderPaymentPeriod(DateTimeImmutable $start, DateTimeImmutable $end): void
{
    ?>
    <time datetime="<?= e($start->format('Y-m-d')) ?>"><?= e($start->format('M j')) ?></time> - <time datetime="<?= e($end->format('Y-m-d')) ?>"><?= e($end->format('M j')) ?></time>
    <?php
}

function renderClientBillList(array $bills, ?int $currentRoom, bool $groupMonths=true): void
{
    if (!$bills) { echo '<p class="muted">No bills yet.</p>'; return; }
    $today = new DateTimeImmutable('today');
    $group = null;
    foreach ($bills as $bill) {
        [$start, $end] = billPeriod($bill);
        $month = $start->format('F Y');
        if ($groupMonths && $group !== $month) {
            if ($group !== null) echo '</ul>';
            echo '<h3 class="client-bill-month">'.e($month).'</h3><ul class="client-bill-list">';
        } elseif ($group === null) echo '<ul class="client-bill-list">';
        $group = $month;
        $room = $bill['room_name'] ?: (isset($bill['room_id']) ? 'Room #'.(int)$bill['room_id'] : 'Room unavailable');
        $previous = $currentRoom && $bill['room_id'] && (int)$bill['room_id'] !== $currentRoom;
        ?>
        <li class="client-bill-line">
            <div><strong><?= e($room) ?></strong>
                <?php if ($groupMonths): ?>
                    <small><?= e($start->format('M j, Y').' to '.$end->format('M j, Y')) ?></small>
                <?php else: ?>
                    <small><strong>Billing period</strong><br><?php renderPaymentPeriod($start, $end); ?></small>
                <?php endif; ?>
                <small>Due <?= e((new DateTimeImmutable($bill['due_date']))->format('M j, Y')) ?></small>
                <?php if ($previous): ?><small>Bill for <?= e($room) ?> (previous room)</small><?php endif; ?></div>
            <div><?php if (!$groupMonths): ?><small>Total</small><?php endif; ?><strong><?= peso($bill['amount']) ?></strong>
                <?php if ($groupMonths): [$status, $tone] = clientBillStatus($bill, $today); ?>
                    <span class="badge <?= e($tone) ?>"><?= e($status) ?></span>
                <?php endif; ?>
                <?php if ($bill['balance_cents'] > 0 && $bill['balance_cents'] !== moneyCents((string)$bill['amount']) && !$bill['settled_on']): ?>
                    <small><?= peso(decimalMoney($bill['balance_cents'])) ?> remaining</small>
                <?php endif; ?></div>
        </li>
        <?php
    }
    echo '</ul>';
}

function renderSharedPaymentCard(array $room, array $bill, ?string $advanceStart=null): void
{
    $row = [
        'room_id'=>$room['id'], 'room_name'=>$room['room_name'],
        'billing_cycle_start'=>$bill['billing_cycle_start'] ?? $advanceStart,
        'payment_month'=>$bill['payment_month'],
        'due_date'=>$bill['due'] ?? (new DateTimeImmutable($advanceStart))->modify('+30 days')->format('Y-m-d'),
        'amount'=>decimalMoney($bill['amount']), 'balance_cents'=>$bill['balance'], 'settled_on'=>null
    ];
    renderClientBillList([$row], (int)$room['id'], false);
}
