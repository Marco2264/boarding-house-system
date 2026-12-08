<?php
if (!isset($id,$b,$pdo)) { http_response_code(404); exit; }
$transferOnly = !empty($directRoomManagement) && textValue($_GET,'choose_room') === '1';
$currentRoom=dbOne($pdo,"SELECT a.*,r.room_name,r.monthly_price AS room_price,r.capacity,r.description,rate_room.billing_type AS rent_type,rate_room.monthly_price AS standard_rent FROM room_assignments a JOIN rooms r ON r.id=a.room_id JOIN rooms rate_room ON rate_room.id=COALESCE(a.temporary_from_room_id,a.room_id) WHERE a.boarder_id=? AND a.status='active'",[$id]);
$roomChoices=dbAll($pdo,"SELECT r.*, r.capacity-COALESCE(a.occupied,0)-COALESCE(b.reserved,0) AS available FROM rooms r
 LEFT JOIN (SELECT room_id,COUNT(*) AS occupied FROM room_assignments WHERE status='active' GROUP BY room_id) a ON a.room_id=r.id
 LEFT JOIN (SELECT room_id,SUM(number_of_occupants) AS reserved FROM bookings WHERE status='approved' GROUP BY room_id) b ON b.room_id=r.id WHERE r.deleted_at IS NULL AND r.under_maintenance=0 ORDER BY r.room_name");
$currentRoomId = (int)($currentRoom['room_id'] ?? 0);
$currentBill = $currentRoomId ? roomTransferCurrentBill($pdo, (int)$id, $currentRoomId, date('Y-m-d')) : null;
$currentPaidCents = moneyCents((string)($currentBill['transfer_paid'] ?? '0')) ?? 0;
$unavailable = static fn(array $room): bool => (int)$room['id'] === $currentRoomId || $room['available'] <= 0 || !$room['monthly_price'];
usort($roomChoices, static fn(array $a, array $b): int => $unavailable($a) <=> $unavailable($b));
$roomPhotos=[];
foreach(dbAll($pdo,'SELECT id,room_id FROM room_images ORDER BY id') as $photo) $roomPhotos[$photo['room_id']][]=$photo;
?>
<section id="room-management" class="<?= $transferOnly ? 'transfer-only' : 'form-card' ?>" style="margin-top:1.5rem;">
    <h2 class="section-title" style="margin-top:0;">Room Management</h2>
    <details class="profile-room-action" open>
    <summary>Manage Room</summary>
    <form method="post" action="room_action.php" id="room-assignment-form" data-current-room="<?= (int)($currentRoom['room_id'] ?? 0) ?>" data-current-rent="<?= e((string)($currentRoom['monthly_rent'] ?? 0)) ?>">
        <?php csrfField(); ?>
        <input type="hidden" name="boarder_id" value="<?= (int)$id ?>">
        <input type="hidden" name="action" value="assign">
        <?php if ($transferOnly): ?><input type="hidden" name="choose_room" value="1"><?php endif; ?>
        <?php if (!empty($directRoomManagement)): ?><input type="hidden" name="manage_room" value="1"><?php endif; ?>
        <?php if ((currentUser()['role'] ?? '') === 'admin'): ?>
            <input type="hidden" name="apply_current_rate" value="0">
            <input type="hidden" name="quoted_paid_cents" value="<?= $currentPaidCents ?>">
            <input type="hidden" name="quoted_rate_cents" value="">
        <?php endif; ?>
        <input id="assignment-room" type="hidden" name="room_id" value="<?= (int)($currentRoom['room_id'] ?? 0) ?: '' ?>">
        <input id="assignment-rent" type="hidden" value="<?= e((string)($currentRoom['room_price'] ?? '')) ?>">
        <div class="room-transfer-comparison" data-room-comparison>
            <article class="room-transfer-card room-transfer-current">
                <p class="room-transfer-eyebrow">Current room</p>
                <?php if ($currentRoom): $currentPhoto=$roomPhotos[$currentRoom['room_id']][0] ?? null; ?>
                    <?php if ($currentPhoto): ?><img src="<?= APP_BASE ?>/rooms/image.php?id=<?= (int)$currentPhoto['id'] ?>" alt="<?= e($currentRoom['room_name']) ?>"><?php endif; ?>
                    <h3><?= e($currentRoom['room_name']) ?></h3>
                    <p><?= peso($currentRoom['monthly_rent']) ?> / month · <?= $currentRoom['rent_type'] === 'per_room' ? 'Billed per room' : 'Billed per boarder' ?> · Capacity: <?= (int)$currentRoom['capacity'] ?></p>
                <?php else: ?><p class="muted">No room assigned.</p><?php endif; ?>
            </article>
            <article class="room-transfer-card room-transfer-new" data-new-room-card hidden>
                <button type="button" class="room-comparison-close" data-cancel-room-comparison aria-label="Cancel room comparison"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button>
                <p class="room-transfer-eyebrow">New room</p>
                <img data-new-room-image alt="" hidden>
                <h3 data-new-room-name></h3>
                <p data-new-room-facts></p>
            </article>
        </div>
        <button id="open-room-picker" type="button" class="btn-secondary room-transfer-browse" aria-haspopup="dialog" aria-controls="room-picker-dialog">Browse Rooms</button>
        <small id="room-picker-error" class="muted" role="alert"></small>
        <div data-room-transfer-confirm hidden>
            <p data-room-rent-difference class="muted" role="status"></p>
            <input id="assignment-date" name="date" type="hidden" value="<?= date('Y-m-d') ?>">
            <div class="room-save-actions"><button id="save-room-button" class="room-save-button" type="submit" disabled><?= $currentRoom ? 'Confirm Transfer' : 'Assign Room' ?></button></div>
        </div>
    </form>
    <?php if ($currentRoom && currentUser()['role'] === 'admin' && canSetTenantRent($pdo,$currentRoom)): ?>
    <form class="room-option-form" method="post" action="room_action.php">
        <?php csrfField(); ?>
        <input type="hidden" name="action" value="set_tenant_rent">
        <input type="hidden" name="boarder_id" value="<?= (int)$id ?>">
        <input type="hidden" name="assignment_id" value="<?= (int)$currentRoom['id'] ?>">
        <label for="tenant-monthly-rent">Monthly rent for <?= e($b['full_name']) ?> (₱)</label>
        <div class="tenant-rent-controls"><input type="text" id="tenant-monthly-rent" name="tenant_rent" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" required maxlength="11" value="<?= e($currentRoom['monthly_rent']) ?>" aria-describedby="tenant-rent-hint"><button class="btn" type="submit">Save boarder rent</button></div>
        <label class="tenant-current-bill-choice"><input type="checkbox" name="include_current_bill" value="1"> Include current bill</label>
        <small class="muted" id="tenant-rent-hint">Room rate: <?= peso($currentRoom['standard_rent']) ?> <?= $currentRoom['rent_type'] === 'per_room' ? 'per room' : 'per person' ?>. The new rate applies starting with next month’s bill.</small>

    </form>
    <?php endif; ?>
    <?php if (!empty($currentRoom['temporary_from_room_id'])):
        $original = dbOne($pdo,'SELECT room_name FROM rooms WHERE id=?',[$currentRoom['temporary_from_room_id']]);
    ?>
    <form class="room-option-form" method="post" action="room_action.php">
        <?php csrfField(); ?>
        <input type="hidden" name="action" value="keep_temporary_room">
        <input type="hidden" name="boarder_id" value="<?= (int)$id ?>">
        <input type="hidden" name="assignment_id" value="<?= (int)$currentRoom['id'] ?>">
        <span class="relocation-badge">Temporary relocation</span>
        <p>Original room: <?= e($original['room_name'] ?? 'Unavailable') ?>. Choose it under Browse Rooms to return, or keep this room at its listed monthly rate.</p>
        <button type="submit" class="btn btn-secondary">Make current room permanent</button>
    </form>
    <?php endif; ?>
    </details>
    <dialog id="room-transfer-warning" class="room-transfer-warning" aria-labelledby="room-transfer-warning-title" aria-describedby="room-transfer-warning-description">
        <div class="room-transfer-warning-content">
            <h2 id="room-transfer-warning-title">Change rooms?</h2>
            <p id="room-transfer-warning-description" data-transfer-warning-text></p>
            <label data-transfer-warning-choice hidden><input type="checkbox"> <span></span></label>
            <div class="room-transfer-warning-actions">
                <button class="btn" type="button" data-confirm-room-transfer>Confirm transfer</button>
                <button class="btn btn-danger" type="button" data-cancel-room-transfer autofocus>Cancel</button>
            </div>
        </div>
    </dialog>
    <?php if ($transferOnly): ?>
    <section id="room-picker-dialog" data-transfer-only aria-labelledby="room-picker-title">
        <header class="transfer-context">
            <h2 id="room-picker-title"><?= e($b['full_name']) ?></h2>
            <?php if ($currentRoom): ?><p>Current room · <?= e($currentRoom['room_name']) ?></p><?php endif; ?>
        </header>
    <?php else: ?>
    <dialog id="room-picker-dialog" class="room-picker-dialog" aria-labelledby="room-picker-title">
        <div class="move-out-header"><div><h2 id="room-picker-title">Choose a Room</h2><p>Compare photos, features and monthly prices, then select a room.</p></div><button type="button" class="move-out-close" data-close-room-picker aria-label="Close room selection"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button></div>
    <?php endif; ?>
        <div class="room-picker-cards">
        <?php foreach($roomChoices as $choice):
            $same=$currentRoom && (int)$currentRoom['room_id']===(int)$choice['id'];
            $disabled=$unavailable($choice);
            $photos=$roomPhotos[$choice['id']] ?? [];
        ?>
            <article class="room-picker-card<?= $same ? ' is-selected' : '' ?><?= $disabled ? ' is-unavailable' : '' ?>" data-room-card="<?= (int)$choice['id'] ?>">
                <?php if ($photos): ?>
                    <img class="room-picker-cover" src="<?= APP_BASE ?>/rooms/image.php?id=<?= (int)$photos[0]['id'] ?>" alt="<?= e($choice['room_name']) ?>" loading="lazy">
                    <?php if(count($photos)>1): ?><div class="room-picker-thumbnails">
                        <?php foreach($photos as $index=>$photo): ?><button type="button" class="room-thumbnail" data-room-photo="<?= APP_BASE ?>/rooms/image.php?id=<?= (int)$photo['id'] ?>" aria-label="Show <?= e($choice['room_name']) ?> photo <?= $index+1 ?>"><img src="<?= APP_BASE ?>/rooms/image.php?id=<?= (int)$photo['id'] ?>" alt="" loading="lazy"></button><?php endforeach; ?>
                    </div><?php endif; ?>
                <?php else: ?><div class="room-picker-no-photo">No room photo yet</div><?php endif; ?>
                <div class="room-picker-card-body">
                    <div class="room-picker-card-title"><h3><?= e($choice['room_name']) ?></h3><span class="badge <?= $same ? '' : ($choice['available'] <= 0 ? 'room-status-full' : ($disabled ? '' : 'room-status-vacant')) ?>"><?= $same ? 'Current room' : ($choice['available'] <= 0 ? 'Full' : ($disabled ? 'Unavailable' : (int)$choice['available'].((int)$choice['available'] === 1 ? ' space left' : ' spaces left'))) ?></span></div>
                    <p class="muted">Capacity: <?= (int)$choice['capacity'] ?> <?= (int)$choice['capacity'] === 1 ? 'person' : 'people' ?></p>
                    <p class="room-listing-price"><?= $choice['monthly_price'] ? peso($choice['monthly_price']) : 'Price not set' ?><span><?= $choice['monthly_price'] ? ($choice['billing_type'] === 'per_room' ? ' / room / month' : ' / person / month') : '' ?></span></p>
                    <button type="button" data-select-room="<?= (int)$choice['id'] ?>" data-room-label="<?= e($choice['room_name']) ?>" data-room-price="<?= e((string)$choice['monthly_price']) ?>" data-room-capacity="<?= (int)$choice['capacity'] ?>" data-room-description="<?= e($choice['description'] ?? '') ?>" data-room-image="<?= $photos ? APP_BASE.'/rooms/image.php?id='.(int)$photos[0]['id'] : '' ?>" <?= $disabled ? 'disabled' : '' ?>><?= $same ? 'Current room' : ($disabled ? (!$choice['monthly_price'] ? 'Set room price first' : 'Unavailable') : ((int)($currentRoom['temporary_from_room_id'] ?? 0) === (int)$choice['id'] ? 'Return to original room' : 'Transfer')) ?></button>
                </div>
            </article>
        <?php endforeach; ?>
        <?php if(!$roomChoices): ?><p class="muted">No rooms have been created yet.</p><?php endif; ?>
        </div>
    <?php if ($transferOnly): ?></section><?php else: ?>
        <div class="move-out-footer"><button type="button" class="btn-secondary" data-close-room-picker>Cancel</button></div>
    </dialog><?php endif; ?>
</section>
<script src="<?= APP_BASE ?>/assets/js/boarder-room.js?v=<?= filemtime(__DIR__ . '/../assets/js/boarder-room.js') ?>" defer></script>
