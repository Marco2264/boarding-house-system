<?php
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/profile_input.php';
$errors = [];
$contactMaxLength = 13;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    postGuard();
    try {
        if (time() - (int)($_SESSION['last_booking'] ?? 0) < 60) {
            throw new RuntimeException('Please wait one minute before sending another request.');
        }
        $profile = profileInput($_POST, requireContact: true, requireBirthday: false, contactMaxLength: $contactMaxLength);
        $reason = checkedText(inputText('reason'), 1000, 'Reason', false);
        $room = validId($_POST['room_id'] ?? null);
        // Each request is for the applicant; assignment and billing begin on acceptance.
        $count = 1;
        $date = date('Y-m-d');
        
        if (!$room) {
            throw new RuntimeException('Choose a room to reserve.');
        }
        
        $reference = '';
        transaction($pdo, function() use ($pdo, $profile, $reason, $room, $count, $date, &$reference) {
            lockRooms($pdo, [$room]);
            if (!dbOne($pdo, 'SELECT id FROM rooms WHERE id=? AND is_published=1 AND under_maintenance=0', [$room])) {
                throw new RuntimeException('This room is no longer published. Choose another room.');
            }
            if (availableSpaces($pdo, $room) < $count) {
                throw new RuntimeException('This room no longer has enough available spaces. Choose another room.');
            }
            $columns = ['full_name','contact_number','email','first_name','middle_initial','last_name','birthday','province_code','province_name','city_code','city_name','barangay_code','barangay_name','address_line','address','boarder_type','occupation','occupation_uri','parents_name','father_first_name','father_middle_initial','father_last_name','mother_first_name','mother_middle_initial','mother_last_name','father_contact_number','mother_contact_number'];
            $args = [];
            foreach ($columns as $column) $args[] = $profile[$column] === '' ? null : $profile[$column];
            $columns = array_merge($columns, ['room_id','number_of_occupants','intended_move_in_date','reason']);
            array_push($args, $room, $count, $date, $reason === '' ? null : $reason);
            dbRun($pdo, 'INSERT INTO bookings ('.implode(',', $columns).') VALUES ('.implode(',', array_fill(0,count($columns),'?')).')', $args);            $bid = (int)$pdo->lastInsertId();
            audit($pdo, 'booking', $bid, 'submitted');
            $reference = 'BK-' . str_pad((string)$bid, 6, '0', STR_PAD_LEFT);
        });
        
        $_SESSION['last_booking'] = time();
        $_SESSION['booking_reference'] = $reference;
        $_SESSION['booking_receipt'] = dbOne($pdo,'SELECT b.full_name,b.email,b.number_of_occupants,b.intended_move_in_date,b.created_at,r.room_name,r.monthly_price FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.id=?',[$bid ?? (int)substr($reference,3)]);
        redirect('confirmation.php');
    } catch (Throwable $error) {
        $errors[] = friendlyError($error);
    }
}

$rooms = dbAll($pdo, "SELECT r.id, r.room_name, r.description, r.capacity, r.monthly_price, r.billing_type, COALESCE(a.occupied,0) AS occupied, r.capacity - COALESCE(a.occupied,0) - COALESCE(b.reserved,0) AS available 
    FROM rooms r 
    LEFT JOIN (SELECT room_id, COUNT(*) AS occupied FROM room_assignments WHERE status='active' GROUP BY room_id) a ON a.room_id=r.id 
    LEFT JOIN (SELECT room_id, SUM(number_of_occupants) AS reserved FROM bookings WHERE status='approved' GROUP BY room_id) b ON b.room_id=r.id 
    WHERE r.is_published=1 AND r.under_maintenance=0
    HAVING available > 0 
    ORDER BY r.room_name");

$roomImages = [];
foreach (dbAll($pdo, 'SELECT i.* FROM room_images i JOIN rooms r ON r.id=i.room_id WHERE r.is_published=1 AND r.under_maintenance=0 ORDER BY i.id') as $image) {
    $roomImages[$image['room_id']][] = $image;
}
$selectedId=validId($_SERVER['REQUEST_METHOD']==='POST' ? ($_POST['room_id'] ?? null) : ($_GET['room_id'] ?? null));
$selected=null;
foreach ($rooms as $room) if ((int)$room['id']===$selectedId) $selected=$room;
$reserving=$selected && ($_SERVER['REQUEST_METHOD']==='POST' || textValue($_GET,'reserve')==='1');
pageStart('Find Your Room', true);
?>
<link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/hospitality.css?v=<?= filemtime(__DIR__.'/../assets/css/hospitality.css') ?>">
<link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/public-theme.css?v=<?= filemtime(__DIR__.'/../assets/css/public-theme.css') ?>">

<?php if (!$selected): ?>
<canvas class="gravity-stars booking-stars" aria-hidden="true"></canvas>
<script defer src="<?= APP_BASE ?>/assets/js/gravity-stars.js?v=<?= filemtime(__DIR__.'/../assets/js/gravity-stars.js') ?>"></script>
<?php endif; ?>
<?php showErrors($errors); ?>


<?php if (!$rooms): ?>
    <div class="card empty-state">
        <svg class="empty-state-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><line x1="9" y1="12" x2="15" y2="12"/></svg>
        <p>No published rooms have available spaces right now. Please check back later.</p>
    </div>
<?php else: ?>
<?php if (!$selected): ?>
    
    <div class="booking-results-bar"><p class="booking-filter-count" data-room-results role="status" hidden><?= count($rooms) ?> rooms found</p></div>
    <div class="room-cards-grid booking-browse-grid">
    <?php require __DIR__.'/../includes/public_room_cards.php'; ?>
    </div>
    <p class="booking-no-matches" data-room-no-matches hidden>No rooms match your search. Try another room name.</p>
<?php elseif (!$reserving): ?>
    <section class="booking-room-preview booking-property-preview">
        <div class="booking-preview-photos"><?php if ($roomImages[$selectedId] ?? []): roomGallery($roomImages[$selectedId],$selected['room_name']); else: ?><div class="booking-photo-empty">No photos available</div><?php endif; ?></div>
        <div class="booking-room-summary">
            <h1><?= e($selected['room_name']) ?></h1>
            <p class="booking-summary-location"><?= e(systemLocation()) ?></p>
            <strong class="booking-summary-price"><?= peso($selected['monthly_price']) ?></strong>
            <p class="booking-summary-rate"><?= $selected['billing_type'] === 'per_room' ? 'Shared payment · Per room per month' : 'Individual payment · Per occupant per month' ?></p>
            <dl><div><dt>Capacity</dt><dd><?= (int)$selected['capacity'] ?> <?= (int)$selected['capacity'] === 1 ? 'person' : 'people' ?></dd></div><div><dt>Available</dt><dd><?= (int)$selected['available'] ?> <?= (int)$selected['available'] === 1 ? 'space' : 'spaces' ?></dd></div></dl>
            <?php if ($selected['description']): ?><p class="preserve-lines booking-preview-description"><?= e($selected['description']) ?></p><?php endif; ?>
            <a class="btn booking-summary-reserve" href="reserve.php?room_id=<?= $selectedId ?>">Reserve this room</a>
        </div>
    </section>
<?php endif; ?>
<?php if ($reserving): ?>
    <div class="reservation-layout">
    <aside class="reservation-room-panel" aria-label="Room you are reserving">
        <?php $reservationPhoto=$roomImages[$selectedId][0] ?? null; ?>
        <?php if ($reservationPhoto): ?><a class="reservation-room-photo" aria-label="Open room photo" data-room-preview href="<?= APP_BASE ?>/rooms/image.php?id=<?= (int)$reservationPhoto['id'] ?>"><img src="<?= APP_BASE ?>/rooms/image.php?id=<?= (int)$reservationPhoto['id'] ?>" alt="<?= e($selected['room_name']) ?>"></a><?php else: ?><div class="reservation-photo-empty">Room photo unavailable</div><?php endif; ?>
        <div class="reservation-room-panel-body"><h3><?= e($selected['room_name']) ?></h3><strong class="reservation-panel-price"><?= peso($selected['monthly_price']) ?></strong><small><?= $selected['billing_type'] === 'per_room' ? 'Shared payment · Per room per month' : 'Individual payment · Per occupant per month' ?></small><dl><div><dt>Capacity</dt><dd><?= (int)$selected['capacity'] ?> <?= (int)$selected['capacity'] === 1 ? 'person' : 'people' ?></dd></div><div><dt>Available</dt><dd><?= (int)$selected['available'] ?> <?= (int)$selected['available'] === 1 ? 'space' : 'spaces' ?></dd></div></dl><?php if ($selected['description']): ?><p class="preserve-lines"><?= e($selected['description']) ?></p><?php endif; ?></div>
    </aside>
    <div class="form-card" id="reservation-form" style="max-width: 900px; margin: 0 auto;">
        <header class="reservation-form-heading">
            <h2>Reserve your room</h2>
        </header>

        <form method="post" id="boarder-form" data-booking-wizard data-catalog-url="<?= APP_BASE ?>/booking/catalog.php">
            <?php csrfField(); ?>
            
            <?php
            $v = [];
            foreach (['first_name','middle_initial','last_name','birthday','province_code','city_code','barangay_code','address_line','boarder_type','occupation_uri','occupation','contact_number','email','parents_name','father_first_name','father_middle_initial','father_last_name','mother_first_name','mother_middle_initial','mother_last_name','father_contact_number','mother_contact_number'] as $field) $v[$field] = inputText($field);
            if ($v['boarder_type'] === '') $v['boarder_type'] = 'student';
            $original = null;
            $contactRequired = true;
            $emailRequired = false;
            $birthdayRequired = false;
            $reservationAddress = true;
            require __DIR__.'/../includes/profile_fields.php';
            ?>
            <input type="hidden" id="room_id" name="room_id" value="<?= $selectedId ?>">
            <fieldset class="profile-section">
                
                <div class="form-group">
                    <label for="reason">Reservation Note (optional)</label>
                    <textarea id="reason" name="reason" rows="3" maxlength="1000"><?= e(inputText('reason')) ?></textarea>
                </div>
            </fieldset>
            <div class="alert info" style="margin-top: 1rem; margin-bottom: 1.25rem;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                <span>Submission of this request reserves space upon staff approval. Keep your booking reference for inquiries.</span>
            </div>

            <button type="submit" class="btn">Send reservation request</button>
        </form>
    </div>

    </div>
<script src="<?= APP_BASE ?>/assets/js/address-picker.js?v=<?= filemtime(__DIR__.'/../assets/js/address-picker.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/boarders.js?v=<?= filemtime(__DIR__.'/../assets/js/boarders.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/booking-steps.js?v=<?= filemtime(__DIR__.'/../assets/js/booking-steps.js') ?>" defer></script>
<?php endif; ?>
<?php endif; ?>

<script src="<?= APP_BASE ?>/assets/js/room-images.js?v=<?= filemtime(__DIR__.'/../assets/js/room-images.js') ?>" defer></script>

<?php pageEnd(); ?>




