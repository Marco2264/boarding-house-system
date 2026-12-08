(() => {
    const form=document.querySelector('[data-booking-filters]');
    const results=document.querySelector('[data-booking-results]');
    let timer,controller,revision=0;
    async function filter() {
        controller?.abort(); controller=new AbortController();
        const current=++revision;
        const url=new URL(location.href);
        url.search=new URLSearchParams(new FormData(form)).toString();
        results.setAttribute('aria-busy','true');
        try {
            const response=await fetch(url,{signal:controller.signal});
            if(!response.ok) throw new Error('Unable to load bookings.');
            const doc=new DOMParser().parseFromString(await response.text(),'text/html');
            const updated=doc.querySelector('[data-booking-results]');
            if(!updated) throw new Error('Results unavailable.');
            if(current!==revision) return;
            results.replaceChildren(...updated.childNodes);
            history.replaceState(null,'',url);
        } catch(error) { if(error.name!=='AbortError' && current===revision) location.assign(url); }
        finally { if(current===revision) results.removeAttribute('aria-busy'); }
    }
    if(form && results) {
        form.elements.q.addEventListener('input',()=>{clearTimeout(timer);++revision;controller?.abort();timer=setTimeout(filter,300);});
        form.addEventListener('submit',event=>{event.preventDefault();clearTimeout(timer);filter();});
    }
    document.addEventListener('click',event=>{
        const trigger=event.target.closest('[data-booking-menu]');
        if(trigger) {
            const menu=document.getElementById(trigger.getAttribute('popovertarget'));
            positionDropdown(trigger, menu, 170);
            return;
        }
        if(event.target.closest('.room-table-menu')) return;
        const row=event.target.closest('[data-booking-row]');
        if(!row || event.target.closest('a,button,input,select,textarea') || window.getSelection()?.toString()) return;
        row.querySelector('a[href]').click();
    });
})();
