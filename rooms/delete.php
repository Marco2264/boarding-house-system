<?php
require_once __DIR__.'/../includes/app.php';
requireRole('admin');
postGuard();
$id = validId($_POST['room_id'] ?? null);
if (!$id) failPage('Invalid room ID.', 400);
$images = [];
try {
    verifyCurrentPassword($pdo, (string)($_POST['confirm_password'] ?? ''));
    transaction($pdo, function() use ($pdo, $id, &$images) {
        lockRooms($pdo, [$id]);
        $room = dbOne($pdo, 'SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL', [$id]);
        if (!$room) {
            throw new RuntimeException('Room not found or already deleted.');
        }
        if (dbOne($pdo, "SELECT id FROM room_assignments WHERE room_id=? AND status='active' LIMIT 1", [$id])
            || dbOne($pdo, "SELECT id FROM bookings WHERE room_id=? AND status IN ('pending','approved') LIMIT 1", [$id])) {
            throw new RuntimeException('Move out current boarders and resolve active bookings before deleting this room.');
        }
        foreach (['room_assignments', 'bookings', 'payments'] as $table) {
            if (dbOne($pdo, "SELECT id FROM {$table} WHERE room_id=? LIMIT 1", [$id])) {
                dbRun($pdo, 'UPDATE rooms SET deleted_at=NOW(), is_published=0 WHERE id=?', [$id]);
                audit($pdo, 'room', $id, 'deleted', ['before'=>$room, 'financial_history_retained'=>true]);
                return;
            }
        }
        $images = dbAll($pdo, 'SELECT filename FROM room_images WHERE room_id=?', [$id]);
        audit($pdo, 'room', $id, 'deleted', ['before' => $room, 'images_removed' => count($images)]);
        dbRun($pdo, 'DELETE FROM rooms WHERE id=?', [$id]);
    });
    // Remove files only after the database deletion commits successfully.
    foreach ($images as $image) {
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $image['filename'])) continue;
        $path = __DIR__.'/../uploads/rooms/'.$image['filename'];
        if (is_file($path) && !@unlink($path)) error_log('Unable to remove deleted room photo: '.$image['filename']);
    }
    setFlash('success', 'Room successfully deleted.');
} catch (Throwable $error) {
    setFlash('error', friendlyError($error));
}
redirect('index.php');
