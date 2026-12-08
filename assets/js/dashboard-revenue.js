(() => {
    const dashboard = document.querySelector('[data-dashboard]');
    if (!dashboard) return;

    const rangeForm = dashboard.querySelector('[data-dashboard-range]');
    const range = rangeForm?.elements.range;
    if (range) {
        const from = rangeForm.elements.from;
        const to = rangeForm.elements.to;
        const updateDates = () => {
            const custom = range.value === 'custom';
            from.required = to.required = custom;
            from.disabled = to.disabled = !custom;
            to.min = custom ? from.value : '';
        };
        updateDates();
        range.addEventListener('change', () => {
            updateDates();
            if (range.value === 'custom') from.focus();
            else rangeForm.requestSubmit();
        });
        from.addEventListener('change', updateDates);
    }
    const activityForm = dashboard.querySelector('[data-dashboard-activity]');
    activityForm?.elements.activity.addEventListener('change', () => activityForm.requestSubmit());
    [rangeForm, activityForm].forEach(form => form?.addEventListener('submit', () => {
        dashboard.dataset.loading = '';
        dashboard.setAttribute('aria-busy', 'true');
    }));
    window.addEventListener('pageshow', () => {
        delete dashboard.dataset.loading;
        dashboard.removeAttribute('aria-busy');
    });

    const data = document.getElementById('dashboard-revenue-data');
    const chartCanvas = dashboard.querySelector('[data-dashboard-chart]');
    const chartType = dashboard.querySelector('[data-chart-type]');
    const loading = dashboard.querySelector('[data-chart-loading]');
    const phone = window.matchMedia('(max-width: 640px)');
    function renderCharts() {
        if (loading) loading.hidden = false;
        if (data && typeof Chart === 'function') {
            const points = JSON.parse(data.textContent);
            const money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
            const colors = getComputedStyle(dashboard);
            const color = token => colors.getPropertyValue(token).trim();
            const labels = points.map(point => point.label);
            const amounts = points.map(point => point.amount);
            const axisFont = { family: colors.fontFamily };
            const options = {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { align: 'end', labels: { color: color('--dashboard-muted'), font: { ...axisFont, size: 11 }, boxWidth: 12 } },
                    tooltip: {
                        backgroundColor: color('--dashboard-surface'),
                        titleColor: color('--dashboard-ink'),
                        bodyColor: color('--dashboard-ink'),
                        borderColor: color('--dashboard-line'),
                        borderWidth: 1,
                        titleFont: axisFont,
                        bodyFont: axisFont,
                        callbacks: { label: item => `${item.dataset.label}: ${money.format(item.parsed.y)}` }
                    }
                }
            };
            dashboard.querySelectorAll('canvas').forEach(canvas => Chart.getChart(canvas)?.destroy());
            if (chartCanvas) new Chart(chartCanvas, {
                type: chartType?.value === 'line' ? 'line' : 'bar',
                data: { labels, datasets: [
                    { label: chartCanvas.dataset.seriesLabel || 'Collected', data: amounts,
                        borderColor: color(chartType ? '--accent-red' : '--dashboard-series'),
                        backgroundColor: color(chartType ? '--accent-red' : '--dashboard-series'),
                        borderRadius: 4, maxBarThickness: 28 }
                ] },
                options: { ...options, scales: {
                    x: { grid: { display: false }, ticks: { color: color('--dashboard-muted'), font: axisFont, maxTicksLimit: phone.matches ? 5 : 10, maxRotation: 0 } },
                    y: { beginAtZero: true, grid: { color: color('--dashboard-grid') }, ticks: { color: color('--dashboard-muted'), font: axisFont, callback: value => money.format(value) } }
                } }
            });
            const sparkline = dashboard.querySelector('[data-dashboard-sparkline]');
            if (sparkline && chartCanvas) new Chart(sparkline, {
                type: 'line',
                data: { labels, datasets: [{ data: amounts, borderWidth: 2, tension: .2, borderColor: color('--dashboard-spark'), pointRadius: 0 }] },
                options: { ...options, events: [], plugins: { legend: { display: false }, tooltip: { enabled: false } },
                    scales: { x: { display: false }, y: { display: false, beginAtZero: true } } }
            });
            if (loading) loading.hidden = true;
        } else if (loading) {
            loading.textContent = 'Chart unavailable.';
        }
    }
    renderCharts();
    chartType?.addEventListener('change', renderCharts);
    phone.addEventListener('change', renderCharts);
    new MutationObserver(renderCharts).observe(document.documentElement, {attributes: true, attributeFilter: ['data-theme']});

    const dialog = document.querySelector('[data-month-payments-dialog]');
    const opener = dashboard.querySelector('[data-revenue-payments]');
    if (!dialog || !opener) return;
    const body = dialog.querySelector('[data-month-payments-body]');
    let request;
    opener.addEventListener('click', async () => {
        request?.abort();
        request = new AbortController();
        const { signal } = request;
        body.textContent = 'Loading payments…';
        body.setAttribute('aria-busy', 'true');
        if (!dialog.open) dialog.showModal();
        try {
            const url = new URL(dialog.dataset.endpoint, location.origin);
            url.searchParams.set('from', opener.dataset.start);
            url.searchParams.set('to', opener.dataset.end);
            const response = await fetch(url, { signal, headers: { Accept: 'text/html' } });
            if (!response.ok || response.redirected) throw new Error('Unable to load payments. Please try again.');
            const html = await response.text();
            if (!signal.aborted) {
                body.innerHTML = html;
                body.scrollTop = 0;
            }
        } catch (error) {
            if (!signal.aborted) body.textContent = error.message;
        } finally {
            if (!signal.aborted) body.removeAttribute('aria-busy');
        }
    });
    dialog.querySelector('[data-collection-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        request?.abort();
        opener.focus({ preventScroll: true });
    });
})();
