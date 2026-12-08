<?php
require_once __DIR__.'/includes/app.php';
require_once __DIR__.'/includes/dashboard_data.php';
requireLogin();
if (!userCan('view_dashboard')) {
    if (userCan('manage_clients') || userCan('collect_payments')) redirect('boarders/index.php');
    if (userCan('manage_rooms')) redirect('rooms/index.php');
    if (userCan('manage_bookings')) redirect('bookings/index.php');
    redirect('account/profile.php');
}
$viewer = currentUser();
$canViewRevenue = ($viewer['role'] ?? '') === 'admin';
[$range, $start, $end, $previous, $today] = dashboardRange($_GET);
$ranges = ['this_month'=>'This Month', 'last_month'=>'Last Month', 'this_year'=>'This Year', 'custom'=>'Custom'];
if (textValue($_GET, 'export') === 'csv' && !$canViewRevenue) failPage('Access denied.', 403);
if ($canViewRevenue && (!in_array(textValue($_GET, 'view'), ['due','activity'], true) || textValue($_GET, 'export') === 'csv')) {
    require __DIR__.'/includes/sales_overview.php';
    exit;
}
$activityTypes = [''=>'All actions', 'create'=>'Create', 'update'=>'Update', 'delete'=>'Delete', 'payment'=>'Payment', 'login'=>'Login'];
$activityFilter = textValue($_GET, 'activity');
if (!array_key_exists($activityFilter, $activityTypes)) $activityFilter = '';
$view = textValue($_GET, 'view');
if (!in_array($view, ['due', 'activity'], true)) $view = '';
$page = min(1000, max(1, validId($_GET['page'] ?? 1)));
$offset = ($page - 1) * 50;
$from = $start->format('Y-m-d');
$to = $end->modify('-1 day')->format('Y-m-d');
$baseParams = ['range'=>$range, 'activity'=>$activityFilter];
if ($range === 'custom') $baseParams += ['from'=>$from, 'to'=>$to];
$dashboardUrl = static fn (array $params=[]): string => 'dashboard.php?'.http_build_query($params + $baseParams);
$dueItems = [];
if ($view !== 'activity') {
    syncAllBilling($pdo);
    [$dueItems, $dueSummary] = dashboardDueItems($pdo, $from, $to, $today->format('Y-m-d'), $view === 'due' ? $offset+51 : 8);
}
$dueRows = array_filter(
    array_slice($dueItems, $view === 'due' ? $offset : 0, $view === 'due' ? 50 : 8),
    static fn(array $item): bool => !empty($item['billed_room_name'])
);
$events = $view === 'due' ? [] : dashboardActivity($pdo, $activityFilter, $viewer, $view === 'activity' ? 51 : 10, $view === 'activity' ? $offset : 0);
$hasNext = $view === 'due' ? count($dueItems) > $offset+50 : count($events) > 50;
$monthly = $range === 'this_year' || $start->diff($end)->days > 62;
$revenue = $view === '' && $canViewRevenue ? dashboardRevenue($pdo, $start, $end, $previous, $monthly) : null;
$activityIcons = [
    'create'=>'M12 5v14M5 12h14',
    'update'=>'M12 20h9M4 17l-1 4 4-1L20 7l-3-3z',
    'delete'=>'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
    'payment'=>'M3 7h18v11H3zM3 11h18M7 15h3',
    'login'=>'M10 4H4v16h6m-2-8h12m-4-4 4 4-4 4',
];
if (!$view) {
    if ($revenue) {
        $cards = [['Pending', peso($dueSummary['pending_amount'])]];
    } else {
        $clients = dbOne($pdo, 'SELECT COUNT(*) AS total FROM boarders WHERE deleted_at IS NULL');
        $rooms = dbOne($pdo, 'SELECT COUNT(*) AS total FROM rooms WHERE deleted_at IS NULL');
        $cards = [['Pending bills', number_format($dueSummary['pending_count'])],
            ['Boarders', number_format($clients['total'])], ['Rooms', number_format($rooms['total'])]];
    }
}
pageStart('Sales Overview', false, false, topbarTitle: true);
?>
<link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/dashboard.css?v=<?= filemtime(__DIR__.'/assets/css/dashboard.css') ?>">
<div class="dashboard-data" data-dashboard>
<?php if (!$view): ob_start(); ?>
    <form method="get" class="dashboard-filter" data-dashboard-range>
        <input type="hidden" name="activity" value="<?= e($activityFilter) ?>">
        <label class="sr-only" for="dashboard-range">Date range</label>
        <select id="dashboard-range" name="range">
            <?php foreach ($ranges as $key=>$label): ?><option value="<?= e($key) ?>" <?= $range === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <div class="dashboard-dates">
            <label>From <input type="date" name="from" value="<?= e($from) ?>"></label>
            <label>To <input type="date" name="to" value="<?= e($to) ?>"></label>
        </div>
        <button type="submit" class="btn btn-secondary" data-custom-apply>Apply</button>
        <noscript><button type="submit" class="btn btn-secondary">Apply</button></noscript>
    </form>
    <?php $rangeForm = ob_get_clean(); ?>
    <?php if (!$revenue): ?><?= $rangeForm ?><?php endif; ?>
    <section class="dashboard-metrics" aria-label="Summary">
        <?php if ($revenue): ?>
            <?php $change = $revenue['previous'] > 0 ? ($revenue['total'] / $revenue['previous'] - 1) * 100 : null; ?>
            <article class="dashboard-metric dashboard-metric-primary">
                <h2>Total revenue</h2>
                <span class="dashboard-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 19V5m0 14h16M8 14l4-4 3 2 5-6"/></svg></span>
                <strong><?= peso($revenue['total']) ?></strong>
                <span class="dashboard-revenue-change" data-trend="<?= $change < 0 ? 'down' : ($change > 0 ? 'up' : 'flat') ?>">
                    <?php if ($change === null): ?><?= $revenue['total'] > 0 ? 'No prior revenue' : '—' ?>
                    <?php else: ?><?= $change > 0 ? '↑ ' : ($change < 0 ? '↓ ' : '') ?><?= number_format(abs($change), 1) ?>% vs prior period<?php endif; ?>
                </span>
                <div class="dashboard-sparkline"><canvas data-dashboard-sparkline aria-hidden="true"></canvas></div>
            </article>
            <article class="dashboard-metric"><h2>Payments received</h2><span class="dashboard-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18m-14 4h3"/></svg></span><strong><?= number_format($revenue['count']) ?></strong></article>
        <?php endif; ?>
        <?php foreach ($cards as [$label, $value]): ?>
            <article class="dashboard-metric">
                <h2><?= e($label) ?></h2>
                <span class="dashboard-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/></svg></span>
                <strong><?= e($value) ?></strong>
            </article>
        <?php endforeach; ?>
    </section>
    <?php if ($revenue): ?>
        <div class="dashboard-lists dashboard-revenue-layout">
        <section class="dashboard-panel" aria-labelledby="revenue-chart-title">
            <header class="dashboard-panel-heading">
                <h2 id="revenue-chart-title">Revenue</h2>
                <div class="dashboard-panel-controls dashboard-revenue-controls">
                    <?= $rangeForm ?>
                    <button type="button" class="btn btn-secondary" data-revenue-payments data-start="<?= e($from) ?>" data-end="<?= e($to) ?>">View payments</button>
                </div>
            </header>
            <?php if ($revenue['count'] > 0): ?>
            <div class="dashboard-chart" data-chart-region>
                <div class="dashboard-chart-loading" data-chart-loading role="status" hidden>Loading chart…</div>
                <canvas data-dashboard-chart role="img" aria-label="Revenue by <?= $monthly ? 'month' : 'day' ?>"></canvas>
            </div>
            <details class="dashboard-chart-data">
                <summary>View chart data</summary>
                <dl><?php foreach ($revenue['series'] as $point): ?><div><dt><?= e($point['label']) ?></dt><dd><?= peso($point['amount']) ?></dd></div><?php endforeach; ?></dl>
            </details>
            <?php else: ?>
                <p class="dashboard-empty dashboard-chart-empty">No payments this period.</p>
            <?php endif; ?>
            <script type="application/json" id="dashboard-revenue-data"><?= json_encode($revenue['series'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
        </section>
    <?php endif; ?>
<?php else: ?>
    <a class="dashboard-back" href="<?= e($dashboardUrl()) ?>">← Dashboard</a>
<?php endif; ?>

<?php if (!$revenue): ?><div class="dashboard-lists<?= $view ? ' dashboard-single-list' : '' ?>"><?php endif; ?>
    <?php if ($view === 'due' || (!$view && $dueRows)): ?>
        <section class="dashboard-panel" aria-labelledby="due-title">
            <header class="dashboard-panel-heading"><h2 id="due-title">Due Dates</h2>
            </header>
            <?php if (!$dueRows): ?><p class="dashboard-empty">Nothing due.</p><?php else: ?>
                <ul class="dashboard-list"<?= !$view ? ' tabindex="0" aria-labelledby="due-title"' : '' ?>>
                    <?php foreach ($dueRows as $item):
                        $roomName = $item['billed_room_name'];
                        $dueDate = new DateTimeImmutable($item['due_date']);
                    ?>
                        <li class="dashboard-room-due">
                            <?php if (userCan('collect_payments')): ?><a href="<?= APP_BASE ?>/payments/index.php?<?= $item['room_id'] ? 'room_id='.(int)$item['room_id'] : 'boarder_id='.(int)$item['boarder_id'] ?>"><?php else: ?><div><?php endif; ?>
                                <strong><?= e($roomName) ?></strong>
                                <time datetime="<?= e($item['due_date']) ?>"><?= e($dueDate->format('M j, Y')) ?></time>
                            <?php if (userCan('collect_payments')): ?></a><?php else: ?></div><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php if ($view !== 'due'): ?>
        <section class="dashboard-panel" aria-labelledby="activity-title">
            <header class="dashboard-panel-heading">
                <h2 id="activity-title">Activity Logs</h2>
                <div class="dashboard-panel-controls">
                    <form method="get" data-dashboard-activity>
                        <input type="hidden" name="range" value="<?= e($range) ?>">
                        <?php if ($range === 'custom'): ?><input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="to" value="<?= e($to) ?>"><?php endif; ?>
                        <?php if ($view): ?><input type="hidden" name="view" value="activity"><?php endif; ?>
                        <label class="sr-only" for="dashboard-activity">Action type</label>
                        <select id="dashboard-activity" name="activity">
                            <?php foreach ($activityTypes as $key=>$label): ?><option value="<?= e($key) ?>" <?= $activityFilter === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                        </select>
                        <noscript><button type="submit">Apply</button></noscript>
                    </form>
                    <?php if (!$view): ?>
                        <?php $activityUrl = $canViewRevenue ? APP_BASE.'/admin/audits/index.php?'.http_build_query(['type'=>$activityFilter]) : $dashboardUrl(['view'=>'activity']); ?>
                        <a href="<?= e($activityUrl) ?>">View all</a>
                    <?php endif; ?>
                </div>
            </header>
            <?php if (!$events): ?><p class="dashboard-empty">No activity.</p><?php else: ?>
                <ul class="dashboard-list"<?= !$view ? ' tabindex="0" aria-labelledby="activity-title"' : '' ?>>
                    <?php foreach (array_slice($events, 0, $view ? 50 : 10) as $event): ?>
                        <?php $eventTime = new DateTimeImmutable($event['created_at']); ?>
                        <li class="dashboard-activity-row">
                            <span class="dashboard-activity-icon dashboard-action-<?= e($event['activity_type']) ?>" aria-hidden="true">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="<?= e($activityIcons[$event['activity_type']]) ?>"/></svg>
                            </span>
                            <div class="dashboard-row-main"><strong><?= e(dashboardActivityText($event)) ?></strong><span><?= e($event['actor'] ?? ($event['action'] === 'submitted' ? 'Public guest' : 'System')) ?></span></div>
                            <time datetime="<?= e($eventTime->format(DATE_ATOM)) ?>" title="<?= e($eventTime->format('M j, Y · g:i A')) ?>"><?= e(dashboardRelativeTime($eventTime)) ?></time>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php if ($view && ($page > 1 || $hasNext)): ?>
    <nav class="dashboard-pagination" aria-label="Pages">
        <?php if ($page > 1): ?><a href="<?= e($dashboardUrl(['view'=>$view, 'page'=>$page-1])) ?>">Previous</a><?php endif; ?>
        <?php if ($hasNext && $page < 1000): ?><a href="<?= e($dashboardUrl(['view'=>$view, 'page'=>$page+1])) ?>">Next</a><?php endif; ?>
    </nav>
<?php endif; ?>
</div>
<?php if ($revenue): ?>
<dialog class="collection-dialog" aria-labelledby="collection-title" data-month-payments-dialog data-endpoint="<?= APP_BASE ?>/dashboard_payments.php">
    <div class="collection-dialog-heading">
        <h2 id="collection-title">Payments</h2>
        <button type="button" class="btn btn-secondary collection-close" data-collection-close aria-label="Close payments"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button>
    </div>
    <div data-month-payments-body></div>
</dialog>
<script src="<?= APP_BASE ?>/assets/vendor/chart.umd.min.js?v=4.5.1" defer></script>
<?php endif; ?>
<script src="<?= APP_BASE ?>/assets/js/dashboard-revenue.js?v=<?= filemtime(__DIR__.'/assets/js/dashboard-revenue.js') ?>" defer></script>
<?php pageEnd(); ?>
