<?php
if (!defined('APP_BASE')) exit;
$from = $start->format('Y-m-d');
$to = $end->modify('-1 day')->format('Y-m-d');
$search = textValue($_GET, 'q');
$args = [$from, $end->format('Y-m-d')];
$sql = 'SELECT t.id, b.full_name, r.room_name, t.paid_on,
    CASE WHEN t.remarks IN (\'Advance payment\',\'Next due payment\') OR t.paid_on < p.billing_cycle_start THEN \'Advance payment\' ELSE \'Room payment\' END AS payment_type,
    t.amount AS gross, t.refunded_amount AS refunds, t.amount-t.refunded_amount AS net
    FROM payment_transactions t
    JOIN payments p ON p.id=t.payment_id
    JOIN boarders b ON b.id=p.boarder_id
    LEFT JOIN rooms r ON r.id=p.room_id
    WHERE t.voided_at IS NULL AND t.paid_on >= ? AND t.paid_on < ?';
if ($search !== '') {
    $term = '%'.strtr($search, ['!'=>'!!', '%'=>'!%', '_'=>'!_']).'%';
    $sql .= " AND (b.full_name LIKE ? ESCAPE '!' OR r.room_name LIKE ? ESCAPE '!' OR CAST(t.id AS CHAR) = ?)";
    array_push($args, $term, $term, $search);
}
$sales = dbAll($pdo, $sql.' ORDER BY t.paid_on DESC,t.id DESC', $args);
$columns = ['Payment ID', 'Boarder name', 'Room', 'Payment type', 'Payment date', 'Amount paid', 'Refunded', 'Net sales'];
$totals = ['gross'=>0, 'refunds'=>0, 'net'=>0];
foreach ($sales as $row) {
    foreach (array_keys($totals) as $key) $totals[$key] += moneyCents((string)$row[$key]);
}
$params = ['range'=>$range];
if ($search !== '') $params['q'] = $search;
if ($range === 'custom') $params += ['from'=>$from,'to'=>$to];
if (textValue($_GET, 'export') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sales-overview-'.$from.'-'.$to.'.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    $safeText = static fn(string $text): string =>
        preg_match('/^(?:[\t\r\n]|[\x00-\x20]*[=+@-])/', $text) ? "'".$text : $text;
    fputcsv($out, array_merge(array_slice($columns,0,5), ['Amount paid (PHP)', 'Refunded (PHP)', 'Net sales (PHP)']), ',', '"', '');
    foreach ($sales as $row) {
        fputcsv($out, [$row['id'], $safeText($row['full_name']), $safeText($row['room_name'] ?? 'Room unavailable'),
            $row['payment_type'], $row['paid_on'], $row['gross'], $row['refunds'], $row['net']], ',', '"', '');
    }
    fputcsv($out, array_merge(['Total', '', '', '', ''], array_values(array_map('decimalMoney', $totals))), ',', '"', '');
    fclose($out);
    return;
}
pageStart('Sales Overview', false, false, topbarTitle: true);
$today = new DateTimeImmutable('today');
$monthlyRevenue = dbOne($pdo, 'SELECT COALESCE(SUM(amount - refunded_amount), 0) AS amount
    FROM payment_transactions WHERE voided_at IS NULL AND paid_on >= ? AND paid_on <= ?',
    [$today->format('Y-m-01'), $today->format('Y-m-d')]);
$monthly = $range === 'this_year' || $start->diff($end)->days > 62;
$format = $monthly ? 'Y-m' : 'Y-m-d';
$series = [];
$first = $monthly ? $start->modify('first day of this month') : $start;
for ($day = $first; $day < $end; $day = $day->modify($monthly ? '+1 month' : '+1 day')) {
    $series[$day->format($format)] = ['label'=>$day->format($monthly ? 'M Y' : 'M j'), 'amount'=>0];
}
foreach ($sales as $row) {
    $key = $monthly ? substr($row['paid_on'], 0, 7) : $row['paid_on'];
    $series[$key]['amount'] += (float)$row['net'];
}
?>
<link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/dashboard.css?v=<?= filemtime(__DIR__.'/../assets/css/dashboard.css') ?>">
<div class="dashboard-data sales-dashboard" data-dashboard>
    <section class="dashboard-panel sales-revenue-panel" aria-label="Revenue summary">
        <div class="sales-brand-stage" aria-hidden="true">
            <canvas class="gravity-stars"></canvas>
            <div class="sales-brand-lockup">
                <?php if ($logo = systemImageUrl('logo')): ?>
                    <img src="<?= e($logo) ?>" alt="" width="54" height="54">
                <?php else: ?>
                    <svg width="54" height="54" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/></svg>
                <?php endif; ?>
                <span><?= e(systemName()) ?></span>
            </div>
        </div>
        <div class="sales-revenue-chart">
        <header class="dashboard-panel-heading">
            <div><h2>Monthly revenue</h2><strong><?= peso($monthlyRevenue['amount']) ?></strong></div>
            <select class="sales-chart-type" data-chart-type aria-label="Chart type">
                <option value="bar">Bar chart</option>
                <option value="line">Line chart</option>
            </select>
        </header>
        <div class="dashboard-chart"><canvas data-dashboard-chart data-series-label="Net sales" role="img" aria-label="Net sales after refunds over the selected period"></canvas></div>
        <script type="application/json" id="dashboard-revenue-data"><?= json_encode(array_values($series), JSON_HEX_TAG) ?></script>
        </div>
    </section>
</div>
<section class="system-directory" aria-label="Sales overview">
    <div class="table-card">
        <form method="get" class="sales-toolbar">
            <input type="search" name="q" value="<?= e($search) ?>" aria-label="Search by boarder, room, or payment ID" placeholder="Search by boarder, room, or payment ID">
            <div class="sales-period-control">
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M3 4h18l-7 8v7l-4 2v-9z"/></svg>
            <select name="range" id="sales-period" aria-label="Filter by date range">
                <?php foreach ($ranges as $key=>$label): ?><option value="<?= e($key) ?>" <?= $range === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
            </div>
            <button class="btn" type="submit">Apply</button>
            <a class="btn btn-secondary" href="?<?= e(http_build_query($params + ['export'=>'csv'])) ?>">Export CSV</a>
            <div class="sales-toolbar-dates" data-sales-dates>
                <label data-sales-date>From <input type="date" name="from" value="<?= e($from) ?>"></label>
                <label data-sales-date>To <input type="date" name="to" value="<?= e($to) ?>"></label>
            </div>
        </form>
        <div class="table-wrap"><table aria-label="Rent payments">
            <thead><tr><?php foreach ($columns as $column): ?><th scope="col"><?= e($column) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
                <?php if (!$sales): ?><tr><td colspan="8">No rent payments in this period.</td></tr><?php endif; ?>
                <?php foreach ($sales as $row): ?>
                    <tr>
                        <td><?= (int)$row['id'] ?></td>
                        <td><?= e($row['full_name']) ?></td>
                        <td><?= e($row['room_name'] ?? 'Room unavailable') ?></td>
                        <td><?= e($row['payment_type']) ?></td>
                        <td><?= e($row['paid_on']) ?></td>
                        <td><?= peso($row['gross']) ?></td>
                        <td><?= peso($row['refunds']) ?></td>
                        <td><?= peso($row['net']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>
</section>
<script defer src="<?= APP_BASE ?>/assets/js/gravity-stars.js"></script>
<script src="<?= APP_BASE ?>/assets/js/sales-period.js"></script>
<script src="<?= APP_BASE ?>/assets/vendor/chart.umd.min.js" defer></script>
<script src="<?= APP_BASE ?>/assets/js/dashboard-revenue.js?v=<?= filemtime(__DIR__.'/../assets/js/dashboard-revenue.js') ?>" defer></script>
<?php pageEnd(); ?>
