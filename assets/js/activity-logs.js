(() => {
    const root = document.querySelector('[data-activity-logs]');
    if (!root) return;
    const form = root.querySelector('[data-log-filters]');
    const search = form.elements.q;
    const sortField = form.querySelector('[data-log-sort-field]');
    const sortDirection = form.querySelector('[data-log-sort-direction]');
    let results = root.querySelector('[data-log-results]');
    let request;
    let timer;

    function formUrl(source) {
        const url = new URL(source.action, document.baseURI);
        const fields = new FormData(source);
        for (const [key, value] of fields) {
            if (value !== '') url.searchParams.set(key, value);
        }
        if (url.searchParams.get('range') !== 'custom') {
            url.searchParams.delete('from');
            url.searchParams.delete('to');
        }
        return url;
    }

    function updateDates() {
        const custom = form.elements.range.value === 'custom';
        form.elements.from.required = form.elements.to.required = custom;
        form.elements.to.min = custom ? form.elements.from.value : '';
    }

    function setLoading(on) {
        results.setAttribute('aria-busy', String(on));
        results.querySelector('[data-log-skeleton]').hidden = !on;
        results.querySelector('[data-log-entries]').hidden = on;
    }

    async function load(url, focus) {
        clearTimeout(timer);
        request?.abort();
        const controller = new AbortController();
        request = controller;
        setLoading(true);

        try {
            const response = await fetch(url, { signal: controller.signal, headers: { Accept: 'text/html' } });
            if (!response.ok || new URL(response.url).pathname !== url.pathname) throw new Error('Logs unavailable');
            const html = await response.text();
            if (controller.signal.aborted) return;
            const page = new DOMParser().parseFromString(html, 'text/html');
            const replacement = page.querySelector('[data-log-results]');
            const nextForm = page.querySelector('[data-log-filters]');
            if (!replacement || !nextForm) throw new Error('Logs unavailable');

            results.replaceWith(replacement);
            results = replacement;
            for (const name of ['q', 'type', 'user', 'range', 'from', 'to', 'sort', 'direction', 'per_page']) {
                form.elements[name].value = nextForm.elements[name].value;
            }
            sortField.value = form.elements.sort.value;
            sortDirection.value = form.elements.direction.value;
            updateDates();

            const exportLink = form.querySelector('[data-log-export]');
            exportLink.href = nextForm.querySelector('[data-log-export]').getAttribute('href');
            form.querySelector('[data-log-clear]').hidden = nextForm.querySelector('[data-log-clear]').hidden;

            if (location.href !== url.href) history.pushState(null, '', url);
            if (focus === 'summary') {
                const status = results.querySelector('[role="status"]');
                status.tabIndex = -1;
                status.focus({ preventScroll: true });
            } else if (focus) {
                results.querySelector(`[data-log-sort="${CSS.escape(focus)}"]`)?.focus({ preventScroll: true });
            }
        } catch (error) {
            if (!controller.signal.aborted) location.assign(url);
        } finally {
            if (request === controller && !controller.signal.aborted) setLoading(false);
        }
    }

    updateDates();
    form.elements.from.addEventListener('change', updateDates);
    search.addEventListener('input', () => {
        clearTimeout(timer);
        request?.abort();
        setLoading(false);
        timer = setTimeout(() => form.requestSubmit(), 300);
    });

    root.addEventListener('change', event => {
        const field = event.target;
        if (field.matches('[data-log-sort-field], [data-log-sort-direction]')) {
            form.elements.sort.value = sortField.value;
            form.elements.direction.value = sortDirection.value;
            if (!field.closest('.mobile-filters-sheet[open]')) form.requestSubmit();
        } else if (field.matches('select[name="type"], select[name="user"], select[name="range"]')) {
            updateDates();
            if (field.name === 'range' && field.value === 'custom') form.elements.from.focus();
            else if (!field.closest('.mobile-filters-sheet[open]')) form.requestSubmit();
        } else if (field.matches('#activity-page-size')) {
            field.form.requestSubmit();
        }
    });

    root.addEventListener('submit', event => {
        if (event.target !== form && !event.target.matches('[data-log-page-size]')) return;
        event.preventDefault();
        load(formUrl(event.target), event.target === form ? null : 'summary');
    });

    root.addEventListener('click', event => {
        const expand = event.target.closest('[data-log-expand]');
        if (expand) {
            const id = expand.getAttribute('aria-controls');
            const row = document.getElementById(id);
            row.hidden = !row.hidden;
            for (const button of root.querySelectorAll(`[aria-controls="${CSS.escape(id)}"]`)) {
                button.setAttribute('aria-expanded', String(!row.hidden));
            }
            return;
        }
        const link = event.target.closest('[data-log-nav], [data-log-clear]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        load(new URL(link.href), link.dataset.logSort || 'summary');
    });

    window.addEventListener('popstate', () => location.reload());
})();
