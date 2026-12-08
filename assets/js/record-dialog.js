(() => {
    const dialog = document.querySelector('.record-dialog[data-app-base]');
    if (!dialog || window !== window.top) return;

    const base = dialog.dataset.appBase.replace(/\/$/, '');
    const titles = new Map(['rooms', 'boarders', 'bookings'].map((folder, i) =>
        [base + '/' + folder + '/view.php', ['Room details', 'Boarder profile', 'Booking details'][i]]));
    const balancePath=base+'/payments/index.php';
    let changed = false;

    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || link.target || event.defaultPrevented || event.button !== 0 ||
            event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href);
        const title = url.pathname===balancePath && url.searchParams.has('tenant') ? 'View balance' : titles.get(url.pathname);
        if (url.origin !== location.origin || !title) return;
        const directRoom = url.pathname.endsWith('/boarders/view.php') && url.searchParams.get('manage_room') === '1';
        const dialogTitle = directRoom && url.searchParams.get('choose_room') === '1' ? 'Transfer boarder' : directRoom ? 'Manage Room' : title;
        dialog.classList.toggle('record-dialog-manage-room', directRoom);
        event.preventDefault();
        link.closest('[popover]:popover-open')?.hidePopover();
        url.searchParams.set('record_modal', '1');
        const frame = document.createElement('iframe');
        frame.title = dialogTitle;
        frame.src = url.href;
        frame.addEventListener('room-saved', () => { changed = true; });
        frame.addEventListener('load', () => {
            const child = frame.contentDocument;
            if (!child || !dialog.open) return;
            const path = frame.contentWindow.location.pathname;
            if (!titles.has(path) && path!==balancePath) {
                location.assign(frame.contentWindow.location.href);
                return;
            }
            dialog.querySelector('h2').textContent = directRoom ? dialogTitle : (titles.get(path) || title);
            child.addEventListener('submit', event => {
                if (event.target.method.toLowerCase()==='post' && event.target.id !== 'room-modal-form') changed = true;
            }, true);
            child.addEventListener('keydown', e => {
                if (e.key === 'Escape' && !e.defaultPrevented && !child.querySelector('dialog[open]:not([data-transfer-only]), :popover-open, .swal2-container')) {
                    e.preventDefault();
                    dialog.close();
                }
            });
        });
        dialog.querySelector('h2').textContent = dialogTitle;
        dialog.append(frame);
        dialog.showModal();
    });
    dialog.querySelector('button').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', e => {
        if (e.target !== dialog) return;
        const bounds = dialog.getBoundingClientRect();
        if (e.clientX < bounds.left || e.clientX > bounds.right || e.clientY < bounds.top || e.clientY > bounds.bottom) dialog.close();
    });
    dialog.addEventListener('close', () => {
        dialog.querySelector('iframe')?.remove();
        if (changed) location.reload();
    });
})();
