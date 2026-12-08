(() => {
    const trigger=document.getElementById('notifications-trigger');
    const menu=document.getElementById('notifications-menu');if(!trigger || !menu)return;
    const content=menu.querySelector('[data-notification-content]');
    const badge=trigger.querySelector('[data-notification-badge]');
    const readAll=menu.querySelector('[data-notification-read-all]');
    const deleteAll=menu.querySelector('[data-notification-delete-all]');
    const trash='<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>';
    let feed={items:[],unread:0},controller,version=0,marking=false,confirming=false;
    function node(tag,className,text) {const element=document.createElement(tag);if(className)element.className=className;if(text!==undefined)element.textContent=text;return element;}
    function render(data) {
        for (const ping of document.querySelectorAll('[data-sidebar-ping]')) {
            const active = Boolean(data.sidebarPings?.[ping.dataset.sidebarPing]);
            const link = ping.closest('a');
            const label = link.querySelector('.sidebar-link-label').textContent;
            ping.hidden = !active;
            link.setAttribute('aria-label', active ? `${label}, ${ping.dataset.sidebarPing === 'bookings' ? 'unseen bookings' : 'unpaid bills due'}` : label);
        }
        feed=data;
        badge.textContent=data.unread>99 ? '99+' : data.unread;badge.hidden=!data.unread;
        trigger.setAttribute('aria-label',data.unread ? `Notifications, ${data.unread} unread` : 'Notifications');
        readAll.disabled=!data.unread || marking;deleteAll.disabled=!data.items.length || marking;content.replaceChildren();
        if(!data.items.length){content.append(node('p','notifications-empty','No notifications right now.'));return;}
        for(const [type,title] of [['booking','Bookings'],['due','Due dates'],['payment','Payments'],['activity','Boarder activity'],['departure','Move-outs and deletions']]) {
            const items=data.items.filter(item=>item.type===type);if(!items.length)continue;
            const section=node('section','notification-section');section.append(node('h3','',title));
            for(const item of items) {
                const link=node('a','notification-item'+(item.unread ? ' is-unread' : ''));
                const url=new URL(item.url,location.origin);if(url.origin!==location.origin)continue;
                link.href=url.href;link.dataset.notificationKey=item.key;
                const icon=node('span','notification-kind notification-kind-'+type);icon.setAttribute('aria-hidden','true');
                const shapes={booking:'<path d="M4 5h16v15H4zM8 2v6M16 2v6M4 10h16M8 14h3"/>',due:'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',payment:'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>'};
                shapes.departure='<path d="M9 4H4v16h5M14 8l4 4-4 4M8 12h12"/>';
                shapes.activity='<circle cx="9" cy="8" r="4"/><path d="M2 21v-2a7 7 0 0 1 14 0v2M17 8h5M19.5 5.5v5"/>';
                icon.innerHTML='<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'+shapes[type]+'</svg>';
                const copy=node('span','notification-copy');copy.append(node('strong','',item.title),node('span','',item.text),node('small','',item.date));
                const dot=node('span','notification-unread-dot');dot.hidden=!item.unread;
                if(item.unread)link.setAttribute('aria-label',`Unread: ${item.title}. ${item.text}. ${item.date}`);
                const row=node('div','notification-row');
                const remove=node('button','notification-delete notification-delete-one');remove.type='button';remove.innerHTML=trash;
                remove.dataset.notificationDelete=item.key;remove.setAttribute('aria-label',`Delete notification: ${item.title}`);remove.title='Delete notification';remove.disabled=marking;
                link.append(icon,copy,dot);row.append(link,remove);section.append(row);
            }
            content.append(section);
        }
    }
    async function refresh() {
        if(marking || confirming || document.hidden)return;
        const current=++version;controller?.abort();controller=new AbortController();
        try {
            const response=await fetch(trigger.dataset.notificationEndpoint,{signal:controller.signal,headers:{Accept:'application/json'}});
            const data=await response.json();if(!response.ok || !data.success)throw new Error();
            if(current===version)render(data);
        } catch(error) {
            if(error.name!=='AbortError' && current===version && !feed.items.length) {
                content.replaceChildren(node('p','notifications-empty','Unable to load notifications.'));
                const retry=node('button','notifications-retry','Try again');retry.type='button';retry.addEventListener('click',refresh);content.append(retry);
            }
        }
    }
    async function mark(keys,action='read') {
        if(marking || !keys.length)return;marking=true;readAll.disabled=true;
        controller?.abort();++version;
        const data=new FormData();data.set('csrf_token',trigger.dataset.notificationCsrf);data.set('action',action);keys.forEach(key=>data.append('keys[]',key));
        try {
            const response=await fetch(trigger.dataset.notificationEndpoint,{method:'POST',body:data,keepalive:true,headers:{Accept:'application/json'}});
            const result=await response.json();if(!response.ok || !result.success)throw new Error();render(result);
        } catch(_) {
            if(action==='delete') {
                const error=node('p','notifications-error','Unable to delete notifications. Please try again.');error.setAttribute('role','alert');content.prepend(error);
            }
        }
        finally {marking=false;readAll.disabled=!feed.unread;deleteAll.disabled=!feed.items.length;content.querySelectorAll('[data-notification-delete]').forEach(button=>button.disabled=false);}
    }
    async function confirmDelete(keys,all=false) {
        if(marking || confirming || !keys.length)return;
        confirming=true;controller?.abort();++version;
        const wasOpen=menu.open;
        if(wasOpen)menu.close();
        try {
            const result=await showAppAlert({
                title:all ? 'Delete all notifications?' : 'Delete notification?',
                text:all ? 'Remove these notifications from your list?' : 'Remove this notification from your list?',
                icon:'warning',showCancelButton:true,confirmButtonText:'Delete',cancelButtonText:'Cancel',
                focusCancel:true,returnFocus:false,
                customClass:{confirmButton:'btn-danger'}
            });
            if(result.isConfirmed)await mark(keys,'delete');
        } finally {
            confirming=false;
            if(wasOpen){menu.showModal();(deleteAll.disabled ? menu.querySelector('[data-notification-close]') : deleteAll).focus();}
        }
    }
    trigger.addEventListener('click',()=>{menu.showModal();refresh();});
    menu.addEventListener('click',event=>{
        const remove=event.target.closest('[data-notification-delete]');
        if(remove){event.preventDefault();confirmDelete([remove.dataset.notificationDelete]);return;}
        const link=event.target.closest('[data-notification-key]');if(!link)return;
        if(feed.items.some(item=>item.key===link.dataset.notificationKey && item.unread))mark([link.dataset.notificationKey]);
        if(menu.open)menu.close();
    });
    menu.querySelector('[data-notification-close]').addEventListener('click', () => menu.close());
    menu.addEventListener('click', event => {
        if (event.target !== menu) return;
        const bounds = menu.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right ||
            event.clientY < bounds.top || event.clientY > bounds.bottom) menu.close();
    });
    readAll.addEventListener('click',()=>mark(feed.items.filter(item=>item.unread).map(item=>item.key)));
    deleteAll.addEventListener('click',()=>confirmDelete(feed.items.map(item=>item.key),true));
    document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
    window.addEventListener('focus',refresh);
    document.querySelector('.record-dialog[data-app-base]')?.addEventListener('close', refresh);
    setInterval(refresh,60000);refresh();
})();
