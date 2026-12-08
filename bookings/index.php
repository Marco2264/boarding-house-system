<?php
require_once __DIR__.'/../includes/app.php';
requireLogin();
requirePermission('manage_bookings');

$q = textValue($_GET, 'q');

$term='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
$sql = "SELECT b.*, r.room_name FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.status NOT IN ('rejected','checked_in') AND (b.full_name LIKE ? ESCAPE '!' OR r.room_name LIKE ? ESCAPE '!')";
$args = [$term,$term];

$total=(int)dbOne($pdo,str_replace('SELECT b.*, r.room_name','SELECT COUNT(*) AS total',$sql),$args)['total'];
$pages=max(1,(int)ceil($total/15));
$page=min($pages,max(1,validId($_GET['page'] ?? 1)));
$offset=($page-1)*15;
$rows = dbAll($pdo, $sql . ' ORDER BY b.id DESC LIMIT 15 OFFSET '.$offset, $args);
$pendingIds = array_column(array_filter($rows, static fn($row) => $row['status'] === 'pending'), 'id');
if ($pendingIds) {
    $values = implode(',', array_fill(0, count($pendingIds), '(?, ?)'));
    $seen = [];
    foreach ($pendingIds as $id) {
        array_push($seen, (int)currentUser()['id'], 'booking-view:'.$id);
    }
    dbRun($pdo, 'INSERT IGNORE INTO notification_reads (user_id, notification_key) VALUES '.$values, $seen);
}
$pageUrl=static fn(int $number): string => '?'.http_build_query(['q'=>$q,'page'=>$number]);

pageStart('Bookings', false, false, topbarTitle: true);
?>

<div class="system-directory">
<form method="get" class="booking-list-toolbar sales-toolbar directory-toolbar" data-booking-filters role="search">
    <input type="search" name="q" aria-label="Search bookings" placeholder="Search by boarder or room" value="<?= e($q) ?>">
    <button type="submit" class="btn">Search</button>
</form>
<div data-booking-results>
<?php $mobileCards = []; ?>
<div class="table-card">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col" class="record-number">ID</th> <th>Reference</th>
                    <th>Applicant Name</th>
                    <th>Room</th>
                    <th>Intended Move-In</th>
                    <th class="booking-actions-column">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="6">
                            <div class="empty-state">
                                <p>No booking requests match your search.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($rows as $b):
                    $mobileCards[] = ['key'=>'booking-'.(int)$b['id'], 'title'=>$b['full_name'], 'url'=>'view.php?id='.(int)$b['id'],
                        'meta'=>['ID '.(int)$b['id'], $b['room_name'], $b['intended_move_in_date'] ? date('M j, Y', strtotime($b['intended_move_in_date'])) : ''],
                        'badge'=>ucfirst(str_replace('_', ' ', $b['status'])), 'menu'=>false, 'pending'=>in_array($b['status'], ['pending','approved'], true),
                        'acceptLabel'=>(currentUser()['role'] ?? '') === 'admin' ? 'Accept' : 'Review'];
                ?>
                <tr class="booking-row" data-record-source="booking-<?= (int)$b['id'] ?>" data-booking-row="view.php?id=<?= (int)$b['id'] ?>">
                    <td class="record-number"><?= (int)$b['id'] ?></td><td><strong style="font-family: monospace; font-size: 0.95rem;">BK-<?= str_pad((string)$b['id'], 6, '0', STR_PAD_LEFT) ?></strong></td>
                    <td><a href="view.php?id=<?= (int)$b['id'] ?>" aria-label="Review booking for <?= e($b['full_name']) ?>"><?= e($b['full_name']) ?></a></td>
                    <td><?= e($b['room_name']) ?></td>
                    <td><?= date('M j, Y',strtotime($b['intended_move_in_date'])) ?></td>
                    <td class="booking-actions-column">
                        <div class="booking-decision-actions">
                            <?php if(in_array($b['status'],['pending','approved'],true)): ?>
                            <?php if((int)$b['number_of_occupants']>1 || (currentUser()['role'] ?? '') !== 'admin'): ?>
                                <a class="booking-accept-action" href="view.php?id=<?= (int)$b['id'] ?>#booking-actions"><?= (currentUser()['role'] ?? '') === 'admin' ? 'Accept' : 'Review' ?></a>
                            <?php else: ?>
                                <form method="post" data-booking-decision action="action.php"><?php csrfField(); ?><input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>"><button type="submit" name="action" value="accept" class="booking-accept-action">Accept</button></form>
                            <?php endif; ?>
                            <form method="post" data-booking-decision action="action.php"><?php csrfField(); ?><input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>"><button type="submit" name="action" value="reject" class="room-menu-delete">Reject</button></form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php renderMobileRecordList($mobileCards, $q !== '' ? 'No matching bookings.' : 'No booking requests yet.'); ?>
<?php if($pages>1): ?><nav class="audit-pagination" aria-label="Booking pages">
<?php if($page>1): ?><a class="btn btn-secondary" href="<?= e($pageUrl($page-1)) ?>">Previous</a><?php endif; ?>
<span class="mobile-page-count">Page <?= $page ?> of <?= $pages ?></span>
<?php $numbers=array_unique(array_merge([1],range(max(1,$page-2),min($pages,$page+2)),[$pages]));sort($numbers);$previous=0;foreach($numbers as $number): ?>
<?php if($previous && $number>$previous+1): ?><span>…</span><?php endif; ?>
<?php if($number===$page): ?><span class="btn audit-page-current" aria-current="page"><?= $number ?></span><?php else: ?><a class="btn btn-secondary" aria-label="Page <?= $number ?>" href="<?= e($pageUrl($number)) ?>"><?= $number ?></a><?php endif; ?>
<?php $previous=$number;endforeach; ?>
<?php if($page<$pages): ?><a class="btn btn-secondary" href="<?= e($pageUrl($page+1)) ?>">Next</a><?php endif; ?></nav><?php endif; ?>
</div>
</div>
<script src="<?= APP_BASE ?>/assets/js/booking-rows.js?v=<?= filemtime(__DIR__.'/../assets/js/booking-rows.js') ?>" defer></script>
<?php pageEnd(); ?>
