<?php
// Called inside the room edit transaction, after locking all affected rooms.
function applyMaintenanceTransfers(PDO $pdo, int $source, array $plan): void
{
    $stays = dbAll($pdo, "SELECT id, boarder_id, ".BILLED_RENT_SQL." AS monthly_rent,".BILLED_ROOM_SQL." AS billed_room_id, assigned_at FROM room_assignments a
        WHERE room_id=? AND status='active' ORDER BY boarder_id FOR UPDATE", [$source]);
    $today = date('Y-m-d');
    if (count($plan) !== count($stays)) throw new RuntimeException('Select a destination for every current boarder. Reopen the transfer picker if occupancy changed.');
    $groups = [];
    foreach ($stays as $stay) {
        $destination = validId($plan[$stay['id']] ?? null);
        if (!$destination || $destination === $source || $stay['assigned_at'] > $today) throw new RuntimeException('The selected assignments changed. Review the transfer again.');
        $groups[$destination][] = $stay;
    }
    foreach ($groups as $destination => $group) {
        if (availableSpaces($pdo, $destination) < count($group)) throw new RuntimeException('A selected room no longer has enough space. Review the transfer again.');
        foreach ($group as $stay) {
            dbRun($pdo, "UPDATE room_assignments SET status='ended',move_out_date=?,move_out_reason='Maintenance transfer' WHERE id=?", [$today,$stay['id']]);
            audit($pdo,'assignment',(int)$stay['id'],'ended',['boarder_id'=>$stay['boarder_id'],'is_move_out'=>false,'move_out_date'=>$today]);
            dbRun($pdo, "INSERT INTO room_assignments (room_id,boarder_id,assigned_at,monthly_rent,status,temporary_from_room_id)
                VALUES (?,?,?,?,'active',?)", [$destination,$stay['boarder_id'],$today,$stay['monthly_rent'],$stay['billed_room_id']]);
            audit($pdo,'assignment',(int)$pdo->lastInsertId(),'assigned',['boarder_id'=>$stay['boarder_id'],'room_id'=>$destination,'previous_room_id'=>$source,'reason'=>'Temporary maintenance transfer']);
        }
    }
}

function finishMaintenanceRelocations(PDO $pdo, int $original, array $choices): void
{
    $stays = dbAll($pdo, "SELECT id,boarder_id,room_id,monthly_rent FROM room_assignments
        WHERE temporary_from_room_id=? AND status='active' ORDER BY id FOR UPDATE", [$original]);
    if (count($choices) !== count($stays)) throw new RuntimeException('The relocated boarder list changed. Review the choices again.');
    $returns = 0;
    foreach ($stays as $stay) {
        $choice = $choices[$stay['id']] ?? null;
        if (!in_array($choice, ['return','stay'], true)) throw new RuntimeException('Choose return or stay for each relocated boarder.');
        if ($choice === 'return') $returns++;
    }
    if ($returns > availableSpaces($pdo,$original)) throw new RuntimeException('There are too few spaces for the selected returns.');
    $today = date('Y-m-d');
    foreach ($stays as $stay) {
        $current = (int)$stay['room_id'];
        if ($choices[$stay['id']] === 'stay') {
            lockRooms($pdo, [$current]);
            makeRelocationPermanent($pdo,$stay);
            audit($pdo,'assignment',(int)$stay['id'],'updated',['reason'=>'Temporary relocation made permanent','previous_room_id'=>$original,'room_id'=>$current,'boarder_id'=>$stay['boarder_id']]);
        } else {
            $originalRoom = dbOne($pdo,'SELECT billing_type FROM rooms WHERE id=?',[$original]);
            $rent = $originalRoom['billing_type'] === 'per_occupant' ? $stay['monthly_rent'] : decimalMoney(roomMonthlyRent($pdo,$original));
            dbRun($pdo,"UPDATE room_assignments SET status='ended',move_out_date=?,move_out_reason='Returned after maintenance' WHERE id=?",[$today,$stay['id']]);
            audit($pdo,'assignment',(int)$stay['id'],'ended',['boarder_id'=>$stay['boarder_id'],'is_move_out'=>false,'move_out_date'=>$today]);
            dbRun($pdo,"INSERT INTO room_assignments (room_id,boarder_id,assigned_at,monthly_rent,status) VALUES (?,?,?,?,'active')",[$original,$stay['boarder_id'],$today,$rent]);
            audit($pdo,'assignment',(int)$pdo->lastInsertId(),'assigned',['previous_room_id'=>$current,'room_id'=>$original,'boarder_id'=>$stay['boarder_id'],'reason'=>'Returned after maintenance']);
        }
    }
}
