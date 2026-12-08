<?php
require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/rooms.php';
require_once __DIR__.'/../includes/maintenance_transfers.php';
requireRole('admin');

$id = null;
if (isset($_GET['id'])) {
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) { http_response_code(400); exit('Invalid room ID.'); }
}

$values = ['room_name' => '', 'capacity' => '', 'description' => '', 'monthly_price' => '', 'billing_type' => 'per_room', 'under_maintenance'=>0];
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([$id]);
    $room = $stmt->fetch();
    if (!$room) { http_response_code(404); exit('Room not found.'); }
    foreach ($values as $key => $unused) $values[$key] = (string)($room[$key] ?? '');
}

$isAjax = isset($_REQUEST['ajax'])
    || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $isAjax && $id) {
    $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([$id]);
    $room = $stmt->fetch();
    if (!$room) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Room not found.']);
        exit;
    }
    if (isset($_GET['maintenance_choices'])) {
        if ($_GET['maintenance_choices'] === 'finish') {
            $relocated = dbAll($pdo,"SELECT a.id,b.full_name,r.room_name FROM room_assignments a
                JOIN boarders b ON b.id=a.boarder_id JOIN rooms r ON r.id=a.room_id
                WHERE a.temporary_from_room_id=? AND a.status='active' ORDER BY b.full_name,a.id",[$id]);
            header('Content-Type: application/json');
            echo json_encode(['tenants'=>$relocated,'original'=>$room['room_name']]);
            exit;
        }
        $tenants = dbAll($pdo, "SELECT a.id,b.full_name FROM room_assignments a JOIN boarders b ON b.id=a.boarder_id
            WHERE a.room_id=? AND a.status='active' ORDER BY b.full_name,a.id", [$id]);
        $rooms = dbAll($pdo, "SELECT r.id,r.room_name,r.capacity,r.capacity -
            (SELECT COUNT(*) FROM room_assignments a WHERE a.room_id=r.id AND a.status='active') -
            (SELECT COALESCE(SUM(b.number_of_occupants),0) FROM bookings b WHERE b.room_id=r.id AND b.status='approved') AS spaces
            FROM rooms r WHERE r.id<>? AND r.deleted_at IS NULL AND r.under_maintenance=0 ORDER BY spaces>0 DESC,r.room_name,r.id", [$id]);
        header('Content-Type: application/json');
        echo json_encode(['tenants'=>$tenants,'rooms'=>$rooms,'reserved'=>roomUsage($pdo,$id)['reserved']]);
        exit;
    }
    $images = dbAll($pdo, 'SELECT * FROM room_images WHERE room_id=? ORDER BY id', [$id]);
    $roomImages = array_map(static fn($img) => [
        'id' => (int)$img['id'],
        'url' => APP_BASE . '/rooms/image.php?id=' . (int)$img['id']
    ], $images);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'room' => [
            'id' => (int)$room['id'],
            'room_name' => $room['room_name'],
            'monthly_price' => $room['monthly_price'] !== null ? sprintf('%.2f', (float)$room['monthly_price']) : '',
            'billing_type' => $room['billing_type'],
            'under_maintenance' => (bool)$room['under_maintenance'],
            'capacity' => (int)$room['capacity'],
            'description' => (string)($room['description'] ?? '')
        ],
        'images' => $roomImages
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

$errors = [];
$images = $id ? dbAll($pdo, 'SELECT * FROM room_images WHERE room_id=? ORDER BY id', [$id]) : [];
$movedFiles = [];
$removeImages = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $errors[] = 'The upload exceeds the server request limit. Select fewer or smaller images and try again.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$values, $inputErrors] = roomInput($_POST);
    $values['under_maintenance'] = (int)($id && inputText('under_maintenance') === '1');
    $errors = array_merge($errors, $inputErrors);
    if (!verifyCsrfToken(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) {
        $errors[] = 'Invalid request. Refresh the page and try again.';
    }
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            if ($id) {
                $plan = $_POST['maintenance_plan'] ?? [];
                if (!is_array($plan)) throw new RuntimeException('Invalid maintenance transfer selection.');
                if ($values['under_maintenance']) {
                    lockRooms($pdo, array_merge([$id], array_map('validId', array_values($plan))));
                    applyMaintenanceTransfers($pdo, $id, $plan);
                }
                $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
                $stmt->execute([$id]);
                $before = $stmt->fetch();
                if (!$before) throw new RuntimeException('Room no longer exists.');
                $usage = roomUsage($pdo, $id);
                if ((int)$values['capacity'] < $usage['occupied'] + $usage['reserved']) {
                    throw new RuntimeException('Capacity cannot be lower than current occupants plus approved reservations.');
                }
                if ($values['under_maintenance'] && ($usage['occupied'] || $usage['reserved'])) {
                    throw new RuntimeException('Move out or transfer current boarders and resolve approved reservations before enabling maintenance.');
                }
                $stmt = $pdo->prepare('UPDATE rooms SET room_name=?, capacity=?, description=?, monthly_price=?, billing_type=?, under_maintenance=? WHERE id=?');
            } else {
                $stmt = $pdo->prepare('INSERT INTO rooms (room_name,capacity,description,monthly_price,billing_type) VALUES (?,?,?,?,?)');
            }
            $currentImages = $id ? dbAll($pdo, 'SELECT * FROM room_images WHERE room_id=? ORDER BY id', [$id]) : [];
            $requested = $_POST['remove_images'] ?? [];
            if (!is_array($requested)) throw new RuntimeException('Invalid photo selection.');
            $removeImages = array_map('validId', $requested);
            $existingIds = array_map('intval', array_column($currentImages, 'id'));
            if (array_diff($removeImages, $existingIds)) throw new RuntimeException('A selected photo does not belong to this room. Refresh and try again.');
            $removed = array_filter($currentImages, static fn(array $image): bool => in_array((int)$image['id'], $removeImages, true));
            $uploads = roomUploads($_FILES, count($currentImages)-count($removed));
            $params = [$values['room_name'], (int)$values['capacity'], $values['description'] ?: null, $values['monthly_price'], $values['billing_type']];
            if ($id) {
                $params[] = $values['under_maintenance'];
                $params[] = $id;
            }
            $stmt->execute($params);
            $savedId = $id ?: (int)$pdo->lastInsertId();
            if ($id && !$values['under_maintenance'] && ($before['under_maintenance'] || isset($_POST['maintenance_finish']))) {
                $choices = $_POST['maintenance_finish'] ?? [];
                if (!is_array($choices)) throw new RuntimeException('Invalid relocation choices.');
                finishMaintenanceRelocations($pdo,$id,$choices);
            }
            foreach ($removed as $image) dbRun($pdo, 'DELETE FROM room_images WHERE id=? AND room_id=?', [(int)$image['id'], $savedId]);
            foreach ($uploads as $upload) {
                $path = __DIR__.'/../uploads/rooms/'.$upload['filename'];
                if (!move_uploaded_file($upload['tmp'], $path)) throw new RuntimeException('Unable to store room images. Please try again.');
                $movedFiles[] = $path;
                dbRun($pdo, 'INSERT INTO room_images (room_id,filename,mime_type) VALUES (?,?,?)', [$savedId, $upload['filename'], $upload['mime']]);
            }
            audit($pdo, 'room', $savedId, $id ? 'updated' : 'created', ['before' => $before ?? null, 'after' => $values, 'images_added' => count($uploads), 'images_removed' => array_values(array_map('intval', array_column($removed, 'id')))]);
            $pdo->commit();
            foreach ($removed as $image) {
                if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $image['filename'])) continue;
                $path = __DIR__.'/../uploads/rooms/'.$image['filename'];
                if (is_file($path) && !@unlink($path)) error_log('Unable to clean up removed room photo: '.$image['id']);
            }
            if (!$id) setFlash('success', 'Room successfully added.');
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'id' => $savedId
                ]);
                exit;
            }
            redirect('index.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (($exception->errorInfo[1] ?? null) === 1062) {
                $errors[] = 'That room name already exists.';
            } else {
                error_log($exception->getMessage());
                $errors[] = 'Unable to save this room. Please try again.';
            }
        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($exception->getMessage());
            $errors[] = 'Unable to save this room. Please try again.';
        }
        foreach ($movedFiles as $path) {
            if (is_file($path)) unlink($path);
        }
    }
    if ($isAjax && $errors) {
        header('Content-Type: application/json');
        http_response_code(422);
        echo json_encode(['success' => false, 'errors' => $errors]);
        exit;
    }
}

$title = $id ? 'Edit ' . ($values['room_name']) : 'Create Room';
pageStart($title, false, false);
?>

<?php showErrors($errors); ?>

<div class="form-card room-form-card">
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        
        <fieldset class="profile-section">
            <legend><span class="profile-step">1</span> Room Information</legend>
            <div class="room-info-editor">
                <div class="room-info-fields">
                    <?php if ($id): ?><label class="permission-switch"><span class="permission-switch-label">Under maintenance</span><input type="checkbox" role="switch" name="under_maintenance" value="1" <?= $values['under_maintenance'] ? 'checked' : '' ?>><span class="permission-switch-track" aria-hidden="true"></span></label><?php endif; ?>
                    <div class="form-group">
                        <label for="room_name">Room Name</label>
                        <input id="room_name" name="room_name" required maxlength="100" value="<?= e($values['room_name']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="monthly_price">Monthly Price (₱)</label>
                        <div class="room-price-field">
                            <input id="monthly_price" name="monthly_price" inputmode="decimal" type="text" pattern="(?:[1-9][0-9]{0,7}(?:\.[0-9]{1,2})?|0\.(?:[1-9][0-9]?|0[1-9]))" title="Enter a positive amount with up to two decimal places." required value="<?= e($values['monthly_price']) ?>">
                            <select id="billing_type" name="billing_type" aria-label="Monthly billing type">
                            <option value="per_occupant" <?= $values['billing_type'] === 'per_occupant' ? 'selected' : '' ?>>Per occupant</option>
                            <option value="per_room" <?= $values['billing_type'] === 'per_room' ? 'selected' : '' ?>>Per room</option>
                        </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="capacity">Capacity</label>
                        <input id="capacity" name="capacity" type="number" min="1" max="999999999" step="1" required value="<?= e($values['capacity']) ?>">
                    </div>
                </div>
                <div class="form-group room-info-description">
                    <label for="description">Description &amp; Features (Optional)</label>
                    <textarea id="description" name="description" maxlength="255" rows="8"><?= e($values['description']) ?></textarea>
                </div>
            </div>
        <div class="form-group">
            <div id="room-photo-editor" class="room-upload-area" data-room-dropzone>
                <input class="room-upload-input" id="room_images" name="room_images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple data-image-input="selected-images">
                <label class="photo-add-overlay" for="room_images"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="M12 7v10M7 12h10"/></svg>Add photos</label>
                <label class="room-upload-label" for="room_images">
                    <span class="room-upload-icon"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8" cy="8" r="1.5"/><path d="m21 15-5-5L5 21"/></svg></span>
                    <strong>Add room photos</strong>
                    <span>Drag photos here or click to browse</span>
                    <span class="room-upload-browse">Choose Photos</span>
                </label>
            <div id="selected-images" class="room-image-gallery" aria-live="polite"></div>
        <?php if ($images): ?>
            <div class="room-image-gallery saved-room-photos">
            <?php foreach ($images as $image): ?>
                <div class="saved-room-photo" <?= in_array((int)$image['id'], $removeImages, true) ? 'hidden' : '' ?>>
                    <a href="<?= APP_BASE ?>/rooms/image.php?id=<?= (int)$image['id'] ?>" data-room-preview><img src="<?= APP_BASE ?>/rooms/image.php?id=<?= (int)$image['id'] ?>" alt="<?= e($values['room_name']) ?> photo" loading="lazy"><span>Preview</span></a>
                    <input type="hidden" name="remove_images[]" value="<?= (int)$image['id'] ?>" <?= in_array((int)$image['id'], $removeImages, true) ? '' : 'disabled' ?>>
                    <button type="button" class="selected-photo-remove" data-remove-saved-photo aria-label="Remove room photo"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
            </div>
        </div>
        </fieldset>
        <div class="form-actions">
            <button type="submit"><?= $id ? 'Save changes' : 'Create Room' ?></button>
            <a href="index.php" class="btn btn-secondary">Cancel</a>
            <?php if ($id): ?>
            <button type="submit" form="delete-room-form" class="btn btn-secondary room-delete-action">Delete Room</button>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($id && (currentUser()['role'] ?? '') === 'admin'): ?>
    <form id="delete-room-form" method="post" action="delete.php" data-delete-room="<?= e($values['room_name']) ?>" style="display:none;">
        <?php csrfField(); ?>
        <input type="hidden" name="room_id" value="<?= (int)$id ?>">
    </form>
    <?php endif; ?>

</div>

<script src="<?= APP_BASE ?>/assets/js/room-images.js?v=<?= filemtime(__DIR__.'/../assets/js/room-images.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/rooms.js?v=<?= filemtime(__DIR__.'/../assets/js/rooms.js') ?>" defer></script>
<?php if ($id) require __DIR__.'/maintenance_picker.php'; ?>
<?php pageEnd(); ?>
