<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/../includes/boarder_catalogs.php';
$base = 'http://localhost/boarding-house-system';
$suffix = bin2hex(random_bytes(5));
$username = 'media_test_'.$suffix;
$password = bin2hex(random_bytes(12));
$roomNumber = 'TEST-'.$suffix;
$roomId = 0;
$userId = 0;
$fixture = __DIR__.'/test-image-'.$suffix.'.png';
$invalid = __DIR__.'/test-invalid-'.$suffix.'.txt';
$staff = curl_init();
$guest = curl_init();
foreach ([$staff, $guest] as $client) curl_setopt_array($client, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_COOKIEFILE=>'', CURLOPT_TIMEOUT=>15]);
function request($client, string $url, ?array $data=null): array {
    curl_setopt($client, CURLOPT_URL, $url);
    curl_setopt($client, CURLOPT_POST, $data !== null);
    if ($data !== null) curl_setopt($client, CURLOPT_POSTFIELDS, $data);
    $body = curl_exec($client);
    if ($body === false) throw new RuntimeException(curl_error($client));
    return [curl_getinfo($client, CURLINFO_HTTP_CODE), $body];
}
function token(string $body): string {
    if (!preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $body, $match)) throw new RuntimeException('Missing CSRF token');
    return $match[1];
}
function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "PASS: {$message}\n";
}
try {
    $stmt = $pdo->prepare("INSERT INTO users (name,username,password,role,status) VALUES (?,?,?,'admin','active')");
    $stmt->execute(['Temporary media test', $username, password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int)$pdo->lastInsertId();
    [, $body] = request($staff, $base.'/auth/login.php');
    [$status] = request($staff, $base.'/auth/login.php', ['csrf_token'=>token($body), 'username'=>$username, 'password'=>$password]);
    check($status === 302, 'Staff login');
    [, $body] = request($staff, $base.'/rooms/form.php');
    $csrf = token($body);
    file_put_contents($fixture, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
    file_put_contents($invalid, '<?php echo "invalid";');
    $fields = ['csrf_token'=>$csrf, 'room_name'=>$roomNumber, 'capacity'=>'3', 'description'=>'Photo listing test', 'monthly_price'=>'3500.00'];
    [$status] = request($staff, $base.'/rooms/form.php', $fields + ['room_images[0]'=>new CURLFile($fixture, 'image/png', 'one.png'), 'room_images[1]'=>new CURLFile($fixture, 'image/png', 'two.png')]);
    $stmt = $pdo->prepare('SELECT id,is_published FROM rooms WHERE room_name=?');
    $stmt->execute([$roomNumber]);
    $room = $stmt->fetch();
    $roomId = (int)($room['id'] ?? 0);
    check($status === 302 && $roomId > 0 && !$room['is_published'], 'Two photos saved with an unpublished room');
    $images = $pdo->query('SELECT * FROM room_images WHERE room_id='.$roomId)->fetchAll();
    check(count($images) === 2, 'Both uploaded images persisted');
    [, $body] = request($guest, $base.'/booking/index.php?room_id='.$roomId.'&reserve=1');
    check(!str_contains($body, $roomNumber), 'Unpublished room hidden from public listing');
    [, $loginBody] = request($guest, $base.'/auth/login.php');
    $guestCsrf = token($loginBody);
    [$status] = request($guest, $base.'/rooms/image.php?id='.$images[0]['id']);
    check($status === 404, 'Unpublished photo inaccessible to guests');
    $cities = addressChoices('cities','012800000');
    $barangays = addressChoices('barangays',$cities[0]['code']);
    [, $body] = request($guest, $base.'/booking/index.php', ['csrf_token'=>$guestCsrf, 'first_name'=>'Test', 'last_name'=>'Guest', 'birthday'=>'2000-01-01', 'province_code'=>'012800000', 'city_code'=>$cities[0]['code'], 'barangay_code'=>$barangays[0]['code'], 'boarder_type'=>'student', 'contact_number'=>'09123456789', 'room_id'=>(string)$roomId, 'number_of_occupants'=>'1', 'intended_move_in_date'=>date('Y-m-d')]);
    check(str_contains($body, 'no longer published'), 'Direct booking submission for unpublished room rejected');
    [$status] = request($staff, $base.'/rooms/publication.php', ['csrf_token'=>'invalid', 'room_id'=>(string)$roomId, 'published'=>'1']);
    check($status === 400, 'Publication requires valid CSRF token');
    [$status] = request($staff, $base.'/rooms/publication.php', ['csrf_token'=>$csrf, 'room_id'=>(string)$roomId, 'published'=>'1']);
    check($status === 302, 'Staff can publish saved room');
    [, $body] = request($guest, $base.'/booking/index.php');
    check(str_contains($body, $roomNumber) && str_contains($body, 'Photo listing test') && str_contains($body, 'rooms/image.php?id='.$images[0]['id']), 'Published listing includes details and photos');
    [$status, $body] = request($guest, $base.'/rooms/image.php?id='.$images[0]['id']);
    check($status === 200 && str_starts_with($body, "\x89PNG"), 'Published image served correctly');
    [$status] = request($guest, $base.'/uploads/rooms/'.$images[0]['filename']);
    check($status === 403, 'Direct upload directory access blocked');
    [, $body] = request($staff, $base.'/rooms/form.php?id='.$roomId, $fields + ['room_images[0]'=>new CURLFile($invalid, 'image/png', 'fake.png')]);
    check(str_contains($body, 'Choose valid JPG'), 'Disguised non-image upload rejected');
    [, $body] = request($staff, $base.'/rooms/form.php?id='.$roomId, $fields);
    check((int)$pdo->query('SELECT COUNT(*) FROM room_images WHERE room_id='.$roomId)->fetchColumn() === 2, 'Editing without uploads retains existing photos');
    request($staff, $base.'/rooms/publication.php', ['csrf_token'=>$csrf, 'room_id'=>(string)$roomId, 'published'=>'0']);
    [, $body] = request($guest, $base.'/booking/index.php');
    check(!str_contains($body, $roomNumber), 'Unpublishing removes public listing');
    [$status] = request($guest, $base.'/rooms/image.php?id='.$images[0]['id']);
    check($status === 404, 'Unpublishing revokes public photo access');
    [, $body] = request($staff, $base.'/rooms/index.php');
    check(str_contains($body, 'data-room-row="view.php?id='.$roomId.'"') && str_contains($body, 'aria-label="Edit Room '.$roomNumber.'"') && !str_contains($body, 'data-delete-room='), 'Room list includes row navigation and edit icon without deletion');
    [, $body] = request($staff, $base.'/rooms/form.php?id='.$roomId);
    check(str_contains($body, 'data-delete-room="'.$roomNumber.'"') && str_contains($body, 'Delete Room'), 'Delete Room is available inside edit');
    [$status] = request($guest, $base.'/rooms/delete.php', ['csrf_token'=>$guestCsrf, 'room_id'=>(string)$roomId]);
    check($status === 302 && (bool)$pdo->query('SELECT id FROM rooms WHERE id='.$roomId)->fetch(), 'Unauthenticated room deletion denied');
    [$status] = request($staff, $base.'/rooms/delete.php');
    check($status === 400, 'GET cannot delete a room');
    [$status] = request($staff, $base.'/rooms/delete.php', ['csrf_token'=>'invalid', 'room_id'=>(string)$roomId]);
    check($status === 400, 'Room deletion requires valid CSRF token');
    $stmt = $pdo->prepare("INSERT INTO bookings (full_name,contact_number,room_id,number_of_occupants,intended_move_in_date,status) VALUES ('Temporary deletion test','09123456789',?,1,?,'cancelled')");
    $stmt->execute([$roomId, date('Y-m-d')]);
    $bookingId = (int)$pdo->lastInsertId();
    try {
        request($staff, $base.'/rooms/delete.php', ['csrf_token'=>$csrf, 'room_id'=>(string)$roomId]);
        [, $body] = request($staff, $base.'/rooms/index.php');
        check(str_contains($body, 'cannot be deleted') && (bool)$pdo->query('SELECT id FROM rooms WHERE id='.$roomId)->fetch(), 'Room with historical booking cannot be deleted');
    } finally {
        $pdo->exec('DELETE FROM bookings WHERE id='.$bookingId);
    }
    request($staff, $base.'/rooms/publication.php', ['csrf_token'=>$csrf, 'room_id'=>(string)$roomId, 'published'=>'1']);
    [$status] = request($staff, $base.'/rooms/delete.php', ['csrf_token'=>$csrf, 'room_id'=>(string)$roomId]);
    check($status === 302 && !$pdo->query('SELECT id FROM rooms WHERE id='.$roomId)->fetch(), 'Staff can delete an unused published room');
    check((int)$pdo->query('SELECT COUNT(*) FROM room_images WHERE room_id='.$roomId)->fetchColumn() === 0, 'Room deletion removes image records');
    foreach ($images as $image) check(!is_file(__DIR__.'/../uploads/rooms/'.$image['filename']), 'Room deletion removes stored photo');
    check((bool)$pdo->query("SELECT id FROM audit_logs WHERE entity_type='room' AND action='deleted' AND entity_id=".$roomId)->fetch(), 'Room deletion preserves an audit event');
} finally {
    if ($roomId) {
        foreach ($pdo->query('SELECT filename FROM room_images WHERE room_id='.$roomId) as $image) {
            $path = __DIR__.'/../uploads/rooms/'.$image['filename'];
            if (is_file($path)) unlink($path);
        }
        $pdo->exec("DELETE FROM audit_logs WHERE entity_type='room' AND entity_id=".$roomId);
        $pdo->exec('DELETE FROM rooms WHERE id='.$roomId);
    }
    if ($userId) $pdo->exec('DELETE FROM users WHERE id='.$userId);
    foreach ([$fixture, $invalid] as $path) if (is_file($path)) unlink($path);
    curl_close($staff);
    curl_close($guest);
}
