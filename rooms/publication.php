<?php
require_once __DIR__.'/../includes/app.php';
requireRole('admin');
postGuard();
$id = validId($_POST['room_id'] ?? null);
$published = inputText('published');
if (!$id || !in_array($published, ['0', '1'], true)) failPage('Invalid publication request.', 400);
try {
    transaction($pdo, function() use ($pdo, $id, $published) {
        lockRooms($pdo, [$id]);
        if ($published === '1' && availableSpaces($pdo, $id) === 0) {
            throw new RuntimeException('This room is full and cannot be published until a space opens.');
        }
        dbRun($pdo, 'UPDATE rooms SET is_published=? WHERE id=?', [(int)$published, $id]);
        audit($pdo, 'room', $id, $published === '1' ? 'published' : 'unpublished');
    });
    setFlash('success', $published === '1' ? 'Room published on public booking.' : 'Room hidden from public booking.');
} catch (Throwable $error) {
    setFlash('error', friendlyError($error));
}
redirect('view.php?id='.$id);
