<dialog id="payment-modal" aria-labelledby="payment-modal-title" data-payment-endpoint="<?= APP_BASE ?>/payments/modal.php">
    <header class="payment-modal-header">
        <h2 id="payment-modal-title">Manage Payment</h2>
        <nav class="payment-view-nav" aria-label="Payment views">
            <button type="button" class="btn btn-secondary" data-payment-view="payments" aria-pressed="true" aria-controls="payment-view-content">Payments</button>
            <button type="button" class="btn btn-secondary" data-payment-view="history" aria-pressed="false" aria-controls="payment-view-content">History</button>
        </nav>
        <button type="button" class="payment-modal-close" data-payment-close aria-label="Close payments"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button>
    </header>
    <div data-payment-message role="status" hidden></div>
    <div class="payment-modal-body" id="payment-view-content" data-payment-body></div>
</dialog>
<script src="<?= APP_BASE ?>/assets/js/payment-modal.js?v=<?= filemtime(__DIR__.'/../assets/js/payment-modal.js') ?>" defer></script>
