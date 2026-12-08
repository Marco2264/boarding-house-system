<?php
// Included only by the authenticated edit page.
if (!isset($id,$original,$pdo) || !$id) { http_response_code(404); exit; }
if (!((currentUser()['role'] ?? '') === 'admin')) return;
$hasRoom=(bool)dbOne($pdo,"SELECT id FROM room_assignments WHERE boarder_id=? AND status='active' LIMIT 1",[$id]);

$hasHistory=(bool)dbOne($pdo,'SELECT id FROM room_assignments WHERE boarder_id=? LIMIT 1',[$id]) || (bool)dbOne($pdo,'SELECT id FROM payments WHERE boarder_id=? LIMIT 1',[$id]);
?>
<hr>
<h3>Delete Boarder</h3>
<p class="muted">Paid boarders can be deleted. Unused advance rent must be refunded first.</p>
<form method="post" action="delete.php" data-delete-boarder="<?= e($original['full_name']) ?>">
    <?php csrfField(); ?>
    <input type="hidden" name="boarder_id" value="<?= (int)$id ?>">
    <button type="submit" class="btn-danger" >Delete Boarder</button>
</form>
