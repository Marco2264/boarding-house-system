(() => {
    const form = document.querySelector('[data-settings-profile]');
    if (!form) return;

    const fields = ['name', 'username', 'email'].map(name => form.elements[name]);
    const passwords = ['current_password', 'password', 'confirm_password'].map(name => form.elements[name]);
    const accountSave = form.querySelector('[data-save-account]');
    const passwordSave = form.querySelector('[data-save-password]');
    const expand = form.querySelector('[data-expand-password]');
    const cancel = form.querySelector('[data-cancel-password]');
    const passwordPanel = document.getElementById(expand.getAttribute('aria-controls'));
    const toast = document.querySelector('[data-settings-toast]');
    const notice = form.querySelector('[data-settings-response]');
    let saved = fields.map(input => input.value);
    let pending = false;
    let toastTimer;

    function fieldError(input, message = '') {
        const error = document.getElementById(input.id + '-error');
        if (message) input.setAttribute('aria-invalid', 'true');
        else input.removeAttribute('aria-invalid');
        error.textContent = message;
        error.hidden = !message;
    }

    function refreshButtons() {
        accountSave.disabled = pending || fields.every((input, i) => input.value === saved[i]);
        passwordSave.disabled = pending;
        cancel.disabled = pending;
    }

    function closePassword() {
        for (const input of passwords) {
            const toggle = input.parentElement.querySelector('[data-user-password]');
            if (input.type !== 'password') toggle.click();
            input.value = '';
            fieldError(input);
        }
        passwordPanel.hidden = true;
        expand.setAttribute('aria-expanded', 'false');
        expand.focus();
    }

    expand.addEventListener('click', () => {
        if (!passwordPanel.hidden) return passwords[0].focus();
        passwordPanel.hidden = false;
        expand.setAttribute('aria-expanded', 'true');
        passwords[0].focus();
    });
    cancel.addEventListener('click', closePassword);

    document.addEventListener('settings-saved', () => {
        clearTimeout(toastTimer);
        toast.textContent = 'Saved';
        toastTimer = setTimeout(() => { toast.textContent = ''; }, 2500);
    });
    for (const input of [...fields, ...passwords]) {
        input.addEventListener('input', () => { fieldError(input); refreshButtons(); });
        input.addEventListener('invalid', () => fieldError(input, input.validationMessage));
    }

    passwordPanel.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target instanceof HTMLInputElement) {
            event.preventDefault();
            if (!pending) form.requestSubmit(passwordSave);
        }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (pending) return;
        const changingPassword = event.submitter === passwordSave;
        const button = changingPassword ? passwordSave : accountSave;
        if (button.disabled) return;
        notice.textContent = '';

        const data = new FormData(form);
        data.set('edit_field', changingPassword ? 'current_password' : 'name');
        if (changingPassword) {
            const encoder = new TextEncoder();
            const [current, next, confirm] = passwords;
            const invalid = [
                [current, current.value ? '' : 'Enter your current password.'],
                [next, encoder.encode(next.value).length < 8 || encoder.encode(next.value).length > 72 ? 'Password must contain 8–72 characters.' : ''],
                [confirm, confirm.value !== next.value ? 'Passwords do not match.' : ''],
            ];
            invalid.forEach(([input, message]) => fieldError(input, message));
            const first = invalid.find(([, message]) => message);
            if (first) return first[0].focus();
            fields.forEach((input, i) => data.set(input.name, saved[i]));
        } else {
            passwords.forEach(input => data.delete(input.name));
        }

        pending = true;
        const label = button.textContent;
        button.textContent = 'Saving…';
        refreshButtons();
        try {
            const response = await fetch(form.action, {method: 'POST', body: data});
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const updated = page.querySelector('[data-settings-profile]');
            if (!updated || !response.ok) throw new Error('Unable to save changes. Please try again.');
            const error = updated.querySelector('[data-settings-response] .alert.error > div')?.textContent.trim();
            if (error) {
                const input = /current password/i.test(error) ? passwords[0]
                    : /passwords do not match/i.test(error) ? passwords[2]
                    : /password/i.test(error) ? passwords[1]
                    : /username or email/i.test(error) ? null
                    : /email/i.test(error) ? fields[2]
                    : /username/i.test(error) ? fields[1]
                    : /full name/i.test(error) ? fields[0] : null;
                if (input) {
                    fieldError(input, error);
                    input.focus();
                    return;
                }
                throw new Error(error);
            }
            if (!response.redirected) throw new Error('Unable to confirm the save. Please try again.');
            if (changingPassword) closePassword();
            else {
                saved = fields.map(input => updated.elements[input.name].value);
                fields.forEach((input, i) => {
                    if (input.value === data.get(input.name)) input.value = saved[i];
                });
            }
            document.dispatchEvent(new Event('settings-saved'));
        } catch (error) {
            notice.textContent = error.message;
        } finally {
            button.textContent = label;
            pending = false;
            refreshButtons();
        }
    });
    refreshButtons();
})();
