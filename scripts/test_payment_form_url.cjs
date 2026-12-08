// A hidden field named action must not override the form submission URL.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');

async function verify(advance, confirmed) {
    const listeners = {};
    const body = { addEventListener: (key, fn) => { listeners[key] = fn; } };
    const button = { textContent: 'Record payment', addEventListener() {} };
    const modal = {
        dataset: { paymentEndpoint: '/boarding-house-system/payments/modal.php' },
        querySelector: selector => selector === '[data-payment-body]' ? body : button,
        addEventListener() {}
    };
    const destination = advance ? '../payments/advance.php' : 'billing_action.php?boarder_id=1&invoice_id=2';
    const requests = [];
    const alerts = [];
    let focused = false;
    const location = new URL('http://localhost/boarding-house-system/boarders/index.php');
    const form = {
        action: { name: 'action' },
        dataset: { paymentBalance: '100000', paymentAdvance: advance ? '1' : '0', paymentMonth: 'December 2026' },
        getAttribute: key => key === 'action' ? destination : null,
        querySelector: selector => selector === '[type=submit]' ? button : { focus() { focused = true; } },
        reportValidity: () => true
    };
    const context = {
        location, URL, URLSearchParams,
        document: { getElementById: () => modal, addEventListener() {} },
        FormData: class extends URLSearchParams { constructor() { super({ amount: '1000', action: 'record' }); } },
        showAppAlert: async options => { alerts.push(options); return { isConfirmed: confirmed }; },
        fetch: async (url, options) => {
            requests.push({ url: String(url), options });
            return { ok: false, json: async () => ({ error: 'Test response' }) };
        }
    };
    vm.runInNewContext(fs.readFileSync('assets/js/payment-modal.js', 'utf8'), context);
    await listeners.submit({ target: { closest: () => form }, preventDefault() {} });
    assert.equal(alerts[0].title, advance ? 'Confirm advance payment?' : 'Confirm payment?');
    if (advance) assert.match(alerts[0].text, /December 2026/);
    assert.equal(requests.length, confirmed ? 1 : 0);
    assert.equal(focused, !confirmed);
    if (confirmed) {
        assert.equal(requests[0].url, new URL(destination, location).href);
        assert.equal(requests[0].options.method, 'POST');
        assert.equal(alerts[1].text, 'Test response');
    }
    assert.equal(button.disabled, false);
}
(async () => {
    for (const advance of [false, true]) {
        for (const confirmed of [false, true]) await verify(advance, confirmed);
    }
    console.log('PASS: Regular and advance confirmation, cancellation, POST destination and error recovery.');
})().catch(error => { console.error(error); process.exitCode = 1; });
