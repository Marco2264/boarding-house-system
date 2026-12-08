(() => {
    const password = document.getElementById('password');
    const toggle = document.querySelector('.login-password-toggle');
    if (!password || !toggle) return;
    toggle.addEventListener('click', () => {
        const visible = password.type === 'password';
        password.type = visible ? 'text' : 'password';
        toggle.querySelector('.password-eye').hidden = visible;
        toggle.querySelector('.password-eye-off').hidden = !visible;
        toggle.title = visible ? 'Hide password' : 'Show password';
        toggle.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
        toggle.setAttribute('aria-pressed', String(visible));
    });
})();

(() => {
    const form=document.querySelector('.login-form');if(!form)return;
    const button=form.querySelector('[type="submit"]');
    const label = button.textContent;
    form.addEventListener('submit', () => {
        button.disabled = true;
        button.textContent = 'Logging in…';
        form.setAttribute('aria-busy', 'true');
    });
    window.addEventListener('pageshow', () => {
        button.disabled = false;
        button.textContent = label;
        form.removeAttribute('aria-busy');
    });
})();
