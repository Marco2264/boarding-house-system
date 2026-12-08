const form = document.getElementById('boarder-form');
const province = document.getElementById('province_code');
const city = document.getElementById('city_code');
const barangay = document.getElementById('barangay_code');
const addressStatus = document.getElementById('address-status');
const retry = document.getElementById('retry-address');
const reservationAddressPickers = form.hasAttribute('data-booking-wizard')
    ? new Map([province, city, barangay].map(select => [select, createAddressPicker(select)]))
    : new Map();
let addressController;
async function catalog(kind, params, signal) {
    const url = new URL(form.dataset.catalogUrl, window.location.origin);
    url.search = new URLSearchParams({kind, ...params});
    const response = await fetch(url, {signal});
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || 'Unable to load choices. Please retry.');
    return data.items;
}
function fill(select, items, selected = '') {
    const placeholder = select.options[0].textContent;
    select.replaceChildren(new Option(placeholder, ''));
    for (const item of items) select.add(new Option(item.name, item.code));
    select.value = selected;
    reservationAddressPickers.get(select)?.sync();
}
async function loadAddress(start, restore = {}) {
    addressController?.abort();
    addressController = new AbortController();
    const signal = addressController.signal;
    retry.hidden = true;
    addressStatus.textContent = 'Loading address choices…';
    try {
        if (start === 'provinces') {
            province.disabled = true;
            reservationAddressPickers.get(province)?.sync();
            fill(province, await catalog('provinces', {}, signal), restore.province || province.value);
        }
        if (start !== 'barangays' && province.value) {
            city.disabled = true;
            reservationAddressPickers.get(city)?.sync();
            fill(city, await catalog('cities', {parent: province.value}, signal), restore.city || '');
        }
        if (city.value) {
            barangay.disabled = true;
            reservationAddressPickers.get(barangay)?.sync();
            fill(barangay, await catalog('barangays', {parent: city.value}, signal), restore.barangay || '');
        }
        addressStatus.textContent = form.hasAttribute('data-booking-wizard') ? '' : 'Choose province, city / municipality, then barangay.';
    } catch (error) {
        if (error.name === 'AbortError') return;
        addressStatus.textContent = error.message;
        retry.hidden = false;
    } finally {
        if (!signal.aborted) {
            province.disabled = false;
            city.disabled = !province.value;
            barangay.disabled = !city.value;
            reservationAddressPickers.forEach(picker => picker.sync());
        }
    }
}
province.addEventListener('change', () => {
    fill(city, []);
    fill(barangay, []);
    loadAddress('cities');
});
city.addEventListener('change', () => {
    fill(barangay, []);
    loadAddress('barangays');
});
function restoreAddress() {
    loadAddress('provinces', {province: province.value, city: city.value, barangay: barangay.value});
}
retry.addEventListener('click', restoreAddress);
restoreAddress();

const classification = document.getElementById('boarder_type');
const occupationFields = document.getElementById('occupation-fields');
const occupationSearch = document.getElementById('occupation-search');
function updateClassification() {
    const working = classification.value === 'working';
    occupationFields.hidden = !working;
    occupationSearch.disabled = !working;
    occupationSearch.required = working;
}
classification.addEventListener('change', updateClassification);
updateClassification();
