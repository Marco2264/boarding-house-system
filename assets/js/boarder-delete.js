let boarderDeletePending = false;
document.addEventListener('submit', async event => {
    const form = event.target.closest('[data-delete-boarder]');
    if (!form) return;
    event.preventDefault();
    if (boarderDeletePending || form.dataset.deleting === 'true') return;
    boarderDeletePending = true;
    const submitter = event.submitter;
    const popover = form.closest('[popover]');
    if (popover?.matches(':popover-open')) popover.hidePopover();
    try {
        const url = new URL(form.action, window.location.href);
        url.searchParams.set('boarder_id', form.elements.boarder_id.value);
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        const summary = await response.json();
        if (!response.ok || !summary.success) throw new Error(summary.error || 'Unable to review this deletion.');
        const message = document.createElement('span');
        const renterName = document.createElement('strong');
        renterName.textContent = form.dataset.deleteBoarder;
        message.append('Delete ', renterName, "'s profile and release their room? Financial history will be retained.");
        const confirmed = await confirmWithPassword({
            title: 'Delete boarder?',
            html: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#dc2626',
            focusCancel: true,
            returnFocus: false,
            customClass: { popup: 'boarder-delete-alert boarder-delete-confirm' }
        }, form);
        if (confirmed) {
            form.dataset.deleting = 'true';
            HTMLFormElement.prototype.submit.call(form);
            return;
        }
        const trigger = popover?.id && document.querySelector(`[popovertarget="${popover.id}"]`);
        (trigger || submitter)?.focus();
    } catch (error) {
        await showAppAlert({ icon: 'error', title: 'Unable to delete boarder', text: error.message || 'Please try again.', customClass: { popup: 'boarder-delete-alert boarder-action-result' } });
    } finally {
        boarderDeletePending = false;
    }
});

// These one-time notices survive the server redirect after a boarder action.
const boarderActionNotice = document.querySelector('[data-boarder-action-notice]');
if (boarderActionNotice) {
    const success = boarderActionNotice.dataset.type === 'success';
    showAppAlert({
        icon: success ? 'success' : 'error',
        title: success ? 'Done' : 'Unable to complete action',
        text: boarderActionNotice.dataset.message,
        confirmButtonText: 'OK',
        confirmButtonColor: '#27272a',
        timer: success ? 3000 : undefined,
        timerProgressBar: success,
        customClass: { popup: 'boarder-delete-alert boarder-action-result' }
    });
    boarderActionNotice.remove();
}

window.addEventListener('pageshow', () => {
    document.querySelectorAll('[data-delete-boarder]').forEach(form => delete form.dataset.deleting);
    boarderDeletePending = false;
});
