(() => {
    const phone = matchMedia('(max-width: 640px)');
    const sheet = document.createElement('dialog');
    sheet.className = 'mobile-record-sheet';
    sheet.setAttribute('aria-labelledby', 'mobile-record-sheet-title');
    sheet.innerHTML = '<header><h2 id="mobile-record-sheet-title">Actions</h2><button type="button" aria-label="Close actions"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button></header><div data-record-sheet-actions></div>';
    document.body.append(sheet);
    const actions = sheet.querySelector('[data-record-sheet-actions]');
    let opener;
    sheet.querySelector('header button').addEventListener('click', () => sheet.close());
    sheet.addEventListener('click', event => {
        if (event.target === sheet && event.clientY < sheet.getBoundingClientRect().top) sheet.close();
    });
    sheet.addEventListener('close', () => {
        if (!document.querySelector('dialog[open]')) opener?.focus();
        actions.replaceChildren();
    });
    phone.addEventListener('change', () => { if (!phone.matches && sheet.open) sheet.close(); });

    const sourceFor = card => document.querySelector('[data-record-source="' + CSS.escape(card.dataset.recordKey) + '"]');
    const controlsFor = card => [...(sourceFor(card)?.querySelectorAll('.room-table-menu > a, .room-table-menu > form > button') ?? [])];

    function addAction(label, callback, destructive = false) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        if (destructive) button.className = 'is-destructive';
        button.addEventListener('click', () => { sheet.close(); callback(); });
        actions.append(button);
        return button;
    }

    document.addEventListener('click', event => {
        if (!phone.matches) return;
        const create = event.target.closest('[data-record-create]');
        if (create) {
            const selector = {boarder: '[data-add-boarder]', room: '[data-open-room-modal="add"]', user: '[data-open-create-user]'}[create.dataset.recordCreate];
            if (selector) document.querySelector(selector)?.click();
            return;
        }
        const card = event.target.closest('.record-card');
        if (!card) return;
        const expand = event.target.closest('[data-record-expand]');
        if (expand) {
            const expanded = card.toggleAttribute('data-expanded');
            expand.setAttribute('aria-expanded', String(expanded));
            card.querySelector('.record-card__details').hidden = !expanded;
            return;
        }
        const menu = event.target.closest('[data-record-menu]');
        if (menu) {
            opener = menu;
            sheet.querySelector('h2').textContent = card.querySelector('.record-card__title').textContent;
            addAction('View', () => card.querySelector('[data-record-view]').click());
            const controls = controlsFor(card).sort((a, b) => Number(a.textContent.trim() === 'Delete') - Number(b.textContent.trim() === 'Delete'));
            for (const control of controls) {
                const label = control.textContent.trim();
                addAction(label, () => control.click(), label === 'Delete' || label === 'Reject').disabled = control.disabled;
            }
            sheet.showModal();
            return;
        }
        const footerAction = event.target.closest('[data-record-action]');
        if (footerAction) {
            sourceFor(card)?.querySelector(footerAction.dataset.recordAction)?.click();
            return;
        }
        const link = event.target.closest('[data-record-view]');
        if (link && !event.defaultPrevented && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            const edit = sourceFor(card)?.querySelector('td [data-open-edit-user]');
            if (edit) { event.preventDefault(); edit.click(); }
        }
    });

    const relative = new Intl.RelativeTimeFormat(undefined, {numeric: 'auto', style: 'short'});
    function updateTimes() {
        for (const time of document.querySelectorAll('[data-record-relative]')) {
            const seconds = (Date.parse(time.dateTime) - Date.now()) / 1000;
            const [unit, duration] = Math.abs(seconds) < 60 ? ['second', 1] :
                Math.abs(seconds) < 3600 ? ['minute', 60] :
                Math.abs(seconds) < 86400 ? ['hour', 3600] : ['day', 86400];
            const label = relative.format(Math.round(seconds / duration), unit);
            if (time.textContent !== label) time.textContent = label;
        }
    }
    const logs = document.querySelector('[data-activity-logs]');
    if (logs) {
        new MutationObserver(updateTimes).observe(logs, {childList: true, subtree: true});
        updateTimes();
    }
})();
