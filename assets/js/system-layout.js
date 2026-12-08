(() => {
    const rail = window.matchMedia('(min-width: 641px) and (max-width: 1024px)');
    const expandRail = () => {
        if (rail.matches) document.querySelectorAll('.app-sidebar .sidebar-group').forEach(group => { group.open = true; });
    };
    rail.addEventListener('change', expandRail);
    expandRail();

    if (!document.body.classList.contains('app-layout')) return;
    const phone = window.matchMedia('(max-width: 640px)');

    const dashboard = document.querySelector('[data-dashboard]');
    const range = dashboard?.querySelector('[data-dashboard-range]');
    const chartControls = range?.closest('.dashboard-revenue-controls');
    if (chartControls) {
        const placeRange = () => {
            if (phone.matches) dashboard.querySelector('.dashboard-metrics').before(range);
            else chartControls.prepend(range);
        };
        phone.addEventListener('change', placeRange);
        placeRange();
    }

    const logForm = document.querySelector('[data-log-filters]');
    if (logForm) {
        const fields = [...logForm.querySelectorAll(':scope > select, :scope > .activity-mobile-sort, :scope > .activity-custom-range, :scope > [data-log-export], :scope > [data-log-clear]')];
        const slots = fields.map(field => {
            const slot = document.createComment('Filter position');
            field.before(slot);
            return slot;
        });
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'btn btn-secondary mobile-filters-trigger';
        trigger.setAttribute('aria-label', 'Filters');
        trigger.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M7 12h10m-7 5h4"/></svg>';
        trigger.setAttribute('aria-haspopup', 'dialog');
        const sheet = document.createElement('dialog');
        sheet.className = 'mobile-filters-sheet';
        sheet.setAttribute('aria-labelledby', 'mobile-filters-title');
        sheet.innerHTML = '<header class="mobile-filters-heading"><h2 id="mobile-filters-title">Filters</h2><button type="button" class="btn btn-secondary" aria-label="Close filters"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button></header><div class="mobile-filter-fields"></div><footer class="mobile-filter-actions"><button type="button" class="btn btn-secondary" data-clear-mobile-filters>Clear</button><button type="submit" class="btn">Apply</button></footer>';
        logForm.append(trigger, sheet);
        trigger.addEventListener('click', () => sheet.showModal());
        sheet.querySelector('button').addEventListener('click', () => sheet.close());
        sheet.querySelector('[data-clear-mobile-filters]').addEventListener('click', () => {
            for (const name of ['type', 'user', 'range']) logForm.elements[name].value = '';
            logForm.elements.range.dispatchEvent(new Event('change', {bubbles: true}));
            logForm.requestSubmit();
        });
        logForm.addEventListener('submit', () => { if (sheet.open) sheet.close(); });
        sheet.addEventListener('click', event => {
            if (event.target === sheet && event.clientY < sheet.getBoundingClientRect().top) sheet.close();
        });
        sheet.addEventListener('close', () => { if (phone.matches) trigger.focus(); });
        const placeFilters = () => {
            if (phone.matches) sheet.querySelector('.mobile-filter-fields').append(...fields);
            else {
                if (sheet.open) sheet.close();
                fields.forEach((field, i) => slots[i].after(field));
            }
        };
        phone.addEventListener('change', placeFilters);
        placeFilters();
    }
    const tableContainers = '.table-wrap, .payment-modal-table';
    let scheduled = false;

    function updateTables() {
        scheduled = false;
        document.querySelectorAll(tableContainers).forEach(container => {
            const table = container.querySelector(':scope > table');
            const header = table?.tHead?.rows[0];
            if (!header) return;
            container.classList.add('system-responsive-table');
            table.setAttribute('role', 'table');
            const labels = Array.from(header.cells).map(cell => cell.textContent.trim() || cell.getAttribute('aria-label') || '');
            for (const section of table.tBodies) {
                section.setAttribute('role', 'rowgroup');
                for (const row of section.rows) {
                    row.setAttribute('role', 'row');
                    for (const [index, cell] of Array.from(row.cells).entries()) {
                        cell.setAttribute('role', 'cell');
                        if (row.cells.length !== labels.length) continue;
                        cell.dataset.columnLabel = labels[index];
                        if (!table.closest('.system-directory')) continue;
                        const label = labels[index];
                        if (/^(Name|Applicant Name)$/.test(label) || cell.querySelector('.room-details-link')) cell.classList.add('mobile-row-name');
                        if (/^(Status|Payment status)$/.test(label)) cell.classList.add('mobile-row-status');
                        if (/^(Payments?|Actions?)$/.test(label) && label !== 'Payment status' && !cell.querySelector('.renter-payment-status')) cell.classList.add('mobile-row-actions');
                        if (/^(Permissions|Created|Reference)$/.test(label)) cell.classList.add('mobile-row-extra');
                    }
                    const actions = row.querySelector('td.actions');
                    if (actions && row.querySelector('.mobile-row-extra') && !actions.querySelector('.mobile-row-more')) {
                        const details = document.createElement('button');
                        details.type = 'button';
                        details.className = 'btn btn-secondary mobile-row-more';
                        details.textContent = 'More details';
                        details.setAttribute('aria-expanded', 'false');
                        details.addEventListener('click', () => {
                            const expanded = row.toggleAttribute('data-mobile-details');
                            details.setAttribute('aria-expanded', String(expanded));
                            details.textContent = expanded ? 'Fewer details' : 'More details';
                        });
                        actions.prepend(details);
                    }
                }
            }
        });
    }

    const observer = new MutationObserver(() => {
        if (scheduled) return;
        scheduled = true;
        requestAnimationFrame(updateTables);
    });
    observer.observe(document.body, { childList: true, subtree: true });
    updateTables();
})();
