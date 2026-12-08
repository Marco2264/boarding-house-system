(() => {
    const notice=document.querySelector('[data-success-notice]');
    if(!notice)return;
    const message=notice.dataset.message;
    notice.remove();
    showAppAlert({
        icon:'success',
        title:'Success',
        text:message,
        timer:3000,
        timerProgressBar:true,
        confirmButtonText:'OK',
        confirmButtonColor:'#D97457',
        customClass:{popup:'boarder-delete-alert boarder-action-result'}
    });
})();
