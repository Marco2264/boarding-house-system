(() => {
    const menu = document.getElementById('boarder-profile-menu');
    const trigger = document.querySelector('[popovertarget="boarder-profile-menu"]');
    const roomDialog = document.getElementById('boarder-room-dialog');
    if (!menu || !trigger || !roomDialog) return;
    trigger.addEventListener('click', () => {
        positionDropdown(trigger, menu, 190);
    });
    function openRoom() {
        if (menu.matches(':popover-open')) menu.hidePopover();
        roomDialog.querySelector('.profile-room-action').open = true;
        if (!roomDialog.open) roomDialog.showModal();
    }
    document.querySelector('[data-manage-boarder-room]').addEventListener('click', event => {
        event.preventDefault();
        openRoom();
    });
    document.querySelector('[data-close-boarder-room]').addEventListener('click', () => roomDialog.close());
    roomDialog.addEventListener('close', () => trigger.focus({preventScroll:true}));
    window.addEventListener('hashchange', () => { if (location.hash === '#room-management') openRoom(); });
    if (location.hash === '#room-management') openRoom();
})();
