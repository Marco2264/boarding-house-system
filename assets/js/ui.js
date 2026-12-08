(() => {
    const notice = document.querySelector('[data-boarder-save-notice]');
    if (!notice) return;
    window.setTimeout(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            notice.remove();
            return;
        }
        const animation = notice.animate([
            { opacity:1, transform:'translateY(0)' },
            { opacity:0, transform:'translateY(-24px)' }
        ], { duration:260, easing:'ease-in', fill:'forwards' });
        animation.finished.then(() => notice.remove());
    }, 3000);
})();

(() => {
    const breadcrumbs=document.querySelector('.breadcrumbs');
    const content=document.querySelector('.app-content');
    const topbar=document.querySelector('.topbar-left');
    const smallScreen=window.matchMedia('(max-width:800px)');
    const placeBreadcrumbs=()=>{
        if (!breadcrumbs || !content || !topbar) return;
        if (smallScreen.matches) content.prepend(breadcrumbs);
        else topbar.append(breadcrumbs);
    };
    placeBreadcrumbs();
    smallScreen.addEventListener('change',placeBreadcrumbs);
    if (breadcrumbs?.hasAttribute('data-boarder-profile-path')) {
        const list=breadcrumbs.querySelector('ol');
        const original=list.lastElementChild.cloneNode(true);
        const updateRoomPath=()=>{
            list.querySelector('[data-room-crumb]')?.remove();
            list.lastElementChild.replaceWith(original.cloneNode(true));
            if (location.hash!=='#room-management') return;
            const current=list.lastElementChild.querySelector('[aria-current]');
            const link=document.createElement('a');
            link.href=location.pathname+location.search;
            link.textContent=current.textContent;
            current.replaceWith(link);
            const item=document.createElement('li');
            item.setAttribute('data-room-crumb','');
            const separator=document.createElement('span');
            separator.className='breadcrumb-separator';
            separator.setAttribute('aria-hidden','true');
            separator.textContent='›';
            const label=document.createElement('span');
            label.setAttribute('aria-current','page');
            label.textContent='Manage Room';
            item.append(separator,label);
            list.append(item);
        };
        updateRoomPath();
        window.addEventListener('hashchange',updateRoomPath);
        document.querySelector('[data-profile-tab="overview"]')?.addEventListener('click',()=>queueMicrotask(updateRoomPath));
        document.querySelector('[data-profile-tab="room"]')?.addEventListener('click',()=>queueMicrotask(updateRoomPath));
    }
    const heading=document.querySelector('.primary-page-heading');
    const toolbar=heading?.nextElementSibling;
    if (toolbar?.classList.contains('page-header')) {
        const description=toolbar.querySelector('.page-title-area p');
        const actions=toolbar.querySelector('.header-actions');
        if (description) heading.querySelector('.page-title-area').append(description);
        if (actions) heading.append(actions);
        if (!toolbar.textContent.trim()) toolbar.remove();
    }
    const toggle=document.querySelector('[data-menu-toggle]');
    const sidebar=document.querySelector('.app-sidebar');
    const backdrop=document.querySelector('.sidebar-backdrop');
    if (!toggle || !sidebar || !backdrop) return;
    const phone=window.matchMedia('(max-width:640px)');
    const main=sidebar.nextElementSibling;
    const setOpen=open => {
        open=open && phone.matches;
        sidebar.classList.toggle('is-open',open);
        backdrop.classList.toggle('is-open',open);
        document.body.classList.toggle('navigation-open',open);
        toggle.setAttribute('aria-expanded',String(open));
        toggle.setAttribute('aria-label',open ? 'Close navigation' : 'Open navigation');
        sidebar.inert=phone.matches && !open;
        if(main)main.inert=open;
        if (open) sidebar.querySelector('a')?.focus();
    };
    toggle.addEventListener('click',()=>setOpen(toggle.getAttribute('aria-expanded')!=='true'));
    backdrop.addEventListener('click',()=>{ setOpen(false); toggle.focus(); });
    sidebar.querySelector('[data-menu-close]')?.addEventListener('click',()=>{ setOpen(false); toggle.focus(); });
    sidebar.addEventListener('click',event=>{ if(event.target.closest('a') && phone.matches) setOpen(false); });
    document.addEventListener('keydown',event=>{
        if (event.key==='Escape' && sidebar.classList.contains('is-open')) { setOpen(false); toggle.focus(); }
    });
    sidebar.addEventListener('keydown',event=>{
        if (event.key!=='Tab' || !sidebar.classList.contains('is-open')) return;
        const links=Array.from(sidebar.querySelectorAll('a,button,summary')).filter(control=>control.getClientRects().length);
        if (event.shiftKey && document.activeElement===links[0]) { event.preventDefault(); links.at(-1)?.focus(); }
        else if (!event.shiftKey && document.activeElement===links.at(-1)) { event.preventDefault(); links[0]?.focus(); }
    });
    phone.addEventListener('change',()=>setOpen(false));
    setOpen(false);
})();
document.addEventListener('DOMContentLoaded',()=>{
    const roomFilters=document.querySelector('.booking-search-filters');
    if (roomFilters && document.querySelector('.booking-browse-grid')) {
        const grid=document.querySelector('.booking-browse-grid');
        const cards=Array.from(grid.querySelectorAll('[data-room-card-preview]'));
        const search=roomFilters.querySelector('[data-room-search]');
        const clear=document.querySelector('[data-room-clear]');
        const searchHome = roomFilters.parentElement;
        const searchSlot = document.createComment('Room search');
        roomFilters.before(searchSlot);
        const searchDialog = document.createElement('dialog');
        searchDialog.className = 'booking-search-dialog';
        searchDialog.setAttribute('aria-label', 'Search rooms');
        const searchRow = document.createElement('div');
        searchRow.className = 'booking-search-dialog-row';
        const cancelSearch = document.createElement('button');
        cancelSearch.type = 'button';
        cancelSearch.className = 'booking-search-cancel';
        cancelSearch.textContent = 'Cancel';
        const suggestions = document.createElement('div');
        suggestions.className = 'booking-search-suggestions';
        const suggestionHeading = document.createElement('p');
        suggestionHeading.textContent = 'Explore rooms';
        suggestions.append(suggestionHeading);
        const names = Array.from(new Set(cards.map(card => card.querySelector('.booking-room-title')?.textContent.trim()).filter(Boolean))).slice(0, 6);
        names.forEach(name => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = name;
            button.addEventListener('click', () => {
                search.value = name;
                update();
                searchDialog.close();
            });
            suggestions.append(button);
        });
        searchRow.append(cancelSearch);
        searchDialog.append(searchRow, suggestions);
        document.body.append(searchDialog);
        let restoringSearchFocus = false;
        const openSearch = () => {
            if (searchDialog.open || restoringSearchFocus) return;
            searchRow.prepend(roomFilters);
            searchDialog.showModal();
            search.focus();
        };
        search.addEventListener('focus', openSearch);
        search.addEventListener('click', openSearch);
        cancelSearch.addEventListener('click', () => searchDialog.close());
        searchDialog.addEventListener('click', event => {
            if (event.target !== searchDialog) return;
            const box = searchDialog.getBoundingClientRect();
            if (event.clientY > box.bottom || event.clientY < box.top || event.clientX < box.left || event.clientX > box.right) searchDialog.close();
        });
        searchDialog.addEventListener('close', () => {
            restoringSearchFocus = true;
            searchSlot.after(roomFilters);
            search.focus({ preventScroll: true });
            restoringSearchFocus = false;
        });
        search.addEventListener('keydown', event => {
            if (event.key === 'Enter' && searchDialog.open) {
                event.preventDefault();
                searchDialog.close();
            }
        });
        const update=()=>{
            let found=0;
            cards.forEach(card=>{
                const matches=card.dataset.search.toLowerCase().includes(search.value.trim().toLowerCase());
                card.hidden=!matches;
                if(matches) found++;
            });
            document.querySelector('[data-room-results]').textContent=`${found} room${found===1 ? '' : 's'} found`;
            document.querySelector('[data-room-no-matches]').hidden=found!==0;
            if(clear) clear.hidden=!search.value;
        };
        clear?.addEventListener('click',()=>{
            search.value='';
            update(); search.focus();
        });
        if (search.value) update();
        roomFilters.addEventListener('input',update);
        roomFilters.addEventListener('change',update);
    }
    document.querySelectorAll('[data-room-card-preview]').forEach(card=>{
        const preview=card.querySelector('.booking-room-title');
        card.addEventListener('click',event=>{
            if (event.target.closest('a,button,input,select,textarea,label')) return;
            if (window.getSelection()?.toString()) return;
            preview?.click();
        });
        card.addEventListener('keydown',event=>{
            if (event.target!==card || !['Enter',' '].includes(event.key)) return;
            event.preventDefault();
            preview?.click();
        });
    });
    const collectionDialog=document.querySelector('.collection-dialog');
    if (collectionDialog && !collectionDialog.hasAttribute('data-month-payments-dialog')) {
        document.querySelector('[data-collection-open]')?.addEventListener('click',()=>collectionDialog.showModal());
        collectionDialog.querySelector('[data-collection-close]')?.addEventListener('click',()=>collectionDialog.close());
    }
    const dialog=document.querySelector('.logout-dialog');
    if (!dialog) return;
    const settings = document.getElementById('management-settings');
    function onSettingsBackdrop(event) {
        if (event.target !== settings) return false;
        const bounds = settings.getBoundingClientRect();
        return event.clientX < bounds.left || event.clientX >= bounds.right ||
            event.clientY < bounds.top || event.clientY >= bounds.bottom;
    }
    let pressedBackdrop = false;
    settings?.addEventListener('pointerdown', event => {
        pressedBackdrop = event.button === 0 && onSettingsBackdrop(event);
    });
    settings?.addEventListener('click', event => {
        if (pressedBackdrop && onSettingsBackdrop(event)) settings.close();
        pressedBackdrop = false;
    });
    settings?.querySelectorAll('[data-settings-src]').forEach(frame => {
        // Keep Tab in the outer dialog until the embedded form can handle Escape.
        frame.inert = true;
        frame.addEventListener('load', () => {
            const page = frame.contentDocument;
            if (!page || page.URL === 'about:blank') return;
            page.addEventListener('keydown', event => {
                if (event.key === 'Escape' && !event.defaultPrevented &&
                    !page.querySelector('dialog[open], :popover-open, .swal2-container')) {
                    event.preventDefault();
                    settings.close();
                }
            });
            frame.inert = false;
        });
    });
    settings?.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !event.defaultPrevented) {
            event.preventDefault();
            settings.close();
        }
    });
    function loadSettingsPage() {
        const frame = settings?.querySelector('[data-settings-src]');
        if (frame && !frame.hasAttribute('src')) frame.src = frame.dataset.settingsSrc;
    }
    const accountTrigger = document.getElementById('account-menu-trigger');
    const accountMenu = document.getElementById('account-menu');
    function placeAccountMenu() {
        const bounds = accountTrigger.getBoundingClientRect();
        accountMenu.style.top = (bounds.bottom + 8) + 'px';
        accountMenu.style.left = Math.max(8, Math.min(bounds.right - 180, innerWidth - 188)) + 'px';
    }
    accountMenu?.addEventListener('beforetoggle', event => {
        if (event.newState === 'open') placeAccountMenu();
    });
    window.addEventListener('resize', () => {
        if (accountMenu?.matches(':popover-open')) placeAccountMenu();
    });
    accountMenu?.addEventListener('click', event => {
        if (event.target.closest('button')) {
            accountMenu.hidePopover();
            accountTrigger.focus();
        }
    }, true);
    document.querySelector('[data-settings-open]')?.addEventListener('click', () => {
        if (!settings) return;
        settings.showModal();
        loadSettingsPage();
    });
    settings?.addEventListener('close', () => accountTrigger?.focus({preventScroll: true}));
    document.querySelectorAll('[data-logout-open]').forEach(button=>button.addEventListener('click',()=>{
        if (settings?.open) settings.close();
        dialog.showModal();
    }));
    dialog.querySelector('[data-logout-close]').addEventListener('click',()=>dialog.close());
});

async function showAppAlert(options) {
    const host = document.createElement('dialog');
    host.className = 'app-alert-host';
    host.setAttribute('aria-label', options.title || 'Message');
    host.addEventListener('cancel', event => event.preventDefault());
    document.body.append(host);
    try {
        host.showModal();
        return await Swal.fire({
            ...options,
            target: host,
            heightAuto: false,
            scrollbarPadding: false
        });
    } finally {
        host.close();
        host.remove();
    }
}

async function confirmWithPassword(options, form) {
    const result = await showAppAlert({
        ...options,
        input: 'password',
        inputLabel: 'Enter your password to confirm',
        inputPlaceholder: 'Password',
        inputAttributes: { autocomplete: 'current-password' },
        preConfirm: value => {
            if (!value) {
                Swal.showValidationMessage('Please enter your password.');
                return false;
            }
            return value;
        }
    });
    if (!result.isConfirmed || !result.value) return false;
    let field = form.querySelector('input[name="confirm_password"]');
    if (!field) {
        field = document.createElement('input');
        field.type = 'hidden';
        field.name = 'confirm_password';
        form.appendChild(field);
    }
    field.value = result.value;
    return true;
}

function positionDropdown(trigger, menu, width) {
    const gutter = 8;
    let rect = trigger.getBoundingClientRect();
    if (innerHeight - rect.bottom < 140 && !trigger.closest('.sidebar-tools')) {
        trigger.scrollIntoView({block: 'center', inline: 'nearest', behavior: 'instant'});
        rect = trigger.getBoundingClientRect();
    }
    const top = rect.bottom + 4;
    menu.style.left = Math.max(gutter, Math.min(rect.right - width, innerWidth - width - gutter)) + 'px';
    menu.style.top = top + 'px';
    menu.style.maxHeight = Math.max(0, innerHeight - top - gutter) + 'px';
    if (menu.id !== 'notifications-menu') menu.style.overflowY = 'auto';
}

(() => {
    const pending = new WeakSet();
    const confirmed = new WeakMap();
    document.addEventListener('submit', async event => {
        const form = event.target;
        const button = event.submitter;
        if (!form.matches('form[data-booking-decision]') || !['accept','reject'].includes(button?.value)) return;
        if (confirmed.get(form) === button) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (pending.has(form)) return;
        pending.add(form);
        const accepting = button.value === 'accept';
        const label = accepting ? 'Accept' : 'Reject';
        try {
            const alert = window.parent !== window && window.parent.location.origin === location.origin
                ? window.parent.showAppAlert : showAppAlert;
            const result = await alert({
                title: label + ' booking?',
                text: accepting ? 'The requested room will be assigned to the boarder.' : 'This reservation request will be rejected.',
                showCancelButton: true, focusCancel: true,
                confirmButtonText: label, cancelButtonText: 'Cancel',
                width: 'min(22rem, 100%)', padding: '1.15rem',
                customClass: {popup:'booking-decision-alert', confirmButton:'booking-confirm-' + button.value}
            });
            if (result.isConfirmed && form.isConnected && button.form === form) {
                confirmed.set(form, button);
                form.requestSubmit(button);
            }
        } finally {
            pending.delete(form);
            confirmed.delete(form);
        }
    }, true);
})();
