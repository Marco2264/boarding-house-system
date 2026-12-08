<?php
require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/rooms.php';
requireLogin();
if (!recordViewPane()) redirect('index.php');
$canManageRooms = currentUser()['role'] === 'admin';

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(400); exit('Invalid room ID.'); }

$stmt = $pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL');
$stmt->execute([$id]);
$room = $stmt->fetch();
if (!$room) { http_response_code(404); exit('Room not found.'); }

$usage = roomUsage($pdo, $id);
$images = dbAll($pdo, 'SELECT * FROM room_images WHERE room_id=? ORDER BY id', [$id]);
require_once __DIR__.'/../includes/boarder_directory.php';
foreach(dbAll($pdo,"SELECT boarder_id FROM room_assignments WHERE room_id=? AND status='active'",[$id]) as $person) syncBoarderBilling($pdo,(int)$person['boarder_id']);
$rows=boarderDirectoryRows($pdo,'',(int)$id);

$available = $room['under_maintenance'] ? 0 : max(0, (int)$room['capacity'] - $usage['occupied'] - $usage['reserved']);

pageStart($room['room_name'], false, false);
?>

<div class="detail-card room-summary-card">
    <section class="room-detail-intro" aria-label="Room information">
        <div class="room-detail-heading">
            <div class="room-summary-title"><h2><?= e($room['room_name']) ?></h2><?php if ($room['under_maintenance']): ?><span class="room-availability room-availability--maintenance">Under maintenance</span><?php endif; ?></div>
            <div class="room-summary-actions">
            <?php if (userCan('collect_payments')): ?><a class="btn btn-secondary" target="_top" href="<?= APP_BASE ?>/payments/index.php?room_id=<?= (int)$id ?>">View payments</a><?php endif; ?>
            <?php if ($canManageRooms): ?>
            <details class="room-actions-menu">
                <summary aria-label="Room actions"><svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg></summary>
                <div id="room-action-list" class="room-actions-options">
                    <a href="form.php?id=<?= (int)$id ?>" data-open-room-modal="edit" data-room-id="<?= (int)$id ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 3 5 5L8 21H3v-5L16 3zM14 5l5 5"/></svg>Edit</a>
                    <?php if ((currentUser()['role'] ?? '') === 'admin'): ?>
                    <form method="post" action="delete.php" data-delete-room="<?= e($room['room_name']) ?>">
                        <?php csrfField(); ?>
                        <input type="hidden" name="room_id" value="<?= (int)$id ?>">
                        <button type="submit" class="room-delete-action"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>Delete</button>
                    </form>
                    <?php endif; ?>
                    <?php if ($room['is_published'] || $available > 0): ?>
                    <form method="post" action="publication.php">
                        <?php csrfField(); ?>
                        <input type="hidden" name="room_id" value="<?= (int)$id ?>">
                        <input type="hidden" name="published" value="<?= $room['is_published'] ? '0' : '1' ?>">
                        <button type="submit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a18 18 0 0 1 0 18 18 18 0 0 1 0-18"/></svg><?= $room['is_published'] ? 'Unpublish' : 'Publish' ?></button>
                    </form>
                    <?php endif; ?>
                </div>
            </details>
            <?php endif; ?>
            </div>
        </div>
        
        <p class="room-detail-subtitle"><span><?= $room['monthly_price'] !== null ? peso($room['monthly_price']).' / month' : 'Price not set' ?></span><span>Capacity: <?= (int)$room['capacity'] ?> people</span></p>
        <?php if (trim((string)$room['description']) !== ''): ?><p><?= e($room['description']) ?></p><?php endif; ?>
    </section>
    <?php if ($images): ?>
    <div class="room-detail-photos"><?php roomGallery($images, $room['room_name']); ?></div>
    <?php endif; ?>
</div>

<?php $away = dbAll($pdo,"SELECT b.full_name,r.room_name FROM room_assignments a
    JOIN boarders b ON b.id=a.boarder_id JOIN rooms r ON r.id=a.room_id
    WHERE a.temporary_from_room_id=? AND a.status='active' ORDER BY b.full_name,b.id",[$id]); ?>
<?php if ($away): ?>
<section aria-label="Temporarily relocated boarders">
    <h2 class="section-title">Temporarily relocated from this room</h2>
    <div class="table-card"><div class="table-wrap"><table>
        <thead><tr><th scope="col">Boarder</th><th scope="col">Current room</th></tr></thead>
        <tbody><?php foreach ($away as $tenant): ?><tr><td><?= e($tenant['full_name']) ?></td><td><?= e($tenant['room_name']) ?></td></tr><?php endforeach; ?></tbody>
    </table></div></div>
</section>
<?php endif; ?>
<h2 class="section-title">Current boarders</h2>
<?php if ($rows): ?>
    <?php $showBoarderActions = $canManageRooms; require __DIR__.'/../boarders/table.php'; ?>
<?php else: ?>
    <p class="room-tenants-empty">No boarders assigned.</p>
<?php endif; ?>
<?php require __DIR__.'/history.php'; ?>
<?php if ($canManageRooms) require __DIR__.'/../boarders/move_out_modal.php'; ?>
<script src="<?= APP_BASE ?>/assets/js/boarder-rows.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-rows.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/boarder-moveout.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-moveout.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/boarder-delete.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-delete.js') ?>" defer></script>
<?php if ($canManageRooms) require_once __DIR__ . '/modal.php'; ?>
<script src="<?= APP_BASE ?>/assets/js/room-images.js?v=<?= filemtime(__DIR__.'/../assets/js/room-images.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/rooms.js?v=<?= filemtime(__DIR__.'/../assets/js/rooms.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/room-modal.js?v=<?= filemtime(__DIR__.'/../assets/js/room-modal.js') ?>" defer></script>
<?php pageEnd(); ?>
