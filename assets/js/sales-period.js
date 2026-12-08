const salesPeriod = document.getElementById('sales-period');
function showCustomDates() {
    document.querySelectorAll('[data-sales-date]').forEach(label => {
        label.hidden = salesPeriod.value !== 'custom';
        label.querySelector('input').disabled = label.hidden;
    });
}
salesPeriod.addEventListener('change', showCustomDates);
showCustomDates();
