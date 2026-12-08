<dialog class="record-dialog maintenance-picker" aria-label="Maintenance transfer" data-maintenance-picker>
    <header class="payment-modal-header"><h2 data-title>Maintenance transfer</h2></header>
    <div class="record-pane">
        <p data-message aria-live="polite"></p>
        <div class="table-card room-renter-choices" hidden>
            <div class="table-wrap"><table><thead></thead><tbody></tbody></table></div>
        </div>
        <div class="room-renter-actions">
            <button type="button" class="btn" data-next>Transfer</button>
            <button type="button" class="btn btn-secondary" data-cancel>Cancel</button>
        </div>
    </div>
</dialog>
<script src="<?= APP_BASE ?>/assets/js/maintenance-picker.js?v=<?= filemtime(__DIR__.'/../assets/js/maintenance-picker.js') ?>" defer></script>
