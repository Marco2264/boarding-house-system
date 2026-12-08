(() => {
    const dialog = document.querySelector('[data-maintenance-picker]');
    if (!dialog || dialog.dataset.ready) return;
    dialog.dataset.ready = '1';
    const title = dialog.querySelector('[data-title]');
    const message = dialog.querySelector('[data-message]');
    const card = dialog.querySelector('.table-card');
    const body = card.querySelector('tbody');
    const next = dialog.querySelector('[data-next]');
    let toggle, tenants, rooms, plan, selected, step, request;

    function clearPlan(form) {
        form.querySelectorAll('[data-transfer-plan]').forEach(el => el.remove());
    }

    function close(keep) {
        request?.abort();
        if (!keep) toggle.checked = !toggle.checked;
        dialog.close();
        toggle.focus();
    }

    function table(headers) {
        const row = document.createElement('tr');
        for (const text of headers) {
            const th = document.createElement('th');
            th.scope = 'col';
            th.textContent = text;
            row.append(th);
        }
        card.querySelector('thead').replaceChildren(row);
        body.replaceChildren();
        card.hidden = false;
    }

    function choice(type, id, name, details, disabled = false) {
        const row = body.insertRow();
        const input = document.createElement('input');
        input.type = type;
        input.name = 'maintenance-choice';
        input.value = id;
        input.id = 'maintenance-choice-' + id;
        input.disabled = disabled;
        row.insertCell().append(input);
        const label = document.createElement('label');
        label.htmlFor = input.id;
        label.textContent = name;
        row.insertCell().append(label);
        row.insertCell().textContent = details;
    }

    function showTenants() {
        step = 'tenants';
        title.textContent = 'Select boarders';
        message.textContent = 'Select boarders who will move to the same room.';
        table(['Select', 'Boarder', 'Destination']);
        tenants.forEach(t => choice('checkbox', t.id, t.full_name, plan.get(String(t.id))?.room_name || 'Unassigned', plan.has(String(t.id))));
        next.textContent = 'Choose room';
        next.disabled = true;
    }

    function showRooms() {
        step = 'rooms';
        title.textContent = 'Select a temporary room';
        message.textContent = selected.length + (selected.length === 1 ? ' boarder selected.' : ' boarders selected.');
        table(['Select', 'Room', 'Room status']);
        rooms.forEach(r => {
            const free = Number(r.spaces) - [...plan.values()].filter(dest => dest.id === r.id).length;
            choice('radio', r.id, r.room_name, free > 0 ? free + '/' + r.capacity + ' available' : 'Full', free < selected.length);
        });
        if (!body.querySelector('input:enabled')) message.textContent = 'No room fits this group. Go back and select fewer boarders.';
        next.textContent = 'Use this room';
        next.disabled = true;
        back.hidden = false;
    }

    const back = document.createElement('button');
    back.type = 'button';
    back.className = 'btn btn-secondary';
    back.textContent = 'Back';
    next.before(back);
    back.onclick = () => { back.hidden = true; showTenants(); };
    dialog.querySelector('[data-cancel]').onclick = () => close(false);
    dialog.addEventListener('cancel', e => { e.preventDefault(); close(false); });
    body.onchange = () => { next.disabled = step === 'finish' ? [...body.querySelectorAll('select')].some(s => !s.value) : !body.querySelector('input:checked'); };
    next.onclick = () => {
        if (step === 'finish') {
            for (const select of body.querySelectorAll('select')) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'maintenance_finish[' + select.dataset.assignment + ']';
                input.value = select.value;
                input.dataset.transferPlan = '';
                toggle.form.append(input);
            }
            return close(true);
        }
        if (step === 'warning') return showTenants();
        if (step === 'tenants') {
            selected = [...body.querySelectorAll('input:checked')].map(input => input.value);
            return showRooms();
        }
        const room = rooms.find(r => String(r.id) === body.querySelector('input:checked').value);
        selected.forEach(id => plan.set(id, room));
        back.hidden = true;
        if (plan.size < tenants.length) return showTenants();
        for (const [id, dest] of plan) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'maintenance_plan[' + id + ']';
            input.value = dest.id;
            input.dataset.transferPlan = '';
            toggle.form.append(input);
        }
        const summary = document.createElement('p');
        summary.dataset.transferPlan = '';
        summary.textContent = 'On Save changes: ' + tenants.map(t => t.full_name + ' → ' + plan.get(String(t.id)).room_name).join('; ');
        toggle.closest('label').after(summary);
        close(true);
    };

    document.addEventListener('reset', e => clearPlan(e.target));
    document.addEventListener('change', async e => {
        if (!e.target.matches('input[name="under_maintenance"]')) return;
        toggle = e.target;
        clearPlan(toggle.form);

        const url = new URL(toggle.form.action || location.href, location.href);
        url.searchParams.set('ajax', '1');
        url.searchParams.set('maintenance_choices', toggle.checked ? '1' : 'finish');
        request = new AbortController();
        title.textContent = 'Maintenance transfer';
        message.textContent = 'Checking room occupancy…';
        card.hidden = back.hidden = true;
        next.hidden = true;
        dialog.showModal();
        try {
            const res = await fetch(url, {signal: request.signal});
            if (!res.ok) throw new Error();
            const data = await res.json();
            tenants = data.tenants;
            if (!toggle.checked) {
                if (!tenants.length) return close(true);
                step = 'finish';
                title.textContent = 'Finish maintenance';
                message.textContent = 'Choose where each boarder will stay. Save changes in the room editor to apply.';
                table(['Boarder', 'Current room', 'Assignment']);
                for (const tenant of tenants) {
                    const row = body.insertRow();
                    row.insertCell().textContent = tenant.full_name;
                    row.insertCell().textContent = tenant.room_name;
                    const select = document.createElement('select');
                    select.dataset.assignment = tenant.id;
                    select.setAttribute('aria-label', 'Assignment for ' + tenant.full_name);
                    select.add(new Option('Choose an option', ''));
                    select.add(new Option('Return to ' + data.original, 'return'));
                    select.add(new Option('Stay permanently in ' + tenant.room_name, 'stay'));
                    row.insertCell().append(select);
                }
                next.textContent = 'Apply choices';
                next.hidden = false;
                next.disabled = true;
                return;
            }
            rooms = data.rooms;
            plan = new Map();
            if (data.reserved) {
                message.textContent = 'Resolve approved reservations before enabling maintenance.';
                return;
            }
            if (!tenants.length) return close(true);
            if (rooms.reduce((n,r) => n + Math.max(0, Number(r.spaces)), 0) < tenants.length) {
                message.textContent = 'There are not enough available spaces to transfer every boarder.';
                return;
            }
            step = 'warning';
            title.textContent = 'This room still has boarders';
            message.textContent = 'Would you like to transfer them temporarily before enabling maintenance?';
            next.textContent = 'Transfer';
            next.disabled = next.hidden = false;
        } catch (error) {
            if (error.name !== 'AbortError') message.textContent = 'Unable to check occupancy. Cancel and try again.';
        }
    });
})();
