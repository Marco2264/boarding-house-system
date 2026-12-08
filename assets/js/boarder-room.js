const assignmentRoom = document.getElementById('assignment-room');
const assignmentForm = document.getElementById('room-assignment-form');
const saveRoomButton = document.getElementById('save-room-button');
const roomSnapshot = () => JSON.stringify([assignmentRoom.value, document.getElementById('assignment-date').value, document.getElementById('assignment-rent').value]);
const initialRoomSnapshot = roomSnapshot();
function updateSaveRoom() {
    const changed = roomSnapshot() !== initialRoomSnapshot;
    saveRoomButton.disabled = !changed || !assignmentRoom.value || assignmentRoom.value === assignmentForm.dataset.currentRoom;
    saveRoomButton.classList.toggle('has-changes', !saveRoomButton.disabled);
}
assignmentForm.addEventListener('input', updateSaveRoom);
assignmentForm.addEventListener('change', updateSaveRoom);
const roomPicker = document.getElementById('room-picker-dialog');
const pickerTrigger = document.getElementById('open-room-picker');
pickerTrigger.addEventListener('click', () => roomPicker.showModal());
document.querySelector('[data-cancel-room-comparison]').addEventListener('click', () => {
    const [room, date, rent] = JSON.parse(initialRoomSnapshot);
    assignmentRoom.value = room;
    document.getElementById('assignment-date').value = date;
    document.getElementById('assignment-rent').value = rent;
    document.querySelector('[data-new-room-card]').hidden = true;
    document.querySelector('[data-room-transfer-confirm]').hidden = true;
    document.querySelector('[data-room-comparison]').classList.remove('is-comparing');
    document.getElementById('room-picker-error').textContent = '';
    document.querySelectorAll('[data-room-card]').forEach(card => card.classList.toggle('is-selected', card.dataset.roomCard === room));
    updateSaveRoom();
    pickerTrigger.focus({preventScroll:true});
});
document.querySelectorAll('[data-close-room-picker]').forEach(button => button.addEventListener('click', () => roomPicker.close()));
document.querySelectorAll('[data-select-room]').forEach(button => button.addEventListener('click', () => {
    assignmentRoom.value = button.dataset.selectRoom;
    document.getElementById('assignment-rent').value = button.dataset.roomPrice;
    document.querySelector('[data-new-room-name]').textContent = button.dataset.roomLabel;
    const currency = value => new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP'}).format(value);
    document.querySelector('[data-new-room-facts]').textContent = `${currency(Number(button.dataset.roomPrice))} / month · Capacity: ${button.dataset.roomCapacity}`;
    const image = document.querySelector('[data-new-room-image]');
    image.hidden = !button.dataset.roomImage;
    if (button.dataset.roomImage) image.src = button.dataset.roomImage;
    else image.removeAttribute('src');
    image.alt = button.dataset.roomLabel;
    document.querySelector('[data-new-room-card]').hidden = false;
    document.querySelector('[data-room-comparison]').classList.add('is-comparing');
    document.querySelector('[data-room-transfer-confirm]').hidden = false;
    const difference = Number(button.dataset.roomPrice) - Number(assignmentForm.dataset.currentRent);
    document.querySelector('[data-room-rent-difference]').textContent = assignmentForm.dataset.currentRoom === '0'
        ? `Monthly rent: ${currency(Number(button.dataset.roomPrice))}`
        : difference === 0 ? 'Monthly rent stays the same.' : `Monthly rent will be ${currency(Math.abs(difference))} ${difference > 0 ? 'higher' : 'lower'}.`;
    document.getElementById('room-picker-error').textContent = '';
    document.querySelectorAll('[data-room-card]').forEach(card => card.classList.toggle('is-selected', card.dataset.roomCard === assignmentRoom.value));
    updateSaveRoom();
    if (roomPicker.hasAttribute('data-transfer-only')) {
        assignmentForm.requestSubmit(saveRoomButton);
        return;
    }
    roomPicker.close();
    pickerTrigger.focus({preventScroll:true});
}));
document.querySelectorAll('[data-room-photo]').forEach(button => button.addEventListener('click', () => {
    button.closest('[data-room-card]').querySelector('.room-picker-cover').src = button.dataset.roomPhoto;
}));
let transferConfirmed = false;
const transferWarning = document.getElementById('room-transfer-warning');
const transferChoice = transferWarning.querySelector('[data-transfer-warning-choice]');
const transferCheckbox = transferChoice.querySelector('input');
const applyRate = assignmentForm.elements.apply_current_rate;
transferWarning.querySelector('[data-confirm-room-transfer]').addEventListener('click', () => transferWarning.close('confirm'));
transferWarning.querySelector('[data-cancel-room-transfer]').addEventListener('click', () => transferWarning.close('cancel'));
transferWarning.addEventListener('close', () => {
    if (transferWarning.returnValue !== 'confirm') return;
    if (applyRate) {
        applyRate.value = !transferChoice.hidden && transferCheckbox.checked ? '1' : '0';
        const rateCents = Math.round(Number(document.getElementById('assignment-rent').value) * 100);
        assignmentForm.elements.quoted_rate_cents.value = String(rateCents);
    }
    transferConfirmed = true;
    try { assignmentForm.requestSubmit(saveRoomButton); }
    finally { transferConfirmed = false; }
});
assignmentForm.addEventListener('submit', event => {
    if (roomSnapshot() === initialRoomSnapshot || assignmentRoom.value === assignmentForm.dataset.currentRoom) { event.preventDefault(); return; }
    if (!assignmentRoom.value) {
        event.preventDefault();
        document.getElementById('room-picker-error').textContent = 'Choose a room before saving.';
        pickerTrigger.focus();
        return;
    }
    if (assignmentForm.dataset.currentRoom === '0' || transferConfirmed) return;
    event.preventDefault();
    const currency = new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP'});
    const oldRate = currency.format(Number(assignmentForm.dataset.currentRent));
    const rateCents = Math.round(Number(document.getElementById('assignment-rent').value) * 100);
    const newRate = currency.format(rateCents / 100);
    const paidCents = Number(assignmentForm.elements.quoted_paid_cents?.value || 0);
    const difference = rateCents - paidCents;
    const checkboxLabel = paidCents === 0
        ? `Use the new room rate of ${newRate} for this month’s bill`
        : difference < 0
            ? `Confirm that ${currency.format(-difference / 100)} was returned to the boarder`
            : difference > 0 ? `Add ${currency.format(difference / 100)} to this month’s balance` : '';
    const defaultText = `The current bill stays at the existing rate. The next bill uses the new room’s ${newRate} rate.`;
    transferWarning.querySelector('[data-transfer-warning-text]').textContent = paidCents
        ? `Already paid this period: ${currency.format(paidCents / 100)}. ${defaultText}${difference === 0 ? ' No refund or extra charge is needed.' : ''}`
        : `Current rate: ${oldRate}. ${defaultText}`;
    transferChoice.hidden = !applyRate || !checkboxLabel;
    transferChoice.querySelector('span').textContent = checkboxLabel;
    transferCheckbox.checked = false;
    transferWarning.returnValue = '';
    if (!transferWarning.open) transferWarning.showModal();
});
const moveOutDialog = document.getElementById('move-out-dialog');
if (moveOutDialog) {
    document.querySelector('[data-open-move-out]').addEventListener('click', () => moveOutDialog.showModal());
    document.querySelectorAll('[data-close-move-out]').forEach(button => button.addEventListener('click', () => moveOutDialog.close()));
}

