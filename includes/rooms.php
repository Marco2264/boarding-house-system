<?php
function roomMonthlyRent(PDO $pdo, int $roomId): int
{
    $room = dbOne($pdo, 'SELECT monthly_price,under_maintenance FROM rooms WHERE id=?', [$roomId]);
    if (!empty($room['under_maintenance'])) throw new RuntimeException('This room is under maintenance.');
    $rent = $room ? moneyCents((string)$room['monthly_price']) : null;
    if ($rent === null || $rent <= 0) throw new RuntimeException('Set a monthly price for this room before assigning or checking in boarders.');
    return $rent;
}
// Validate the complete batch before moving any uploaded files.
function roomUploads(array $files, int $existingCount): array
{
    $batch = $files['room_images'] ?? null;
    if (!$batch) return [];
    if (!is_array($batch['error'] ?? null)) throw new RuntimeException('Invalid image upload.');
    $uploads = [];
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($batch['error'] as $key => $error) {
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        if ($error !== UPLOAD_ERR_OK) throw new RuntimeException('An image could not be uploaded. Use images up to 5 MB each and check the server upload limit.');
        $tmp = $batch['tmp_name'][$key] ?? '';
        if (!is_string($tmp) || !is_uploaded_file($tmp) || filesize($tmp) > 5 * 1024 * 1024) throw new RuntimeException('Each image must be at most 5 MB.');
        $mime = $finfo->file($tmp);
        $size = @getimagesize($tmp);
        if (!isset($types[$mime]) || !$size || $size[0] > 10000 || $size[1] > 10000) throw new RuntimeException('Choose valid JPG, PNG or WebP images up to 10,000 pixels per side.');
        $uploads[] = ['tmp' => $tmp, 'mime' => $mime, 'filename' => bin2hex(random_bytes(16)).'.'.$types[$mime]];
    }
    if ($existingCount + count($uploads) > 10) throw new RuntimeException('A room can have up to 10 images.');
    return $uploads;
}

function roomGallery(array $images, string $label): void
{
    if (!$images) return;
    echo '<div class="room-image-gallery room-photo-slider" tabindex="0" aria-label="Room photos">';
    foreach ($images as $image) {
        $url = APP_BASE.'/rooms/image.php?id='.(int)$image['id'];
        echo '<a href="'.e($url).'" data-room-preview><img src="'.e($url).'" alt="'.e($label).' photo" loading="lazy"></a>';
    }
    echo '</div>';
}

// Keep occupancy derived from assignments instead of storing a stale room status.
function roomUsage(PDO $pdo, int $roomId): array
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM room_assignments WHERE room_id = ? AND status = 'active'");
    $stmt->execute([$roomId]);
    $occupied = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(number_of_occupants), 0) FROM bookings WHERE room_id = ? AND status = 'approved'");
    $stmt->execute([$roomId]);
    return ['occupied' => $occupied, 'reserved' => (int)$stmt->fetchColumn()];
}

function roomInput(array $input): array
{
    $values = [];
    $errors = [];
    foreach (['room_name' => 100, 'description' => 255] as $field => $limit) {
        $values[$field] = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
        // Count Unicode characters without requiring the mbstring extension.
        $length = preg_match_all('/./us', $values[$field]);
        if ($length === false || $length > $limit) $errors[] = ucfirst(str_replace('_', ' ', $field)) . " must be valid text of at most {$limit} characters.";
    }
    if ($values['room_name'] === '') $errors[] = 'Room name is required.';
    $raw = $input['capacity'] ?? '';
    $values['capacity'] = is_string($raw) ? $raw : '';
    if (!is_string($raw) || !preg_match('/^[1-9][0-9]{0,8}$/', $raw)) {
        $errors[] = 'Capacity must be a positive whole number.';
    }
    $values['monthly_price'] = is_string($input['monthly_price'] ?? null) ? trim($input['monthly_price']) : '';
    $values['billing_type'] = $input['billing_type'] ?? 'per_occupant';
    if (!in_array($values['billing_type'], ['per_occupant', 'per_room'], true)) {
        $errors[] = 'Choose a valid monthly billing type.';
    }
    $price = moneyCents($values['monthly_price']);
    if ($price === null || $price <= 0) $errors[] = 'Monthly price must be a positive amount with at most two decimal places.';
    else $values['monthly_price'] = decimalMoney($price);
    return [$values, $errors];
}
