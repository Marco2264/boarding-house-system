(() => {
    const dialog = document.getElementById('boarder-edit-dialog');
    const form = document.getElementById('boarder-edit-form');
    const trigger = document.querySelector('[data-edit-boarder-profile], [data-add-boarder]');
    if (!dialog || !form || !trigger) return;
    const error = form.querySelector('[data-boarder-edit-error]');
    const save = form.querySelector('[data-boarder-edit-save]');
    const occupation = form.elements.occupation;
    const creating = form.dataset.mode === 'create';
    const saveLabel = creating ? 'Create Boarder' : 'Change';
    let saving = false;
    let addressLoading = false;
    let addressController;
    const addressKeys = ['province_code','city_code','barangay_code'];
    const initialAddress = Object.fromEntries(addressKeys.map(key => [key, {code:form.elements[key].value, name:form.elements[key].selectedOptions[0]?.textContent}]));
    const addressStatus = form.querySelector('[data-edit-address-status]');
    const addressRetry = form.querySelector('[data-edit-address-retry]');
    const addressPickers = creating ? Object.fromEntries(addressKeys.map(key => [
        key, createAddressPicker(form.elements[key])
    ])) : {};
    function fillAddress(key, items, code='') {
        const select = form.elements[key];
        const prompt = select.options[0].textContent;
        select.replaceChildren(new Option(prompt, ''), ...items.map(item => new Option(item.name,item.code)));
        select.value = code;
        addressPickers[key]?.sync();
    }
    function validateAddress() {
        const changed = addressKeys.some(key => form.elements[key].value !== initialAddress[key].code) || form.elements.address_line.value !== form.elements.address_line.defaultValue;
        addressKeys.forEach(key => {
            if (creating) addressPickers[key].input.required = true;
            else form.elements[key].required = changed;
        });
    }
    async function loadAddress(start, restore={}) {
        addressController?.abort();
        addressController = new AbortController();
        const signal = addressController.signal;
        addressLoading = true;
        save.disabled = true;
        addressRetry.hidden = true;
        addressStatus.textContent = 'Loading address choices…';
        addressKeys.forEach(key => {
            form.elements[key].disabled = true;
            addressPickers[key]?.sync();
        });
        async function choices(kind, parent='') {
            const url = new URL(form.dataset.catalogUrl, location.origin);
            url.search = new URLSearchParams({kind,parent});
            const response = await fetch(url,{signal,headers:{Accept:'application/json'}});
            const data = await response.json();
            if (!response.ok || !Array.isArray(data.items)) throw new Error(data.error || 'Unable to load address choices.');
            return data.items;
        }
        try {
            if (start === 'provinces') fillAddress('province_code',await choices('provinces'),restore.province_code || form.elements.province_code.value);
            if (start !== 'barangays' && form.elements.province_code.value) fillAddress('city_code',await choices('cities',form.elements.province_code.value),restore.city_code || '');
            if (form.elements.city_code.value) fillAddress('barangay_code',await choices('barangays',form.elements.city_code.value),restore.barangay_code || '');
            addressStatus.textContent = '';
        } catch (failure) {
            if (failure.name === 'AbortError') return;
            addressStatus.textContent = failure.message || 'Address choices are unavailable. Please retry.';
            addressRetry.hidden = false;
        } finally {
            if (!signal.aborted) {
                addressLoading = false;
                save.disabled = saving;
                form.elements.province_code.disabled = false;
                form.elements.city_code.disabled = !form.elements.province_code.value;
                form.elements.barangay_code.disabled = !form.elements.city_code.value;
                addressKeys.forEach(key => addressPickers[key]?.sync());
                validateAddress();
            }
        }
    }
    function restoreAddress() {
        const restore = Object.fromEntries(addressKeys.map(key => [key,form.elements[key].value]));
        loadAddress('provinces',restore);
    }
    form.elements.province_code.addEventListener('change', () => {
        fillAddress('city_code',[]); fillAddress('barangay_code',[]); loadAddress('cities');
    });
    form.elements.city_code.addEventListener('change', () => {
        fillAddress('barangay_code',[]); loadAddress('barangays');
    });
    form.elements.barangay_code.addEventListener('change',validateAddress);
    form.elements.address_line.addEventListener('input',validateAddress);
    addressRetry.addEventListener('click',restoreAddress);
    function classification() {
        occupation.disabled = form.elements.boarder_type.value === 'student';
        occupation.required = !occupation.disabled;
    }
    function age() {
        const value = form.elements.birthday.value;
        const birthday = value ? new Date(value + 'T00:00:00') : null;
        const today = new Date();
        let years = birthday ? today.getFullYear() - birthday.getFullYear() : '';
        if (birthday && (today.getMonth() < birthday.getMonth() || (today.getMonth() === birthday.getMonth() && today.getDate() < birthday.getDate()))) years--;
        form.querySelector('[data-boarder-edit-age]').value = years;
    }
    trigger.addEventListener('click', event => {
        event.preventDefault();
        const menu = document.getElementById('boarder-profile-menu');
        if (menu?.matches(':popover-open')) menu.hidePopover();
        form.reset();
        addressKeys.forEach(key => fillAddress(key,initialAddress[key].code ? [{code:initialAddress[key].code,name:initialAddress[key].name}] : [],initialAddress[key].code));
        classification();
        error.hidden = true;
        dialog.showModal();
        restoreAddress();
    });
    const openHash = creating ? '#add-boarder' : '#edit-profile';
    if (location.hash === openHash) trigger.click();
    window.addEventListener('hashchange', () => {
        if (location.hash === openHash && !dialog.open) trigger.click();
    });
    form.elements.boarder_type.addEventListener('change', classification);
    form.elements.birthday.addEventListener('input', age);
    dialog.querySelectorAll('[data-close-boarder-edit]').forEach(button => button.addEventListener('click', () => {
        if (!saving) dialog.close();
    }));
    dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    dialog.addEventListener('close', () => (document.querySelector('[popovertarget="boarder-profile-menu"]') || trigger).focus({preventScroll:true}));
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving || addressLoading || !form.reportValidity()) return;
        saving = true;
        save.disabled = true;
        save.textContent = 'Saving…';
        error.hidden = true;
        form.setAttribute('aria-busy', 'true');
        try {
            const body = new FormData(form);
            addressKeys.forEach(key => body.set(key,form.elements[key].value));
            const response = await fetch(form.action, {method:'POST', body, headers:{Accept:'application/json'}});
            const data = await response.json().catch(() => null);
            if (!response.ok || !data?.success) throw new Error(data?.error || 'Unable to save changes. Please refresh the page and try again.');
            if (creating && data.redirect) window.location.assign(data.redirect);
            else window.location.reload();
        } catch (failure) {
            error.textContent = failure.message || 'Unable to save changes. Please try again.';
            error.hidden = false;
            error.scrollIntoView({block:'nearest'});
        } finally {
            saving = false;
            save.disabled = false;
            save.textContent = saveLabel;
            form.removeAttribute('aria-busy');
        }
    });
})();
