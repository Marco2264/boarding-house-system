(() => {
    const form = document.querySelector('[data-room-search-form]');
    const results = document.querySelector('[data-room-results]');
    if (!form || !results) return;
    const input = form.elements.q;
    let timer;
    let controller;
    let revision = 0;
    async function search() {
        const current = ++revision;
        controller?.abort();
        controller = new AbortController();
        const url = new URL(window.location.href);
        url.search = new URLSearchParams(new FormData(form)).toString();
        results.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, {signal: controller.signal});
            if (!response.ok) throw new Error('Search failed');
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const updated = doc.querySelector('[data-room-results]');
            if (!updated) throw new Error('Results unavailable');
            if (current !== revision) return;
            results.replaceChildren(...updated.childNodes);
            history.replaceState(null, '', url);
        } catch (error) {
            if (error.name !== 'AbortError' && current === revision) window.location.assign(url);
        } finally {
            if (current === revision) results.removeAttribute('aria-busy');
        }
    }
    input.addEventListener('input', () => {
        clearTimeout(timer);
        ++revision;
        controller?.abort();
        timer = setTimeout(search, 300);
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        clearTimeout(timer);
        search();
    });
})();

document.querySelectorAll('.room-actions-menu').forEach(menu => {
    document.addEventListener('click', event => {
        if (!menu.contains(event.target)) menu.open = false;
    });
    menu.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
});
let roomDeletionPending = false;
document.addEventListener('submit', async event => {
    const form = event.target.closest('[data-delete-room]');
    if (!form) return;
    event.preventDefault();
    if (roomDeletionPending) return;
    roomDeletionPending = true;
    const popover = form.closest('[popover]');
    const trigger = popover ? document.querySelector(`[popovertarget="${CSS.escape(popover.id)}"]`) : event.submitter;
    if (popover?.matches(':popover-open')) popover.hidePopover();
    try {
        const message = document.createElement('span');
        const roomName = document.createElement('strong');
        roomName.textContent = form.dataset.deleteRoom;
        message.append('Permanently delete ', roomName, ' and its photos?');
        const confirmed = await confirmWithPassword({
            title: 'Delete room?',
            html: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete room',
            cancelButtonText: 'Cancel',
            focusCancel: true,
            returnFocus: false,
            customClass: { popup: 'boarder-delete-alert boarder-delete-confirm' }
        }, form);
        if (confirmed) {
            HTMLFormElement.prototype.submit.call(form);
            return;
        }
        trigger?.focus();
    } finally {
        roomDeletionPending = false;
    }
});
document.addEventListener('click', event => {
    const trigger = event.target.closest('.room-table-more');
    if (trigger) {
        const menu = document.getElementById(trigger.getAttribute('popovertarget'));
        if (!menu || menu.matches(':popover-open')) return;
        menu.addEventListener('toggle', () => {
            if (!menu.matches(':popover-open')) return;
            const rect = trigger.getBoundingClientRect();
            const gutter = 8, gap = 4;
            menu.style.maxHeight = 'none';
            const size = menu.getBoundingClientRect();
            const below = innerHeight - rect.bottom - gap - gutter;
            const above = rect.top - gap - gutter;
            const openAbove = size.height > below && above > below;
            menu.style.maxHeight = Math.max(0, openAbove ? above : below) + 'px';
            menu.style.top = (openAbove ? Math.max(gutter, rect.top - gap - size.height) : rect.bottom + gap) + 'px';
            menu.style.left = Math.max(gutter, Math.min(rect.right - size.width, innerWidth - size.width - gutter)) + 'px';
            menu.style.overflowY = 'auto';
        }, {once:true});
    }
    const action = event.target.closest('[data-open-room-modal]');
    action?.closest('.room-table-menu')?.hidePopover();
});

(() => {
    const dialog = document.getElementById('room-renters-dialog');
    if (!dialog) return;
    const form = dialog.querySelector('form');
    const choices = [...form.querySelectorAll('input[type="checkbox"]')];
    const count = dialog.querySelector('[data-room-renter-count]');
    const add = form.querySelector('[type="submit"]');
    let spaces = 0;

    function updateSelection() {
        const selected = choices.filter(choice => choice.checked).length;
        choices.forEach(choice => { choice.disabled = !choice.checked && selected >= spaces; });
        count.textContent = spaces ? `${selected} selected · ${spaces} available` : 'No available spaces.';
        add.disabled = selected === 0 || selected > spaces;
    }

    document.addEventListener('click', event => {
        const link = event.target.closest('[data-room-add-renters]');
        if (!link) return;
        event.preventDefault();
        link.closest('[popover]')?.hidePopover();
        form.reset();
        form.elements.room_id.value = link.dataset.roomAddRenters;
        spaces = Number(link.dataset.roomSpaces);
        dialog.querySelector('h2').textContent = 'Add Boarder · ' + link.dataset.roomName;
        updateSelection();
        dialog.showModal();
    });
    form.addEventListener('change', updateSelection);
    dialog.querySelectorAll('[data-close-room-renters]').forEach(button => {
        button.addEventListener('click', () => dialog.close());
    });
})();

(() => {
    const picker = document.getElementById('transfer-tenant-picker');
    if (!picker) return;
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-transfer-picker]');
        if (!trigger) return;
        event.preventDefault();
        const menu = trigger.closest('[popover]');
        picker.querySelector('tbody').replaceChildren(menu.querySelector('template[data-transfer-options]').content.cloneNode(true));
        if (menu.matches(':popover-open')) menu.hidePopover();
        picker.showModal();
    });
    picker.addEventListener('click', event => {
        if (event.target.closest('a')) picker.close();
    });
})();
