<?php
if (!defined('APP_BASE')) exit;
?>
<dialog id="room-modal" class="room-modal-dialog" aria-labelledby="room-modal-title">
    <div class="room-modal-header">
        <div>
            <h2 id="room-modal-title">Create Room</h2>
            <p id="room-modal-subtitle" role="status" hidden>Configure room details, monthly price, occupant capacity, and photos.</p>
        </div>
        <button type="button" class="room-modal-close" data-close-room-modal aria-label="Close dialog"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button>
    </div>

    <div id="room-modal-errors" class="alert error" hidden style="margin: 1rem 1.5rem 0;"></div>

    <form id="room-modal-form" method="post" action="<?= APP_BASE ?>/rooms/form.php" enctype="multipart/form-data" class="room-modal-form" data-base-action="<?= APP_BASE ?>/rooms/form.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" id="room-modal-id" name="id" value="">
        <input type="hidden" name="ajax" value="1">

        <div class="room-modal-body">
            <div class="room-modal-grid">
                <div class="room-info-fields">
                    <div data-maintenance-field hidden><label class="permission-switch"><span class="permission-switch-label">Under maintenance</span><input type="checkbox" role="switch" name="under_maintenance" value="1"><span class="permission-switch-track" aria-hidden="true"></span></label></div>
                    <div class="form-group">
                        <label for="room_modal_name">Room Name <span class="required" aria-hidden="true">*</span></label>
                        <input id="room_modal_name" name="room_name" required maxlength="100">
                    </div>
                    <div class="form-group">
                        <label for="room_modal_price">Monthly Price (₱) <span class="required" aria-hidden="true">*</span></label>
                        <div class="room-price-field">
                            <input id="room_modal_price" name="monthly_price" inputmode="decimal" type="text" pattern="(?:[1-9][0-9]{0,7}(?:\.[0-9]{1,2})?|0\.(?:[1-9][0-9]?|0[1-9]))" title="Enter a positive amount with up to two decimal places." required>
                            <select id="room_modal_billing_type" name="billing_type" aria-label="Monthly billing type">
                            <option value="per_occupant">Per occupant</option>
                            <option value="per_room" selected>Per room</option>
                        </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="room_modal_capacity">Capacity <span class="required" aria-hidden="true">*</span></label>
                        <input id="room_modal_capacity" name="capacity" type="number" min="1" max="999999999" step="1" required>
                    </div>
                </div>
                <div class="form-group room-info-description">
                    <label for="room_modal_description">Description &amp; Features (Optional)</label>
                    <textarea id="room_modal_description" name="description" maxlength="255" rows="8"></textarea>
                </div>
            </div>

            <div class="form-group" style="margin-top: 1.25rem;">

                <div id="modal-room-photo-editor" class="room-upload-area" data-room-dropzone>
                    <input class="room-upload-input" id="modal_room_images" name="room_images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple data-image-input="modal-selected-images">
                    <label class="photo-add-overlay" for="modal_room_images">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="M12 7v10M7 12h10"/></svg>
                        Add photos
                    </label>
                    <label class="room-upload-label" for="modal_room_images">
                        <span class="room-upload-icon">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8" cy="8" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
                        </span>
                        <strong>Add room photos</strong>
                        <span>Drag photos here or choose a file</span>
                        <span class="room-upload-browse">Choose Photos</span>
                    </label>
                    <div id="modal-selected-images" class="room-image-gallery" aria-live="polite"></div>
                    <div id="modal-saved-images" class="room-image-gallery saved-room-photos"></div>
                </div>
            </div>
        </div>

        <div class="room-modal-footer">
            <button type="button" class="btn btn-secondary" data-close-room-modal>Cancel</button>
            <button type="submit" id="room-modal-save-btn" class="btn">Create Room</button>
        </div>
    </form>
</dialog>
<?php require __DIR__.'/maintenance_picker.php'; ?>
