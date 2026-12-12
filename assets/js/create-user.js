(() => {
    const dialog=document.getElementById('create-user-dialog');
    if(!dialog)return;
    const form=dialog.querySelector('[data-create-user-form]');
    const save=form.querySelector('[data-create-user-save]');
    const roleSelect=form.querySelector('[data-user-role]');
    const permSection=form.querySelector('[data-user-permissions]');
    const createUrl=form.action;
    let editing=false;
    let saving=false,opener;
    function syncPermissionsVisibility() {
        if(!roleSelect || !permSection) return;
        permSection.hidden = roleSelect.value === 'admin';
    }
    roleSelect?.addEventListener('change', syncPermissionsVisibility);
    function open(source) {
        if(dialog.open)return;
        opener=source;form.reset();
        editing=Boolean(source?.hasAttribute('data-open-edit-user'));
        form.querySelector('[data-account-status]').hidden=!editing;
        form.elements.namedItem('status').disabled=!editing;
        form.action=editing ? source.href : createUrl;
        const title=editing ? 'Edit User' : 'Create User';
        dialog.querySelector('h2').textContent=title;
        dialog.querySelector('.user-create-close').setAttribute('aria-label','Close '+title);
        save.textContent=editing ? 'Save changes' : title;
        form.elements.password.required=form.elements.confirm_password.required=!editing;
        form.querySelector('.user-password-section p').textContent=editing ? 'Leave both fields blank to keep the current password.' : 'Use at least 8 characters.';
        if(editing) {
            const values=JSON.parse(source.closest('[data-user-fields]').dataset.userFields);
            for(const [key,value] of Object.entries(values)) {
                if(key==='permissions') {
                    const list=Array.isArray(value) ? value : [];
                    form.querySelectorAll('input[name="permissions[]"]').forEach(cb => { cb.checked = list.includes(cb.value); });
                } else if(form.elements.namedItem(key)) {
                    form.elements.namedItem(key).value=value ?? '';
                }
            }
            source.closest(':popover-open')?.hidePopover();
        } else {
            form.querySelectorAll('input[name="permissions[]"]').forEach(cb => { cb.checked = true; });
        }
        syncPermissionsVisibility();
        form.querySelectorAll('[data-user-password]').forEach(toggle=>{
            document.getElementById(toggle.dataset.userPassword).type='password';
            toggle.setAttribute('aria-pressed','false');toggle.setAttribute('aria-label','Show password');
            toggle.querySelector('[data-eye-slash]').setAttribute('hidden','');
        });
        dialog.showModal();
    }
    document.addEventListener('click',event=>{
        const trigger=event.target.closest('[data-open-create-user],[data-open-edit-user]');
        if(trigger){event.preventDefault();open(trigger);}
    });
    dialog.querySelectorAll('[data-close-create-user]').forEach(button=>button.addEventListener('click',()=>{if(!saving)dialog.close();}));
    dialog.addEventListener('cancel',event=>{if(saving)event.preventDefault();});
    dialog.addEventListener('close',()=>{
        if(location.hash==='#create-user')history.replaceState(null,'',location.pathname+location.search);
        opener?.focus();
    });
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(saving || !form.reportValidity())return;
        saving=true;save.disabled=true;save.textContent=editing ? 'Saving…' : 'Creating…';
        try {
            if(form.elements.password.value!==form.elements.confirm_password.value)throw new Error('Passwords do not match.');
            const response=await fetch(form.getAttribute('action'),{method:'POST',body:new FormData(form),headers:{Accept:'application/json'}});
            const data=await response.json().catch(()=>null);
            if(!response.ok || !data?.success)throw new Error(data?.error || 'Unable to save this account. Refresh the page and try again.');
            dialog.close();
            document.querySelector('[data-user-search]')?.requestSubmit();
            await showAppAlert({icon:'success',title:editing ? 'User updated' : 'User created',text:data.message,timer:3000,timerProgressBar:true,customClass:{popup:'boarder-delete-alert boarder-action-result'}});
        } catch(error) {
            await showAppAlert({target:dialog,icon:'error',title:'Unable to save user',text:error.message,customClass:{popup:'boarder-delete-alert boarder-action-result'}});
        } finally {saving=false;save.disabled=false;save.textContent=editing ? 'Save changes' : 'Create User';}
    });
    if(location.hash==='#create-user')open(document.querySelector('[data-open-create-user]'));
})();
