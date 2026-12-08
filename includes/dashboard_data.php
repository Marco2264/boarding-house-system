<?php
function dashboardRange(array $query): array {
    $today = new DateTimeImmutable('today');
    $month = $today->modify('first day of this month');
    $year = $today->setDate((int)$today->format('Y'), 1, 1);
    $range = textValue($query, 'range');
    $start = $month;
    $end = $month->modify('+1 month');
    $previous = $month->modify('-1 month');
    if ($range === 'last_month') {
        [$start, $end, $previous] = [$previous, $month, $previous->modify('-1 month')];
    } elseif ($range === 'this_year') {
        [$start, $end, $previous] = [$year, $year->modify('+1 year'), $year->modify('-1 year')];
    } elseif ($range === 'custom') {
        $from = textValue($query, 'from');
        $to = textValue($query, 'to');
        if (validDate($from) && validDate($to) && $from <= $to) {
            $candidate = new DateTimeImmutable($from);
            $last = new DateTimeImmutable($to);
            $days = (int)$candidate->diff($last)->days + 1;
            if ($days <= 366) {
                $start = $candidate;
                $end = $last->modify('+1 day');
                $previous = $start->modify("-$days days");
            } else {
                $range = 'this_month';
            }
        } else {
            $range = 'this_month';
        }
    } else {
        $range = 'this_month';
    }
    return [$range, $start, $end, $previous, $today];
}

function dashboardRevenue(PDO $pdo, DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $previous, bool $monthly): array {
    $format = $monthly ? '%Y-%m' : '%Y-%m-%d';
    // Receipts represent collected rent, including partial payments. Change and voided receipts are excluded.
    $rows = dbAll($pdo, "SELECT DATE_FORMAT(paid_on, ?) AS bucket,
        SUM(amount-refunded_amount) AS total, SUM(amount>refunded_amount) AS payment_count
        FROM payment_transactions WHERE voided_at IS NULL AND paid_on>=? AND paid_on<?
        GROUP BY bucket", [$format, $start->format('Y-m-d'), $end->format('Y-m-d')]);
    $totals = array_column($rows, 'total', 'bucket');
    $previousTotal = dbOne($pdo, 'SELECT COALESCE(SUM(amount-refunded_amount),0) AS total
        FROM payment_transactions WHERE voided_at IS NULL AND paid_on>=? AND paid_on<?',
        [$previous->format('Y-m-d'), $start->format('Y-m-d')]);
    $series = [];
    $cursor = $monthly ? $start->modify('first day of this month') : $start;
    while ($cursor < $end) {
        $series[] = [
            'label'=>$cursor->format($monthly ? 'M Y' : 'M j'),
            'amount'=>(float)($totals[$cursor->format($monthly ? 'Y-m' : 'Y-m-d')] ?? 0),
        ];
        $cursor = $cursor->modify($monthly ? 'first day of next month' : '+1 day');
    }
    return [
        'total'=>array_sum($totals), 'previous'=>(float)$previousTotal['total'],
        'count'=>array_sum(array_column($rows, 'payment_count')), 'series'=>$series,
    ];
}

function dashboardDueItems(PDO $pdo, string $from, string $to, string $today, int $limit): array {
    $statement = $pdo->prepare("SELECT bills.*,
        SUM(CASE WHEN due_date BETWEEN ? AND ? THEN balance ELSE 0 END) OVER () AS pending_amount,
        SUM(CASE WHEN due_date BETWEEN ? AND ? AND due_date<? THEN balance ELSE 0 END) OVER () AS overdue_amount,
        SUM(due_date BETWEEN ? AND ?) OVER () AS pending_count,
        SUM(due_date BETWEEN ? AND ? AND due_date<?) OVER () AS overdue_count
        FROM (SELECT p.id, p.id AS bill_id, p.due_date, p.boarder_id, NULL AS room_id,
        p.billing_cycle_start, p.payment_month, billed.room_name AS billed_room_name,
        b.full_name AS name, p.amount-COALESCE(t.paid,0) AS balance
        FROM payments p JOIN boarders b ON b.id=p.boarder_id AND b.billing_stay=p.billing_stay
        LEFT JOIN room_assignments a ON a.boarder_id=b.id AND a.status='active'
        LEFT JOIN rooms r ON r.id=a.room_id
        LEFT JOIN rooms billed ON billed.id=p.room_id
        LEFT JOIN (SELECT payment_id,SUM(amount-refunded_amount) AS paid
            FROM payment_transactions WHERE voided_at IS NULL GROUP BY payment_id) t ON t.payment_id=p.id
        WHERE p.due_date IS NOT NULL AND p.settled_on IS NULL AND b.deleted_at IS NULL
            AND (COALESCE(r.billing_type,'per_occupant')<>'per_room' OR NOT (p.room_id <=> a.room_id))
            AND p.amount>COALESCE(t.paid,0)) bills
        ORDER BY due_date, id LIMIT ?");
    foreach ([$from,$to,$from,$to,$today,$from,$to,$from,$to,$today] as $index=>$value) {
        $statement->bindValue($index + 1, $value);
    }
    $statement->bindValue(11, $limit, PDO::PARAM_INT);
    $statement->execute();
    $items = $statement->fetchAll();
    $summary = array_intersect_key($items[0] ?? [], array_flip(['pending_amount','overdue_amount','pending_count','overdue_count']));
    $summary += ['pending_amount'=>0, 'overdue_amount'=>0, 'pending_count'=>0, 'overdue_count'=>0];
    $rooms = dbAll($pdo, "SELECT r.id, r.room_name FROM rooms r WHERE r.billing_type='per_room'
        AND r.deleted_at IS NULL AND EXISTS (SELECT 1 FROM room_assignments a WHERE a.room_id=r.id AND a.status='active')");
    foreach ($rooms as $room) {
        $bill = roomCurrentBill($pdo, (int)$room['id']);
        if (!$bill || !$bill['due'] || $bill['balance'] <= 0) continue;
        $items[] = [
            'id'=>$room['id'], 'bill_id'=>$bill['bill_id'], 'name'=>$room['room_name'], 'room_id'=>$room['id'], 'boarder_id'=>null,
            'due_date'=>$bill['due'], 'balance'=>decimalMoney($bill['balance']),
            'billing_cycle_start'=>$bill['billing_cycle_start'], 'payment_month'=>$bill['payment_month'], 'billed_room_name'=>$room['room_name'],
        ];
        if ($bill['due'] >= $from && $bill['due'] <= $to) {
            ++$summary['pending_count'];
            $summary['pending_amount'] += $bill['balance'] / 100;
            if ($bill['due'] < $today) {
                ++$summary['overdue_count'];
                $summary['overdue_amount'] += $bill['balance'] / 100;
            }
        }
    }
    usort($items, static fn ($a, $b) => [$a['due_date'], $a['id']] <=> [$b['due_date'], $b['id']]);
    return [array_slice($items, 0, $limit), $summary];
}

function dashboardDueLabel(DateTimeImmutable $today, string $date): array {
    $days = (int)$today->diff(new DateTimeImmutable($date))->format('%r%a');
    $interval = abs($days).' '.(abs($days) === 1 ? 'day' : 'days');
    return match (true) {
        $days < 0 => [billOverdueLabel($date, $today), '', 'overdue'],
        $days === 0 => ['Due Today', 'Today', 'today'],
        $days <= 7 => ['Due Soon', 'Due in '.$interval, 'soon'],
        default => ['Upcoming', 'Due in '.$interval, 'upcoming'],
    };
}

function dashboardActivity(PDO $pdo, string $filter, array $viewer, int $limit, int $offset): array {
    $type = "CASE
        WHEN a.action IN ('login','logout') THEN 'login'
        WHEN a.action IN ('receipt_recorded','advance_payment','payment') THEN 'payment'
        WHEN a.action IN ('deleted','removed','delete') THEN 'delete'
        WHEN a.action IN ('created','submitted','assigned','booking_checkin','charge_created','create') THEN 'create'
        ELSE 'update' END";
    // Staff see their own entries. Administrators also see other users and public events.
    $statement = $pdo->prepare("SELECT a.action,a.entity_type,a.details,a.created_at,u.name AS actor,$type AS activity_type
        FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id
        WHERE (?=1 OR a.user_id=?) AND (?='' OR $type=?)
            AND NOT EXISTS (SELECT 1 FROM history_hidden h WHERE h.audit_log_id=a.id AND h.user_id=?)
        ORDER BY a.created_at DESC,a.id DESC LIMIT ? OFFSET ?");
    $statement->bindValue(1, (int)($viewer['role']==='admin'), PDO::PARAM_INT);
    $statement->bindValue(2, (int)$viewer['id'], PDO::PARAM_INT);
    $statement->bindValue(3, $filter);
    $statement->bindValue(4, $filter);
    $statement->bindValue(5, (int)$viewer['id'], PDO::PARAM_INT);
    $statement->bindValue(6, $limit, PDO::PARAM_INT);
    $statement->bindValue(7, $offset, PDO::PARAM_INT);
    $statement->execute();
    return $statement->fetchAll();
}

function dashboardActivityText(array $event): string {
    $details = json_decode($event['details'] ?? '', true);
    if (!empty($details['description']) && is_string($details['description'])) return $details['description'];
    $action = $event['action'];
    if ($event['activity_type'] === 'payment') {
        $amount = $details['amount'] ?? $details['amount_given'] ?? null;
        return 'Recorded payment'.(is_numeric($amount) ? ' '.peso($amount) : '');
    }
    $subject = match ($event['entity_type']) {
        'boarder'=>'boarder', 'assignment'=>'room assignment',
        'configuration'=>'settings', default=>str_replace('_', ' ', $event['entity_type']),
    };
    return match ($action) {
        'assigned'=>'Assigned boarder to room', 'ended'=>'Ended room assignment', 'booking_checkin'=>'Checked in booking',
        'created'=>'Created '.$subject, 'updated'=>'Updated '.$subject, 'deleted'=>'Deleted '.$subject,
        'submitted'=>'Submitted booking', 'charge_created'=>'Created rent bill',
        default=>ucfirst(str_replace('_', ' ', $action)).' · '.ucfirst($subject),
    };
}

function dashboardRelativeTime(DateTimeImmutable $time): string {
    $seconds = max(0, time() - $time->getTimestamp());
    if ($seconds < 60) return 'Just now';
    foreach ([86400=>'day',3600=>'hour',60=>'minute'] as $unit=>$label) {
        if ($seconds < $unit) continue;
        $count = intdiv($seconds, $unit);
        return $count.' '.$label.($count === 1 ? '' : 's').' ago';
    }
    return 'Just now';
}
