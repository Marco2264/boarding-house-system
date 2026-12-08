(() => {
    const currency = cents => new Intl.NumberFormat('en-PH', {style:'currency', currency:'PHP'}).format(cents / 100);
    const dialog = document.getElementById('ledger-payment-dialog');
    if (!dialog) return;
    const body = dialog.querySelector('.ledger-payment-body');
    dialog.querySelector('[data-ledger-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const box = dialog.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right ||
            event.clientY < box.top || event.clientY > box.bottom) dialog.close();
    });
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-collect-bill]');
        if (!trigger) return;
        body.replaceChildren(trigger.nextElementSibling.content.cloneNode(true));
        const form = body.querySelector('[data-ledger-payment]');
        dialog.showModal();
        form.elements.amount.focus();
        const preview = () => {
            const due = Number(form.elements.payer.selectedOptions[0].dataset.balance);
            const given = Math.round(Number(form.elements.amount.value) * 100);
            const text = Number.isFinite(given) && given > 0
                ? 'Remaining: ' + currency(Math.max(0, due - given)) + ' · Change: ' + currency(Math.max(0, given - due))
                : '';
            form.querySelector('output').textContent = text;
            return text;
        };
        form.addEventListener('input', preview);
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const button = form.querySelector('button');
            if (button.disabled) return;
            button.disabled = true;
            try {
                const reply = await showAppAlert({icon:'question', title:'Record payment?',
                    text:preview(), showCancelButton:true, confirmButtonText:'Record payment', focusCancel:true});
                if (reply.isConfirmed) HTMLFormElement.prototype.submit.call(form);
            } finally { button.disabled = false; }
        });
    });
})();
