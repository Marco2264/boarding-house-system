(() => {
    const form=document.querySelector('[data-configuration-form]');if(!form)return;
    const save=form.querySelector('[data-save-configuration]');
    const status=form.querySelector('[data-configuration-status]');
    const fields=[form.elements.system_name,form.elements.location_address,form.elements.location_city];
    const setError=(input,message='')=>{
        const hint=document.getElementById(input.getAttribute('aria-describedby'));
        if(message)input.setAttribute('aria-invalid','true');
        else input.removeAttribute('aria-invalid');
        hint.textContent=message;
        hint.hidden=!message;
    };
    fields.forEach(input=>{
        input.addEventListener('invalid',()=>setError(input,input.validationMessage));
        input.addEventListener('input',()=>setError(input));
    });
    const logo=form.elements.logo;
    const preview=form.querySelector('[data-settings-logo-preview]');
    let savedLogo=preview.getAttribute('src'), previewUrl;
    function refreshPreview() {
        if(previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl=logo.files[0] ? URL.createObjectURL(logo.files[0]) : null;
        const src=previewUrl || savedLogo;
        preview.hidden=!src;
        if(src) preview.src=src;
        else preview.removeAttribute('src');
    }
    logo.addEventListener('change',()=>{refreshPreview();update();});
    const values=()=>new URLSearchParams(fields.map(field=>[field.name,field.value])).toString();
    let saved=values(), saving=false;
    const update=()=>{save.disabled=saving || (!logo.files.length && values()===saved);};
    form.addEventListener('input',()=>{status.textContent='';update();});
    update();
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(save.disabled || !form.reportValidity())return;
        const submitted=values(), uploaded=logo.files[0];
        saving=true;save.disabled=true;save.textContent='Saving…';
        try{
            const response=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json'}});
            const result=await response.json().catch(()=>null);
            if(!response.ok || !result?.success)throw new Error(result?.error || 'Unable to save configuration. Please try again.');
            saved=submitted;
            savedLogo=result.logo_url;
            if(uploaded && savedLogo) {
                if(logo.files[0]===uploaded) logo.value='';
                refreshPreview();
                for(const doc of new Set([document,window.parent.document])) {
                    for(const mark of doc.querySelectorAll('.nav-brand .nav-brand-icon,.nav-brand img.system-brand-logo,.sales-brand-lockup > :is(img,svg)')) {
                        const img=doc.createElement('img');
                        img.alt='';img.src=savedLogo;
                        if(mark.closest('.nav-brand')) img.className='system-brand-logo';
                        else {img.width=54;img.height=54;}
                        mark.replaceWith(img);
                    }
                }
            }
            if (document.querySelector('[data-settings-toast]')) document.dispatchEvent(new Event('settings-saved'));
            else status.textContent='Saved';
            if (window.parent !== window) {
                const brand=window.parent.document.querySelector('.sidebar-header .nav-brand');
                const name=new URLSearchParams(submitted).get('system_name').trim();
                if (brand && name) {
                    brand.querySelector('span:last-child').textContent=name;
                    brand.setAttribute('aria-label',name);
                }
            }
        }catch(error){
            const input=/system name/i.test(error.message) ? fields[0]
                : /address/i.test(error.message) ? fields[1] : /city/i.test(error.message) ? fields[2] : null;
            if(input){setError(input,error.message);input.focus();}
            else status.textContent=error.message;
        }
        finally{saving=false;save.textContent='Save changes';update();}
    });
})();
