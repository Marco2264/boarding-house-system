function createAddressPicker(select) {
    const label = select.labels[0];
    const picker = document.createElement('div');
    picker.className = 'boarder-address-picker';
    const input = document.createElement('input');
    input.type = 'search';
    input.id = select.id + '-search';
    input.placeholder = 'Search or choose';
    input.autocomplete = 'off';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    const list = document.createElement('div');
    list.id = select.id + '-choices';
    list.className = 'boarder-address-choices';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', label.textContent);
    input.setAttribute('aria-controls', list.id);
    label.htmlFor = input.id;
    select.hidden = true;
    picker.append(input, list);
    select.after(picker);
    let visibleOptions = [];
    let activeIndex = -1;

    function close() {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        input.value = select.value ? select.selectedOptions[0].textContent : '';
        input.setCustomValidity('');
    }
    function choose(option) {
        select.value = option.value;
        close();
        select.dispatchEvent(new Event('change', {bubbles: true}));
    }
    function open(query = '') {
        visibleOptions = Array.from(select.options).filter(option =>
            option.value && option.textContent.toLocaleLowerCase().includes(query.toLocaleLowerCase())
        );
        activeIndex = -1;
        input.removeAttribute('aria-activedescendant');
        list.replaceChildren(...visibleOptions.map((option, index) => {
            const item = document.createElement('div');
            item.id = list.id + '-' + index;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', String(option.selected));
            item.textContent = option.textContent;
            item.addEventListener('pointerdown', event => event.preventDefault());
            item.addEventListener('click', () => choose(option));
            return item;
        }));
        if (!visibleOptions.length) {
            const empty = document.createElement('p');
            empty.textContent = 'No matches';
            list.append(empty);
        }
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    }
    input.addEventListener('click', () => { if (list.hidden) open(); });
    input.addEventListener('focus', () => input.select());
    input.addEventListener('input', () => {
        input.setCustomValidity('Choose a location from the list.');
        open(input.value.trim());
    });
    input.addEventListener('blur', close);
    input.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (list.hidden) open();
            if (!visibleOptions.length) return;
            const direction = event.key === 'ArrowDown' ? 1 : -1;
            activeIndex = activeIndex < 0 && direction < 0
                ? visibleOptions.length - 1
                : (activeIndex + direction + visibleOptions.length) % visibleOptions.length;
            const item = list.children[activeIndex];
            input.setAttribute('aria-activedescendant', item.id);
            list.querySelector('[data-active]')?.removeAttribute('data-active');
            item.setAttribute('data-active', '');
            item.scrollIntoView({block:'nearest'});
        } else if (event.key === 'Enter' && !list.hidden) {
            event.preventDefault();
            const option = visibleOptions[activeIndex] || (visibleOptions.length === 1 ? visibleOptions[0] : null);
            if (option) choose(option);
        } else if (event.key === 'Escape' && !list.hidden) {
            event.preventDefault();
            event.stopPropagation();
            close();
        }
    });
    close();
    input.required = select.required;
    select.required = false;
    return {
        input,
        sync() {
            close();
            input.disabled = select.disabled;
        }
    };
}