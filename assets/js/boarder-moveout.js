(() => {
    const dialog = document.getElementById('boarder-moveout-dialog');
    if (!dialog) return;
    const form = dialog.querySelector('form');
    const refundInput = form.elements.refund_payment;
    const refundLabel = refundInput.closest('label');
    const unpaidBanner = form.querySelector('[data-moveout-unpaid]');
    const overrideInput = form.elements.override_unpaid;
    const overrideLabel = overrideInput.closest('label');
    const button = form.querySelector('[type="submit"]');
    let eligibilityRequest;
    let currentBalanceCents = 0;

    async function fetchRefundQuote(clientId, signal) {
        const url = new URL(form.getAttribute('action'), document.baseURI);
        url.searchParams.set('action', 'refund_quote');
        url.searchParams.set('boarder_id', clientId);
        const response = await fetch(url, { signal, headers: { Accept: 'application/json' } });
        const quote = await response.json();
        if (!response.ok || !quote.success) throw new Error(quote.error || 'Unable to calculate the refund.');
        return quote;
    }

    document.addEventListener('click', async event => {
        const trigger = event.target.closest('[data-boarder-moveout]');
        if (!trigger || trigger.disabled) return;
        const menu = trigger.closest('[popover]');
        if (menu?.matches(':popover-open')) menu.hidePopover();
        form.reset();
        const clientId = trigger.dataset.boarderMoveout;
        form.elements.boarder_id.value = clientId;
        refundLabel.hidden = refundInput.disabled = true;
        unpaidBanner.hidden = true;
        unpaidBanner.textContent = '';
        overrideLabel.hidden = overrideInput.disabled = true;
        currentBalanceCents = 0;
        button.disabled = true;
        dialog.querySelector('[data-moveout-name]').textContent = trigger.dataset.boarderName;
        dialog.showModal();
        eligibilityRequest?.abort();
        const request = new AbortController();
        eligibilityRequest = request;
        try {
            const quote = await fetchRefundQuote(clientId, request.signal);
            if (!request.signal.aborted) {
                if (quote.cents > 0) refundLabel.hidden = refundInput.disabled = false;
                currentBalanceCents = Number(quote.balance_cents || 0);
                if (currentBalanceCents > 0) {
                    unpaidBanner.textContent = `Unpaid balance: ${quote.balance_amount}. Settle the balance before move-out or check admin override below.`;
                    unpaidBanner.hidden = false;
                    overrideLabel.hidden = overrideInput.disabled = false;
                }
            }
        } catch (error) {
            if (!request.signal.aborted) await showAppAlert({ icon: 'error', title: 'Unable to check refund eligibility', text: error.message });
        } finally {
            if (eligibilityRequest === request) button.disabled = false;
        }
    });
    dialog.addEventListener('close', () => eligibilityRequest?.abort());
    let reviewing = false;
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (reviewing || button.disabled || !form.reportValidity()) return;
        reviewing = true;
        button.disabled = true;
        try {
            const refund = form.elements.refund_payment.checked;
            const clientId = form.elements.boarder_id.value;
            const stillCurrent = () => dialog.open && form.elements.boarder_id.value === clientId
                && form.elements.refund_payment.checked === refund;
            let quote;
            if (refund) {
                quote = await fetchRefundQuote(clientId);
                if (!quote.cents) throw new Error('There is no refundable rent for this move-out date.');
            }
            if (currentBalanceCents > 0 && !overrideInput.checked) {
                throw new Error('Settle the remaining balance before moving out this boarder, or check the admin override.');
            }
            if (!stillCurrent()) return;
            const confirmed = await confirmWithPassword({
                title: refund ? 'Confirm move-out with refund?' : 'Confirm move-out without refund?',
                text: refund
                    ? `Are you sure the boarder wants a refund of ${quote.amount}? Return it before confirming.`
                    : 'Are you sure the boarder will move out without a refund?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: refund ? 'Confirm refund and move out' : 'Move out without refund',
                customClass: refund ? undefined : { confirmButton: 'move-out-no-refund' },
                focusCancel: true
            }, form);
            if (confirmed && stillCurrent()) {
                form.elements.refund_quote.value = quote?.cents ?? '';
                HTMLFormElement.prototype.submit.call(form);
            }

        } catch (error) {
            await showAppAlert({ icon: 'error', title: 'Unable to move out', text: error.message, customClass: { popup: 'boarder-delete-alert boarder-action-result' } });
        } finally { reviewing = false; button.disabled = false; }
    });
    dialog.querySelectorAll('[data-close-boarder-moveout]').forEach(button => button.addEventListener('click', () => dialog.close()));
})();
