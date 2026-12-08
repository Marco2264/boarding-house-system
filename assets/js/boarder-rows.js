(() => {
    const form = document.querySelector('[data-boarder-search-form]');
    const results = document.querySelector('[data-boarder-results]');
    if (form && results) {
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
                const updated = doc.querySelector('[data-boarder-results]');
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
        input?.addEventListener('input', () => {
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
    }

    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-boarder-actions]');
        if (trigger) {
            const menu = document.getElementById(trigger.getAttribute('popovertarget'));
            positionDropdown(trigger, menu, 190);
            return;
        }
        if (event.target.closest('.room-table-menu')) return;
        const row = event.target.closest('[data-boarder-row]');
        if (!row) return;
        if (event.target.closest('a, button, input, select, textarea, form')) return;
        if (window.getSelection().toString()) return;
        row.querySelector('.boarder-profile-link').click();
    });
})();

