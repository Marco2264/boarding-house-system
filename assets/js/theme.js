(() => {
    let preference;
    try { preference=localStorage.getItem('mardia-theme') || localStorage.getItem('staycore-theme'); } catch (_) {}
    const system=window.matchMedia('(prefers-color-scheme: dark)');
    let transition;
    const apply=(theme, animate=false)=>{
        if (animate && document.documentElement.dataset.theme !== theme) {
            document.documentElement.classList.add('theme-switching');
            clearTimeout(transition);
            transition=setTimeout(()=>document.documentElement.classList.remove('theme-switching'),150);
        }
        document.documentElement.dataset.theme=theme;
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content',theme==='dark' ? '#0B0B0C' : '#F7F7F7');
        document.querySelectorAll('[data-theme-toggle]').forEach(button=>{
            if (button.getAttribute('role') === 'switch') {
                button.setAttribute('aria-checked', String(theme === 'dark'));
                return;
            }
            const label=button.querySelector('[data-theme-label]');
            if (label) label.textContent=theme==='dark' ? 'Light mode' : 'Dark mode';
            button.setAttribute('aria-pressed',String(theme==='dark'));
            button.setAttribute('aria-label',theme==='dark' ? 'Switch to light mode' : 'Switch to dark mode');
            button.title=theme==='dark' ? 'Switch to light mode' : 'Switch to dark mode';
        });
    };
    apply(preference==='dark' || preference==='light' ? preference : (system.matches ? 'dark' : 'light'));
    document.addEventListener('DOMContentLoaded',()=>{
        apply(document.documentElement.dataset.theme);
        document.querySelectorAll('[data-theme-toggle]').forEach(button=>button.addEventListener('click',()=>{
            preference=document.documentElement.dataset.theme==='dark' ? 'light' : 'dark';
            try { localStorage.setItem('mardia-theme',preference); } catch (_) {}
            apply(preference,true);
        }));
    });
    system.addEventListener('change',event=>{ if (preference!=='dark' && preference!=='light') apply(event.matches ? 'dark' : 'light',true); });
    window.addEventListener('storage',event=>{ if (event.key==='mardia-theme' || event.key==='staycore-theme') { preference=event.newValue; apply(preference==='dark' || preference==='light' ? preference : (system.matches ? 'dark' : 'light'),true); } });
})();
