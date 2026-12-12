(() => {
    const modal=document.getElementById('payment-modal');
    if(!modal)return;
    const body=modal.querySelector('[data-payment-body]');
    const endpoint=new URL(modal.dataset.paymentEndpoint,location.origin);
    let controller,currentUrl,opener,saving=false,changed=false;
    const currency=cents=>new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP'}).format(cents/100);
    function notify(text,failed=false) {
        return showAppAlert({icon:failed?'error':'success',title:failed?'Unable to complete payment':'Payment confirmed',text,confirmButtonText:'OK',timer:failed?undefined:3000,timerProgressBar:!failed,customClass:{popup:'boarder-delete-alert boarder-action-result'}});
    }
    async function load(url) {
        const target=body;
        controller?.abort();
        const request=new AbortController();
        controller=request;
        target.setAttribute('aria-busy','true');
        try {
            const response=await fetch(url,{signal:request.signal,headers:{Accept:'text/html'}});
            if(!response.ok || new URL(response.url).pathname!==endpoint.pathname)throw new Error('Unable to load payments. Please refresh and try again.');
            const html=await response.text();if(request.signal.aborted)return;
            target.innerHTML=html;target.scrollTop=0;

                currentUrl=new URL(url);
                const toggle = target.querySelector('[data-advance-toggle]');
                if (opener?.matches('[data-boarder-advance]') && toggle) {
                    toggle.checked = true;
                    toggle.dispatchEvent(new Event('change', {bubbles: true}));
                }
                const view=currentUrl.searchParams.get('mode') === 'history' ? 'history' : 'payments';
                for (const tab of modal.querySelectorAll('[data-payment-view]')) {
                    tab.setAttribute('aria-pressed',String(tab.dataset.paymentView === view));
                }
        }catch(error){if(error.name!=='AbortError')await notify(error.message,true);}
        finally{if(!request.signal.aborted)target.removeAttribute('aria-busy');}
    }
    function open(source,params) {
        if(saving)return;
        opener=source;body.replaceChildren();changed=false;
        const url=new URL(endpoint);
        const key = params.has('room_id') ? 'room_id' : 'boarder_id';
        url.searchParams.set(key, params.get(key));
        if (key === 'boarder_id' && params.get('departure') === '1') url.searchParams.set('departure','1');
        currentUrl=url;
        for (const tab of modal.querySelectorAll('[data-payment-view]')) {
            tab.setAttribute('aria-pressed',String(tab.dataset.paymentView === 'payments'));
        }
        if(!modal.open)modal.showModal();load(url);
    }
    document.addEventListener('click',event=>{
        const advanceButton = event.target.closest('[data-boarder-advance]');
        if (advanceButton) {
            open(advanceButton, new URLSearchParams({boarder_id: advanceButton.dataset.boarderAdvance}));
            return;
        }
        const tab=event.target.closest('[data-payment-view]');
        if(tab && modal.contains(tab) && currentUrl) {
            if (saving) return;
            const url=new URL(currentUrl);
            if(tab.dataset.paymentView==='history') url.searchParams.set('mode','history');
            else url.searchParams.delete('mode');
            load(url);
            return;
        }
        const link=event.target.closest('a[href]');
        if(!link || event.button!==0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey)return;
        const url=new URL(link.href);
        if(url.searchParams.has('room_id') && !url.searchParams.has('collect'))return;
        if(url.origin!==location.origin || !url.pathname.endsWith('/payments/index.php') ||
            (!url.searchParams.get('boarder_id') && !url.searchParams.get('room_id')))return;
        event.preventDefault();
        const menu=link.closest('[popover]');if(menu?.matches(':popover-open'))menu.hidePopover();
        const collection=link.closest('.collection-dialog');if(collection?.open)collection.close();
        open(link,url.searchParams);
    });
    modal.querySelector('[data-payment-close]').addEventListener('click',()=>{if(!saving)modal.close();});
    modal.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    modal.addEventListener('close',()=>{
        controller?.abort();opener?.focus({preventScroll:true});
        if(location.hash==='#payment')history.replaceState(null,'',location.pathname+location.search);
        if(changed)location.reload();
    });
    body.addEventListener('change', event => {
        if (event.target.matches('[data-advance-toggle]')) {
            body.querySelector('[data-payment-form]').hidden = !event.target.checked;
        }
    });
    body.addEventListener('input', event => {
        if(!event.target.matches('[data-payment-amount]'))return;
        const form=event.target.closest('[data-payment-form]');
        const value=Math.round(Number(event.target.value)*100);
        const given=Number.isFinite(value)?Math.max(0,value):0;
        const total=Number(form.dataset.paymentBalance);
        form.querySelector('[type=submit]').textContent = `Pay ${currency(given)}`;
        form.querySelector('[data-payment-change]').textContent=currency(Math.max(0,given-total));
        form.querySelector('[data-payment-remaining]').textContent=currency(Math.max(0,total-given));
    });
    body.addEventListener('submit', async event => {
        const form=event.target.closest('[data-payment-form]');if(!form)return;
        event.preventDefault();if(saving || !form.reportValidity())return;
        saving=true;
        const button=form.querySelector('[type=submit]');const label=button.textContent;
        button.disabled=true;
        try {
            const payment = new FormData(form);
            const received = Math.round(Number(payment.get('amount')) * 100);
            const balance = Number(form.dataset.paymentBalance);
            const advance = form.dataset.paymentAdvance === '1';
            const details = [`Amount received: ${currency(received)}.`];
            if (advance) details.push(`Bill due in ${form.dataset.paymentMonth}.`);
            if (form.dataset.paymentCoverage) details.push(`Coverage: ${form.dataset.paymentCoverage}.`);
            if (received > balance) details.push(`Change to return: ${currency(received - balance)}.`);
            if (received < balance) details.push(`Remaining balance: ${currency(balance - received)}.`);
            const result = await showAppAlert({
                icon: 'question', title: advance ? 'Confirm advance payment?' : 'Confirm payment?',
                text: details.join(' '), showCancelButton: true, confirmButtonText: 'Confirm payment',
                cancelButtonText: 'Cancel', focusCancel: true, customClass: {popup: 'boarder-delete-alert boarder-action-result'}
            });
            if (!result.isConfirmed) {
                form.querySelector('[data-payment-amount]').focus();
                return;
            }
            button.textContent='Recording…';
            const response=await fetch(new URL(form.getAttribute('action'),location.href),{method:'POST',body:payment,headers:{Accept:'application/json'}});
            const data=await response.json().catch(()=>null);
            if(!response.ok || !data?.success)throw new Error(data?.error || 'Unable to record payment. Refresh the bills before retrying.');
            changed=true;await load(currentUrl);await notify(data.message || 'Payment recorded.');
        }catch(error){await notify(error.message,true);}
        finally{saving=false;button.disabled=false;button.textContent=label;}
    });
    if(location.pathname.endsWith('/boarders/view.php') && location.hash==='#payment') {
        const params=new URLSearchParams(location.search);params.set('boarder_id',params.get('id'));open(null,params);
    }
})();
