<?php
require_once __DIR__.'/../../includes/app.php';
require_once __DIR__.'/../../includes/activity_log_query.php';
require_once __DIR__.'/detail_fields.php';
requireRole('admin');
header('Cache-Control: no-store');

$filters = activityLogFilters($_GET);
$settingsPane = textValue($_GET, 'settings') === '1';
$viewer = (int)currentUser()['id'];
$perPage = $filters['per_page'];
$total = (int)activityLogStatement($pdo, $filters, $viewer, count:true)->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($pages, max(1, validId($_GET['page'] ?? null)));
$offset = ($page-1)*$perPage;
$entries = activityLogStatement($pdo, $filters, $viewer, $perPage, $offset)->fetchAll();
$users = dbAll($pdo, 'SELECT id,name,username FROM users ORDER BY name,id');
$columns = ['name'=>'User Name', 'email'=>'User Email', 'action'=>'Action', 'timestamp'=>'Timestamp', 'description'=>'Description'];
$types = activityLogTypes();
$base = APP_BASE.'/admin/audits/';
$context = $settingsPane ? ['settings'=>'1'] : [];
$params = activityLogQueryParams($filters) + $context;
$url = static fn (array $changes=[]): string => $base.'index.php?'.http_build_query($changes + $params);
$hasFilters = $filters['q'] !== '' || $filters['type'] !== '' || $filters['user'] > 0 || $filters['range'] !== '';
$today = date('Y-m-d');
pageStart('Activity Logs', false, false, $settingsPane, topbarTitle: true);
?>
<link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/activity-logs.css?v=<?= filemtime(__DIR__.'/../../assets/css/activity-logs.css') ?>">
<div class="activity-logs" data-activity-logs>
    <form method="get" action="<?= $base ?>index.php" class="activity-toolbar" data-log-filters role="search" aria-label="Filter activity logs">
        <?php if ($settingsPane): ?><input type="hidden" name="settings" value="1"><?php endif; ?>
        <input type="hidden" name="per_page" value="<?= $perPage ?>">
        <input type="hidden" name="sort" value="<?= e($filters['sort']) ?>">
        <input type="hidden" name="direction" value="<?= e($filters['direction']) ?>">
        <input type="search" name="q" value="<?= e($filters['q']) ?>" maxlength="150" placeholder="Search logs" aria-label="Search activity logs">
        <select name="type" aria-label="Action type">
            <option value="">All actions</option>
            <?php foreach ($types as $key=>$label): ?><option value="<?= e($key) ?>" <?= $key === $filters['type'] ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <select name="user" aria-label="User">
            <option value="">All users</option>
            <?php foreach ($users as $user): ?><option value="<?= (int)$user['id'] ?>" <?= (int)$user['id'] === $filters['user'] ? 'selected' : '' ?>><?= e($user['name'].' (@'.$user['username'].')') ?></option><?php endforeach; ?>
        </select>
        <select name="range" aria-label="Date range">
            <option value="">All dates</option>
            <?php foreach (['today'=>'Today', 'week'=>'Last 7 days', 'month'=>'This Month', 'custom'=>'Custom'] as $key=>$label): ?>
                <option value="<?= e($key) ?>" <?= $key === $filters['range'] ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="activity-mobile-sort">
            <label>Sort by <select data-log-sort-field>
                <?php foreach ($columns as $key=>$label): ?><option value="<?= e($key) ?>" <?= $key === $filters['sort'] ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></label>
            <label>Order <select data-log-sort-direction><option value="desc" <?= $filters['direction']==='desc' ? 'selected' : '' ?>>Descending</option><option value="asc" <?= $filters['direction']==='asc' ? 'selected' : '' ?>>Ascending</option></select></label>
        </div>
        <div class="activity-custom-range">
            <label>From <input type="date" name="from" value="<?= e($filters['from'] ?: $today) ?>"></label>
            <label>To <input type="date" name="to" value="<?= e($filters['to'] ?: $today) ?>"></label>
            <button class="btn btn-secondary" type="submit">Apply</button>
        </div>
        <noscript><button class="btn btn-secondary" type="submit">Apply filters</button></noscript>
        <a class="btn btn-secondary" data-log-export href="<?= $base ?>export.php?<?= e(http_build_query($params)) ?>">Export CSV</a>
        <a class="activity-clear" data-log-clear href="<?= $base ?>index.php<?= $settingsPane ? '?settings=1' : '' ?>" <?= $hasFilters ? '' : 'hidden' ?>>Clear filters</a>
    </form>

    <section data-log-results aria-label="Activity Logs" aria-busy="false">
        <?php $mobileCards = []; ?>
        <div class="activity-table-card">
            <table class="activity-table" role="table" aria-label="Activity log entries">
                <colgroup><col class="activity-col-id"><col class="activity-col-user"><col class="activity-col-email"><col class="activity-col-action"><col class="activity-col-time"><col class="activity-col-description"></colgroup>
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" class="record-number">ID</th>
                        <?php foreach ($columns as $key=>$label): ?>
                            <?php
                            $sorted = $filters['sort'] === $key;
                            $order = $sorted && $filters['direction'] === 'asc' ? 'ascending' : 'descending';
                            $nextOrder = $sorted && $filters['direction'] === 'asc' ? 'desc' : 'asc';
                            if (!$sorted && $key === 'timestamp') $nextOrder = 'desc';
                            ?>
                            <th scope="col" class="activity-<?= e($key) ?>" <?= $sorted ? 'aria-sort="'.$order.'"' : '' ?>>
                                <a data-log-nav data-log-sort="<?= e($key) ?>" href="<?= e($url(['sort'=>$key,'direction'=>$nextOrder])) ?>"><?= e($label) ?><?php if ($sorted): ?> <span aria-hidden="true"><?= $order === 'ascending' ? '↑' : '↓' ?></span><?php endif; ?></a>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody role="rowgroup" data-log-entries>
                    <?php if (!$entries): ?><tr role="row" class="activity-empty"><td colspan="6">No logs found.</td></tr><?php endif; ?>
                    <?php foreach ($entries as $entry): ?>
                        <?php
                        $id = (int)$entry['id'];
                        $name = activityLogActor($entry);
                        $username = $entry['username'] ? '@'.$entry['username'] : '';
                        $initials = '';
                        foreach (preg_split('/\s+/u', trim($name), 3) ?: [] as $part) {
                            if (mb_strlen($initials) >= 2) break;
                            $initials .= mb_substr($part, 0, 1);
                        }
                        $initials = mb_strtoupper($initials);
                        $email = filter_var($entry['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: '';
                        $description = $entry['description'] ?? '';
                        $details = json_decode($entry['details'] ?? '', true);
                        if (is_array($details)) unset($details['ip_address'], $details['description']);
                        $time = new DateTimeImmutable($entry['created_at']);
                        $mobileCards[] = ['title'=>$name, 'meta'=>['ID '.$id, $username], 'badge'=>$entry['action_label'], 'time'=>$time,
                            'description'=>$description, 'email'=>$email,
                            'ip'=>filter_var($entry['ip_address'] ?? '', FILTER_VALIDATE_IP) ?: ''];
                        ?>
                        <tr role="row" class="activity-row">
                            <td role="cell" class="record-number"><?= $id ?></td>
                            <td role="cell" class="activity-name">
                                <div class="activity-user">
                                    <span class="activity-initials" aria-hidden="true"><?= e($initials) ?></span>
                                    <div><strong><?= e($name) ?></strong><?php if ($username): ?><small><?= e($username) ?></small><?php endif; ?></div>
                                </div>
                            </td>
                            <td role="cell" class="activity-email"><?php if ($email): ?><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a><?php else: ?>—<?php endif; ?></td>
                            <td role="cell" class="activity-action"><span class="activity-action-label activity-type-<?= e($entry['action_type']) ?>"><?= e($entry['action_label']) ?></span></td>
                            <td role="cell" class="activity-timestamp">
                                <time datetime="<?= e($time->format(DATE_ATOM)) ?>"><?= e($time->format('Y-m-d H:i:s')) ?></time>
                                <button type="button" class="activity-expand" data-log-expand aria-expanded="false" aria-controls="activity-detail-<?= $id ?>">Details<span class="activity-visually-hidden"> for <?= e($name) ?></span></button>
                            </td>
                            <td role="cell" class="activity-description"><button type="button" data-log-expand aria-expanded="false" aria-controls="activity-detail-<?= $id ?>" title="<?= e($description) ?>"><?= e($description) ?></button></td>
                        </tr>
                        <tr role="row" class="activity-detail" id="activity-detail-<?= $id ?>" hidden>
                            <td role="cell" colspan="6">
                                <dl class="activity-detail-meta">
                                    <div><dt>Email</dt><dd><?php if ($email): ?><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a><?php else: ?>—<?php endif; ?></dd></div>
                                    <div><dt>Description</dt><dd><?= e($description) ?></dd></div>
                                </dl>
                                <?php if (is_array($details) && $details): auditEventDetails($details, $entry); endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tbody data-log-skeleton hidden aria-hidden="true">
                    <?php for ($row=0; $row<5; ++$row): ?><tr><td class="record-number"><span></span></td><?php foreach ($columns as $key=>$label): ?><td class="activity-<?= e($key) ?>"><span></span></td><?php endforeach; ?></tr><?php endfor; ?>
                </tbody>
            </table>
        </div>
        <?php renderMobileRecordList($mobileCards, 'No logs found.'); ?>
        <footer class="activity-pagination">
            <p role="status"><?= $total ? 'Showing '.number_format($offset+1).'–'.number_format($offset+count($entries)).' of '.number_format($total) : 'Showing 0 of 0' ?></p>
            <div>
                <form method="get" action="<?= $base ?>index.php" data-log-page-size>
                    <?php foreach (array_diff_key($params, ['per_page'=>true]) as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e((string)$value) ?>"><?php endforeach; ?>
                    <label for="activity-page-size">Rows per page</label>
                    <select id="activity-page-size" name="per_page">
                        <?php foreach ([25,50,100] as $size): ?><option value="<?= $size ?>" <?= $size === $perPage ? 'selected' : '' ?>><?= $size ?></option><?php endforeach; ?>
                    </select>
                    <noscript><button type="submit">Apply</button></noscript>
                </form>
                <nav aria-label="Log pages">
                    <?php if ($page>1): ?><a data-log-nav class="btn btn-secondary" href="<?= e($url(['page'=>$page-1])) ?>">Previous</a><?php endif; ?>
                    <span class="mobile-page-count">Page <?= $page ?> of <?= $pages ?></span>
                    <?php if ($page<$pages): ?><a data-log-nav class="btn btn-secondary" href="<?= e($url(['page'=>$page+1])) ?>">Next</a><?php endif; ?>
                </nav>
            </div>
        </footer>
    </section>
</div>
<script src="<?= APP_BASE ?>/assets/js/activity-logs.js?v=<?= filemtime(__DIR__.'/../../assets/js/activity-logs.js') ?>" defer></script>
<?php pageEnd($settingsPane); ?>
