// Exercise the current light/dark controls, including persistence across tabs.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const attributes = new Map();
const storage = new Map();
const events = {};
const root = { dataset: {}, classList: new Set() };
const button = {
    getAttribute: key => attributes.get(key),
    setAttribute: (key, value) => attributes.set(key, value),
    querySelector: () => null,
    addEventListener: (key, listener) => { events[key] = listener; }
};
const meta = { setAttribute(key, value) { this[key] = value; } };
const listen = (key, listener) => { events[key] = listener; };
const system = { matches: true, addEventListener: listen };
const context = {
    document: {
        documentElement: root,
        querySelector: () => meta,
        querySelectorAll: () => [button],
        addEventListener: listen
    },
    window: { matchMedia: () => system, addEventListener: listen },
    localStorage: { getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value) },
    setTimeout: () => 1, clearTimeout() {}
};
vm.runInNewContext(fs.readFileSync('assets/js/theme.js', 'utf8'), context);
events.DOMContentLoaded();
function checkTheme(theme, color, pressed) {
    assert.equal(root.dataset.theme, theme);
    assert.equal(meta.content, color);
    assert.equal(attributes.get('aria-pressed'), pressed);
}
checkTheme('dark', '#0B0B0C', 'true');
events.click();
checkTheme('light', '#F7F7F7', 'false');
assert.equal(storage.get('mardia-theme'), 'light');
assert.equal(attributes.get('aria-label'), 'Switch to dark mode');
events.change({ matches: true });
checkTheme('light', '#F7F7F7', 'false');
events.storage({ key: 'mardia-theme', newValue: 'dark' });
checkTheme('dark', '#0B0B0C', 'true');
console.log('PASS: System theme, manual switch, saved preference and cross-tab changes.');
