<?php
require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin();
requirePermission('manage_rooms');
$canManageRooms = currentUser()['role'] === 'admin';
$hasRoomActions = $canManageRooms || userCan('collect_payments');

$filterLabel = 'Filter rooms by billing type';
$filterOptions = [''=>'All billing types','per_room'=>'Per room','per_occupant'=>'Per boarder'];
$selection = textValue($_GET, 'filter');
if (!array_key_exists($selection, $filterOptions)) $selection = '';
$q = textValue($_GET, 'q');
$filter = ' WHERE r.deleted_at IS NULL' . ($q !== '' ? ' AND r.room_name LIKE ?' : '');
$term = '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
$filter = str_replace('LIKE ?', "LIKE ? ESCAPE '!'", $filter);
$params = $q !== '' ? [$term] : [];
if ($selection !== '') {
    $filter .= ' AND r.billing_type=?';
    $params[] = $selection;
}
$total = (int)dbOne($pdo, 'SELECT COUNT(*) AS total FROM rooms r' . $filter, $params)['total'];
$pages = max(1, (int)ceil($total / 15));
$page = min($pages, max(1, validId($_GET['page'] ?? 1)));
$offset = ($page - 1) * 15;
$pageUrl = static fn(int $number): string => '?' . http_build_query(['q' => $q, 'filter' => $selection, 'page' => $number]);
$rooms = dbAll($pdo, "SELECT r.*, COALESCE(a.occupied,0) AS occupied, COALESCE(b.reserved,0) AS reserved
    FROM rooms r
    LEFT JOIN (SELECT room_id, COUNT(*) AS occupied FROM room_assignments WHERE status='active' GROUP BY room_id) a ON a.room_id=r.id
    LEFT JOIN (SELECT room_id, SUM(number_of_occupants) AS reserved FROM bookings WHERE status='approved' GROUP BY room_id) b ON b.room_id=r.id
    " . $filter . " ORDER BY r.room_name, r.id LIMIT 15 OFFSET " . $offset, $params);

$roomTenants = [];
$awayByOrigin = [];
$tenants = dbAll($pdo, "SELECT a.room_id,r.room_name AS destination_name,origin.room_name AS origin_name,a.temporary_from_room_id,a.billed_room_id,billed.billing_type,b.id,b.full_name,b.billing_start_date,b.created_at,
    MIN(CASE WHEN CURRENT_DATE BETWEEN COALESCE(p.billing_cycle_start, DATE_SUB(p.payment_month, INTERVAL DAYOFMONTH(p.payment_month)-1 DAY))
        AND COALESCE(DATE_ADD(p.billing_cycle_start, INTERVAL 29 DAY), LAST_DAY(p.payment_month))
        THEN p.amount <= COALESCE(t.paid,0) END) AS current_paid,
    MIN(CASE WHEN p.amount > COALESCE(t.paid,0) THEN p.due_date END) AS bill_due_date,
    MAX(CASE WHEN p.amount <= COALESCE(t.paid,0) THEN DATE_ADD(p.payment_month, INTERVAL 30 DAY) END) AS next_paid_due
    FROM ".BILLING_ASSIGNMENTS_SQL." a JOIN rooms billed ON billed.id=a.billed_room_id LEFT JOIN rooms origin ON origin.id=a.temporary_from_room_id JOIN rooms r ON r.id=a.room_id AND r.deleted_at IS NULL JOIN boarders b ON b.id=a.boarder_id
    LEFT JOIN payments p ON p.boarder_id=b.id AND p.room_id=a.billed_room_id
        AND p.billing_stay=b.billing_stay AND p.settled_on IS NULL
    LEFT JOIN (SELECT payment_id,SUM(amount-refunded_amount) paid FROM payment_transactions
        WHERE voided_at IS NULL GROUP BY payment_id) t ON t.payment_id=p.id
    WHERE a.status='active' AND b.deleted_at IS NULL
    GROUP BY a.room_id,r.room_name,origin.room_name,a.temporary_from_room_id,a.billed_room_id,billed.billing_type,b.id,b.full_name,b.billing_start_date,b.created_at
    ORDER BY b.full_name,b.id");
$sharedBills = [];
$paidByRoom = [];
foreach ($tenants as $tenant) {
    $billingRoom = (int)$tenant['billed_room_id'];
    $shared = $tenant['billing_type'] === 'per_room';
    $bill = $shared ? ($sharedBills[$billingRoom] ??= roomCurrentBill($pdo,$billingRoom)) : null;
    $paid = $shared ? ($bill && $bill['due'] && !$bill['balance']) : (bool)$tenant['current_paid'];
    $paidByRoom[$billingRoom] = ($paidByRoom[$billingRoom] ?? true) && $paid;
    $member = ['id'=>(int)$tenant['id'], 'name'=>$tenant['full_name'], 'billingRoom'=>$billingRoom,
        'shared'=>$shared, 'due'=>$paid ? 'Paid' : ($bill['due'] ?? ($tenant['bill_due_date'] ?: boarderNextDueDate($tenant))),
        'badge'=>$tenant['temporary_from_room_id'] ? 'Relocated from '.($tenant['origin_name'] ?? '#'.$tenant['temporary_from_room_id']) : null];
    $roomTenants[$tenant['room_id']][] = $member;
    if ($tenant['temporary_from_room_id']) {
        $member['badge'] = 'Relocated to '.$tenant['destination_name'];
        $awayByOrigin[$tenant['temporary_from_room_id']][] = $member;
    }
}
$paidRooms = count(array_filter($paidByRoom));
$roomCount = (int)dbOne($pdo, 'SELECT COUNT(*) AS total FROM rooms WHERE deleted_at IS NULL')['total'];
pageStart('Rooms', false, false, topbarTitle: true);
?>

<section class="rooms-summary" aria-label="Room summary">
    <?php foreach (['Total rooms'=>$roomCount, 'Boarders'=>count(array_unique(array_column($tenants,'id'))), 'Paid rooms'=>$paidRooms] as $label=>$count): ?>
        <div><span><?= e($label) ?></span><strong><?= number_format($count) ?></strong></div>
    <?php endforeach; ?>
</section>
<div class="system-directory">
<div class="room-list-toolbar">
    <form method="get" class="sales-toolbar directory-toolbar" data-room-search-form role="search">
        <input type="search" name="q" value="<?= e($q) ?>" maxlength="150" placeholder="Search rooms by name" aria-label="Search rooms by name">
        <div class="sales-period-control">
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M3 4h18l-7 8v7l-4 2v-9z"/></svg>
            <select name="filter" class="directory-filter" aria-label="<?= e($filterLabel) ?>">
                <?php foreach ($filterOptions as $key=>$label): ?><option value="<?= e($key) ?>" <?= $selection === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
            </div>
        <button type="submit" class="btn">Apply</button>
    </form>
    <?php if ($canManageRooms): ?>
    <div class="header-actions">
        <a class="btn" href="form.php" data-open-room-modal="add">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Create Room
        </a>
    </div>
    <?php endif; ?>
</div>

<div data-room-results>
<?php $mobileCards = []; ?>
<div class="table-card">
    <div class="table-wrap">
        <table class="room-management-table">
            <thead>
                <tr>
                    <th scope="col" class="record-number">ID</th>
                    <th>Room</th>
                    <th>Monthly Price</th>
                    <th>Boarders</th>
                    <th>Room due date</th>
                    <th>Status</th>
                    <?php if ($hasRoomActions): ?><th>Action</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rooms): ?>
                    <tr>
                        <td colspan="<?= $hasRoomActions ? 7 : 6 ?>">
                            <div class="empty-state">
                                <p><?= $q !== '' ? 'No rooms match your search. Try another room name.' : 'No rooms created yet.' ?></p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($rooms as $room):
                    $members = $roomTenants[$room['id']] ?? [];
                    $roster = array_merge($members, $awayByOrigin[$room['id']] ?? []);
                    $dates = array_column($roster,'due');
                    if ($roster && $roster[0]['shared'] && count(array_unique(array_column($roster,'billingRoom'))) === 1) {
                        $dates = [$dates[0]];
                    }
                    $dates = array_map(static fn($date) => $date === 'Paid' ? 'Paid' : (new DateTimeImmutable($date))->format('M j, Y'), $dates);
                    $available = $room['under_maintenance'] ? 0 : max(0, (int)$room['capacity'] - (int)$room['occupied'] - (int)$room['reserved']);
                    [$availability, $availabilityTone] = match (true) {
                        (bool)$room['under_maintenance'] => ['Under maintenance', 'maintenance'],
                        $available === 0 => ['Full', 'full'],
                        default => [$available.'/'.(int)$room['capacity'].' available', 'available'],
                    };
                    $editLabel = str_starts_with($room['room_name'], 'Room ') ? 'Edit ' . $room['room_name'] : 'Edit Room ' . $room['room_name'];
                ?>
                <tr data-record-source="room-<?= (int)$room['id'] ?>">
                    <td class="record-number"><?= (int)$room['id'] ?></td>
                    <td>
                        <a class="room-details-link" href="view.php?id=<?= (int)$room['id'] ?>" aria-label="View <?= e($room['room_name']) ?> details"><strong><?= e($room['room_name']) ?></strong></a>
                    </td>
                    <td>
                        <?php if ($room['monthly_price'] !== null): ?>
                            <strong class="room-monthly-price"><?= peso($room['monthly_price']) ?></strong>
                        <?php else: ?>
                            <span class="muted">Not set</span>
                        <?php endif; ?>
                    </td>
                    <td class="room-roster-cell"><?php foreach ($roster as $member): ?><div title="<?= e($member['name']) ?>"><small class="muted">#<?= $member['id'] ?></small> <?= e($member['name']) ?> <?php if ($member['badge']): ?><span class="relocation-badge"><?= e($member['badge']) ?></span><?php endif; ?></div><?php endforeach; ?><?= !$roster ? '—' : '' ?></td>
                    <td class="room-roster-cell"><?php foreach ($dates as $date): ?><div><?= e($date) ?></div><?php endforeach; ?><?= !$dates ? '—' : '' ?></td>
                    <td><span class="room-availability room-availability--<?= e($availabilityTone) ?>"><?= e($availability) ?></span></td>
                    <?php
                    $roomTitle = preg_match('/^room\s+/i', $room['room_name'])
                        ? preg_replace('/^room\s+/i', 'Room ', $room['room_name'])
                        : (ctype_digit($room['room_name']) ? 'Room '.$room['room_name'] : $room['room_name']);
                    $mobileCards[] = ['key'=>'room-'.(int)$room['id'], 'title'=>$roomTitle, 'url'=>'view.php?id='.(int)$room['id'],
                        'meta'=>['ID '.(int)$room['id']], 'badge'=>$availability, 'availabilityTone'=>$availabilityTone,
                        'value'=>$room['monthly_price'] !== null ? peso($room['monthly_price']).' / mo' : null,
                        'tenants'=>array_column($roster,'name'), 'tenantIds'=>array_column($roster,'id'), 'rosterBadges'=>array_column($roster,'badge'), 'dates'=>$dates, 'menu'=>$hasRoomActions];
                    ?>
                    <?php if ($hasRoomActions): ?>
                    <td class="actions">
                        <button type="button" class="room-table-more" popovertarget="room-menu-<?= (int)$room['id'] ?>" aria-label="Actions for <?= e($room['room_name']) ?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg></button>
                        <div id="room-menu-<?= (int)$room['id'] ?>" class="room-table-menu" popover>
                            <?php if (userCan('collect_payments')): ?><a href="<?= APP_BASE ?>/payments/index.php?room_id=<?= (int)$room['id'] ?>">View payments</a><?php endif; ?>
                            <?php if ($canManageRooms): ?>
                            <?php if (!$room['under_maintenance']): ?><a href="#room-renters-dialog" data-room-add-renters="<?= (int)$room['id'] ?>" data-room-name="<?= e($room['room_name']) ?>" data-room-spaces="<?= $available ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>Add Boarder</a><?php endif; ?>
                            <?php if (userCan('manage_clients')): ?>
                            <?php $transferUrl = static fn($member) => APP_BASE.'/boarders/view.php?id='.(int)$member['id'].'&manage_room=1&choose_room=1'; ?>
                            <?php if ($members): ?>
                            <a href="<?= count($members) === 1 ? e($transferUrl($members[0])) : '#transfer-tenant-picker' ?>" <?= count($members) > 1 ? 'data-transfer-picker' : '' ?>>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8h17l-4-4M21 16H4l4 4"/></svg>Transfer boarder</a>
                            <?php if (count($members) > 1): ?>
                            <template data-transfer-options>
                                <?php foreach ($members as $member): ?>
                                <tr><td><?= (int)$member['id'] ?></td><td><a href="<?= e($transferUrl($member)) ?>"><?= e($member['name']) ?></a></td></tr>
                                <?php endforeach; ?>
                            </template>
                            <?php endif; ?>
                            <?php endif; ?>
                            <?php endif; ?>
                            <a href="form.php?id=<?= (int)$room['id'] ?>" data-open-room-modal="edit" data-room-id="<?= (int)$room['id'] ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 3 5 5L8 21H3v-5L16 3zM14 5l5 5"/></svg>Edit</a>
                            <?php if ($canManageRooms): ?>
                            <form method="post" action="delete.php" data-delete-room="<?= e($room['room_name']) ?>">
                                <?php csrfField(); ?><input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                                <button type="submit" class="room-menu-delete"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>Delete</button>
                            </form>
                            <?php endif; ?>
                            <?php if ($room['is_published'] || $available > 0): ?>
                            <form method="post" action="publication.php">
                                <?php csrfField(); ?><input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                                <input type="hidden" name="published" value="<?= $room['is_published'] ? '0' : '1' ?>">
                                <button type="submit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a18 18 0 0 1 0 18 18 18 0 0 1 0-18"/></svg><?= $room['is_published'] ? 'Unpublish' : 'Publish' ?></button>
                            </form>
                            <?php endif; ?>
                        <?php endif; ?>
                        </div>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php renderMobileRecordList($mobileCards, $q !== '' ? 'No matching rooms.' : 'No rooms yet.', $q === '' && $canManageRooms ? 'room' : null); ?>
<?php if ($pages > 1): ?>
<nav class="audit-pagination" aria-label="Room pages">
    <?php if ($page > 1): ?><a class="btn btn-secondary" href="<?= e($pageUrl($page - 1)) ?>">Previous</a><?php endif; ?>
    <span class="mobile-page-count">Page <?= $page ?> of <?= $pages ?></span>
    <?php
    $numbers = array_unique(array_merge([1], range(max(1, $page - 2), min($pages, $page + 2)), [$pages]));
    sort($numbers);
    $previous = 0;
    foreach ($numbers as $number): ?>
        <?php if ($previous && $number > $previous + 1): ?><span aria-hidden="true">…</span><?php endif; ?>
        <?php if ($number === $page): ?>
            <span class="btn audit-page-current" aria-current="page" aria-label="Page <?= $number ?>, current page"><?= $number ?></span>
        <?php else: ?>
            <a class="btn btn-secondary" href="<?= e($pageUrl($number)) ?>" aria-label="Page <?= $number ?>"><?= $number ?></a>
        <?php endif; ?>
    <?php $previous = $number; endforeach; ?>
    <?php if ($page < $pages): ?><a class="btn btn-secondary" href="<?= e($pageUrl($page + 1)) ?>">Next</a><?php endif; ?>
</nav>
<?php endif; ?>
</div>
</div>
<?php if ($canManageRooms): ?>
    <dialog id="transfer-tenant-picker" class="record-dialog" aria-labelledby="transfer-tenant-title">
        <header class="payment-modal-header"><h2 id="transfer-tenant-title">Choose a boarder to transfer</h2>
            <form method="dialog"><button class="btn btn-secondary">Cancel</button></form>
        </header>
        <div class="record-pane"><div class="table-card"><table>
            <thead><tr><th scope="col">ID</th><th scope="col">Boarder</th></tr></thead><tbody></tbody>
        </table></div></div>
    </dialog>
    <?php require __DIR__.'/modal.php'; require __DIR__.'/renters_modal.php'; ?>
<?php endif; ?>
<script src="<?= APP_BASE ?>/assets/js/room-images.js?v=<?= filemtime(__DIR__ . '/../assets/js/room-images.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/rooms.js?v=<?= filemtime(__DIR__ . '/../assets/js/rooms.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/room-modal.js?v=<?= filemtime(__DIR__ . '/../assets/js/room-modal.js') ?>" defer></script>
<?php pageEnd(); ?>
