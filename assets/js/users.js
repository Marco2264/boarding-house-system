(() => {
    const results=document.querySelector('[data-user-results]');
    const search=document.querySelector('[data-user-search]');
    let timer, controller, version=0, pending=false;
    async function update() {
        const current=++version; controller?.abort(); controller=new AbortController();
        const url=new URL(location.href); url.search=new URLSearchParams(new FormData(search)).toString();
        results.setAttribute('aria-busy','true');
        try {
            const response=await fetch(url,{signal:controller.signal});
            if(!response.ok) throw new Error('Unable to search users.');
            const doc=new DOMParser().parseFromString(await response.text(),'text/html');
            const next=doc.querySelector('[data-user-results]');
            if(!next) throw new Error('Unable to search users.');
            if(current!==version) return;
            results.replaceChildren(...[...next.childNodes].map(node=>document.importNode(node,true)));
            history.replaceState(null,'',url);
        } catch(error) { if(error.name!=='AbortError' && current===version) location.assign(url); }
        finally { if(current===version)results.removeAttribute('aria-busy'); }
    }
    if(search && results) {
        search.elements.q.addEventListener('input',()=>{ clearTimeout(timer); ++version; controller?.abort(); timer=setTimeout(update,300); });
        search.addEventListener('submit',event=>{ event.preventDefault(); clearTimeout(timer); update(); });
    }
    document.addEventListener('click',event=>{
        const trigger=event.target.closest('[data-user-menu]');
        if(trigger) {
            const menu=document.getElementById(trigger.getAttribute('popovertarget'));
            positionDropdown(trigger, menu, 170);
        }
        const toggle=event.target.closest('[data-user-password]');
        if(toggle) {
            const input=document.getElementById(toggle.dataset.userPassword);
            const visible=input.type==='password';input.type=visible ? 'text' : 'password';
            toggle.setAttribute('aria-pressed',String(visible));
            toggle.setAttribute('aria-label',visible ? 'Hide password' : 'Show password');
            toggle.querySelector('[data-eye-slash]').toggleAttribute('hidden',!visible);
        }
    });
    document.addEventListener('submit',async event=>{
        const form=event.target.closest('[data-user-action]');
        if(!form)return;
        event.preventDefault();if(pending)return;pending=true;
        const menu=form.closest('[popover]');if(menu?.matches(':popover-open'))menu.hidePopover();
        const action=form.dataset.userAction;
        const verb=action.charAt(0).toUpperCase()+action.slice(1);
        try {
            const alertOptions = {
                title:`${verb} user?`,
                text:action==='delete' ? `Permanently delete ${form.dataset.userName}'s account? Access will be removed. Past activity and transaction records will keep the account holder’s name.` : `${verb} access for ${form.dataset.userName}?`,
                icon:action==='delete' ? 'warning' : 'question',showCancelButton:true,confirmButtonText:verb,cancelButtonText:'Cancel',focusCancel:true,
                customClass:{popup:action==='delete' ? 'boarder-delete-alert boarder-delete-confirm' : 'boarder-delete-alert boarder-action-result'}
            };
            const confirmed = action === 'delete'
                ? await confirmWithPassword(alertOptions, form)
                : (await showAppAlert(alertOptions)).isConfirmed;
            if(confirmed) { HTMLFormElement.prototype.submit.call(form);return; }
        } finally { pending=false; }
    });
    const notice=document.querySelector('[data-boarder-action-notice]');
    if(notice) {
        const success=notice.dataset.type==='success';
        showAppAlert({icon:success ? 'success' : 'error',title:success ? 'Saved' : 'Unable to update user',text:notice.dataset.message,timer:success ? 3000 : undefined,timerProgressBar:success,customClass:{popup:'boarder-delete-alert boarder-action-result'}});
        notice.remove();
    }
    window.addEventListener('pageshow',()=>{pending=false;});
})();
