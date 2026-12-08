<?php
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/rooms.php';
requireRole('admin');
postGuard();

$room = validId($_POST['room_id'] ?? null);
$selected = $_POST['renter_ids'] ?? [];
$ids = is_array($selected) ? array_unique(array_map('validId', $selected)) : [];
try {
    if (!$room || !$ids || in_array(0, $ids, true)) {
        throw new RuntimeException('Select at least one boarder and a valid room.');
    }
    transaction($pdo, function () use ($pdo, $room, $ids) {
        lockBoarders($pdo, $ids);
        lockRooms($pdo, [$room]);
        if (count($ids) > availableSpaces($pdo, $room)) {
            throw new RuntimeException('The room no longer has enough available spaces.');
        }
        $rent = decimalMoney(roomMonthlyRent($pdo, $room));
        $date = date('Y-m-d');
        foreach ($ids as $id) {
            $last = dbOne($pdo, 'SELECT assigned_at, move_out_date, status FROM room_assignments WHERE boarder_id=? ORDER BY id DESC LIMIT 1', [$id]);
            if ($last && ($last['status'] === 'active' || max($last['assigned_at'], $last['move_out_date'] ?? '') > $date)) {
                throw new RuntimeException('A selected boarder is no longer available to assign.');
            }
            startBoarderBillingStay($pdo, $id, $date);
            dbRun($pdo, "INSERT INTO room_assignments (room_id,boarder_id,assigned_at,monthly_rent,status) VALUES (?,?,?,?,'active')", [$room, $id, $date, $rent]);
            audit($pdo, 'assignment', (int)$pdo->lastInsertId(), 'assigned', ['room_id'=>$room, 'boarder_id'=>$id]);
        }
    });
    setFlash('success', count($ids) === 1 ? 'Boarder added to the room.' : 'Boarders added to the room.');
} catch (Throwable $error) {
    setFlash('error', friendlyError($error));
}
redirect('index.php');
