<?php
$unassignedRenters = dbAll($pdo, "SELECT b.id, b.full_name, b.contact_number, b.boarder_type FROM boarders b
    WHERE b.deleted_at IS NULL AND NOT EXISTS (
        SELECT 1 FROM room_assignments a WHERE a.boarder_id=b.id AND a.status='active'
    ) ORDER BY b.full_name, b.id");
?>
<dialog id="room-renters-dialog" class="record-dialog" aria-labelledby="room-renters-title">
    <header class="payment-modal-header">
        <h2 id="room-renters-title">Add Boarder</h2>
        <button type="button" class="payment-modal-close" data-close-room-renters aria-label="Close"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button>
    </header>
    <form action="<?= APP_BASE ?>/rooms/assign_renters.php" method="post" class="record-pane">
        <?php csrfField(); ?>
        <input type="hidden" name="room_id">
        <p data-room-renter-count aria-live="polite"></p>
        <div class="table-card room-renter-choices">
            <div class="table-wrap" tabindex="0" role="region" aria-label="Unassigned boarders">
                <table>
                    <thead><tr><th scope="col">Select</th><th scope="col" class="record-number">ID</th><th scope="col">Name</th><th scope="col">Mobile number</th><th scope="col">Classification</th></tr></thead>
                    <tbody>
                        <?php if (!$unassignedRenters): ?>
                            <tr><td colspan="5">No unassigned boarders.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($unassignedRenters as $renter): ?>
                            <?php $checkboxId = 'room-renter-'.(int)$renter['id']; ?>
                            <tr>
                                <td><input id="<?= $checkboxId ?>" type="checkbox" name="renter_ids[]" value="<?= (int)$renter['id'] ?>" aria-label="Select <?= e($renter['full_name']) ?>"></td>
                                <td class="record-number"><?= (int)$renter['id'] ?></td>
                                <td><label for="<?= $checkboxId ?>"><?= e($renter['full_name']) ?></label></td>
                                <td><?= e(trim($renter['contact_number'] ?? '') ?: '—') ?></td>
                                <td><?= e(ucfirst($renter['boarder_type'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="room-renter-actions">
            <button class="btn" type="submit" disabled>Add</button>
            <button class="btn btn-secondary room-renter-cancel" type="button" data-close-room-renters>Cancel</button>
        </div>
    </form>
</dialog>
