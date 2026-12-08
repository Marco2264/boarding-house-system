(() => {
    const modal = document.getElementById('room-modal');
    if (!modal) return;

    const form = document.getElementById('room-modal-form');
    const modalTitle = document.getElementById('room-modal-title');
    const modalSubtitle = document.getElementById('room-modal-subtitle');
    const idInput = document.getElementById('room-modal-id');
    const nameInput = document.getElementById('room_modal_name');
    const priceInput = document.getElementById('room_modal_price');
    const capacityInput = document.getElementById('room_modal_capacity');
    const descInput = document.getElementById('room_modal_description');
    const fileInput = document.getElementById('modal_room_images');
    const selectedGallery = document.getElementById('modal-selected-images');
    const savedGallery = document.getElementById('modal-saved-images');
    const errorBanner = document.getElementById('room-modal-errors');
    const saveBtn = document.getElementById('room-modal-save-btn');
    const dropzone = document.getElementById('modal-room-photo-editor');

    let previewUrls = [];
    let selectedFiles = [];

    function clearErrors() {
        errorBanner.hidden = true;
        errorBanner.replaceChildren();
    }

    function showErrors(errors) {
        clearErrors();
        if (!errors || !errors.length) return;

        const iconSvg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        iconSvg.setAttribute('width', '20');
        iconSvg.setAttribute('height', '20');
        iconSvg.setAttribute('viewBox', '0 0 24 24');
        iconSvg.setAttribute('fill', 'none');
        iconSvg.setAttribute('stroke', 'currentColor');
        iconSvg.setAttribute('stroke-width', '2');
        iconSvg.setAttribute('stroke-linecap', 'round');
        iconSvg.setAttribute('stroke-linejoin', 'round');
        iconSvg.innerHTML = '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>';

        const listWrap = document.createElement('div');
        errors.forEach(err => {
            const row = document.createElement('div');
            row.textContent = err;
            listWrap.appendChild(row);
        });

        errorBanner.appendChild(iconSvg);
        errorBanner.appendChild(listWrap);
        errorBanner.hidden = false;

        const body = modal.querySelector('.room-modal-body');
        if (body) body.scrollTop = 0;
    }

    function clearFiles() {
        previewUrls.forEach(url => URL.revokeObjectURL(url));
        previewUrls = [];
        selectedFiles = [];
        if (fileInput) fileInput.value = '';
        if (selectedGallery) selectedGallery.replaceChildren();
    }

    function resetModal() {
        form.reset();
        form.querySelector('[data-maintenance-field]').hidden = true;
        modalSubtitle.hidden = true;
        idInput.value = '';
        clearErrors();
        clearFiles();
        if (savedGallery) savedGallery.replaceChildren();
        saveBtn.disabled = false;
        saveBtn.textContent = 'Create Room';
    }

    function renderSelectedFiles() {
        previewUrls.forEach(url => URL.revokeObjectURL(url));
        previewUrls = [];
        selectedGallery.replaceChildren();

        Array.from(fileInput.files).forEach((file, index) => {
            const isImage = ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || (!file.type && /\.(jpe?g|png|webp)$/i.test(file.name));
            if (!isImage || file.size > 5 * 1024 * 1024) {
                const warning = document.createElement('p');
                warning.textContent = `${file.name}: choose a JPG, PNG or WebP image up to 5 MB.`;
                warning.className = 'muted';
                selectedGallery.append(warning);
                if (!isImage) return;
            }

            const figure = document.createElement('figure');
            figure.className = 'selected-room-photo';

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'selected-photo-remove';
            removeBtn.innerHTML = '<svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg>';
            removeBtn.setAttribute('aria-label', `Remove ${file.name}`);
            removeBtn.addEventListener('click', () => {
                const remaining = new DataTransfer();
                Array.from(fileInput.files).forEach((selected, selectedIndex) => {
                    if (selectedIndex !== index) remaining.items.add(selected);
                });
                fileInput.files = remaining.files;
                selectedFiles = Array.from(remaining.files);
                renderSelectedFiles();
            });

            const img = document.createElement('img');
            const url = URL.createObjectURL(file);
            previewUrls.push(url);
            img.src = url;
            img.alt = file.name;

            const caption = document.createElement('figcaption');
            caption.textContent = file.name;

            const previewLink = document.createElement('a');
            previewLink.href = url;
            previewLink.setAttribute('data-room-preview', '');
            previewLink.append(img);
            figure.append(previewLink, removeBtn, caption);
            selectedGallery.append(figure);
        });
    }

    if (fileInput) {
        fileInput.addEventListener('change', () => {
            const combined = new Map();
            [...selectedFiles, ...Array.from(fileInput.files)].forEach(file => {
                combined.set(`${file.name}:${file.size}:${file.lastModified}`, file);
            });
            selectedFiles = Array.from(combined.values());
            const transfer = new DataTransfer();
            selectedFiles.forEach(file => transfer.items.add(file));
            fileInput.files = transfer.files;
            renderSelectedFiles();
        });
    }

    if (dropzone && fileInput) {
        ['dragenter', 'dragover'].forEach(type => {
            dropzone.addEventListener(type, event => {
                event.preventDefault();
                dropzone.classList.add('drag-over');
            });
        });
        dropzone.addEventListener('dragleave', () => dropzone.classList.remove('drag-over'));
        dropzone.addEventListener('drop', event => {
            event.preventDefault();
            dropzone.classList.remove('drag-over');
            if (!event.dataTransfer.files.length) return;
            fileInput.files = event.dataTransfer.files;
            fileInput.dispatchEvent(new Event('change'));
        });
    }

    // Handle removing saved photos
    document.addEventListener('click', event => {
        const removeBtn = event.target.closest('[data-remove-saved-photo]');
        if (!removeBtn) return;
        const photo = removeBtn.closest('.saved-room-photo');
        if (photo) {
            const input = photo.querySelector('input[name="remove_images[]"]');
            if (input) input.disabled = false;
            photo.hidden = true;
        }
    });

    // Close handlers
    document.querySelectorAll('[data-close-room-modal]').forEach(btn => {
        btn.addEventListener('click', () => modal.close());
    });

    modal.addEventListener('click', event => {
        if (event.target === modal) modal.close();
    });

    // Open handlers
    document.addEventListener('click', async event => {
        const trigger = event.target.closest('[data-open-room-modal]');
        if (!trigger) return;

        event.preventDefault();
        const detailsMenu = trigger.closest('details');
        if (detailsMenu) detailsMenu.open = false;

        const mode = trigger.dataset.openRoomModal;
        const baseAction = form.dataset.baseAction || form.action;

        if (mode === 'add') {
            resetModal();
            modalTitle.textContent = 'Create Room';
            modalSubtitle.textContent = 'Configure room details, monthly price, occupant capacity, and photos.';
            saveBtn.textContent = 'Create Room';
            form.action = baseAction;
            modal.showModal();
            nameInput.focus();
            return;
        }

        if (mode === 'edit') {
            const roomId = trigger.dataset.roomId;
            if (!roomId) return;

            resetModal();
            modalTitle.textContent = 'Edit Room';
            modalSubtitle.hidden = false;
            modalSubtitle.textContent = 'Loading room details...';
            saveBtn.textContent = 'Save changes';
            saveBtn.disabled = true;
            idInput.value = roomId;
            form.action = baseAction.split('?')[0] + '?id=' + encodeURIComponent(roomId);
            modal.showModal();

            try {
                const url = baseAction.split('?')[0] + '?id=' + encodeURIComponent(roomId) + '&ajax=1';
                const res = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!res.ok) throw new Error('Unable to load room details.');
                const data = await res.json();
                if (!data.success || !data.room) throw new Error(data.message || 'Room not found.');

                modalTitle.textContent = 'Edit room';
                modalSubtitle.hidden = true;
                modalSubtitle.textContent = 'Update room details, monthly pricing, capacity, and photos.';
                nameInput.value = data.room.room_name;
                form.querySelector('[data-maintenance-field]').hidden = false;
                form.elements.under_maintenance.checked = data.room.under_maintenance;
                priceInput.value = data.room.monthly_price;
                form.elements.billing_type.value = data.room.billing_type;
                capacityInput.value = data.room.capacity;
                descInput.value = data.room.description;

                savedGallery.replaceChildren();
                if (data.images && data.images.length > 0) {
                    data.images.forEach(img => {
                        const div = document.createElement('div');
                        div.className = 'saved-room-photo';
                        const link = document.createElement('a');
                        link.href = img.url;
                        link.setAttribute('data-room-preview', '');
                        const photo = document.createElement('img');
                        photo.src = img.url;
                        photo.alt = data.room.room_name + ' photo';
                        photo.loading = 'lazy';
                        link.append(photo);
                        const removal = document.createElement('input');
                        removal.type = 'hidden';
                        removal.name = 'remove_images[]';
                        removal.value = img.id;
                        removal.disabled = true;
                        const remove = document.createElement('button');
                        remove.type = 'button';
                        remove.className = 'selected-photo-remove';
                        remove.setAttribute('data-remove-saved-photo', '');
                        remove.setAttribute('aria-label', 'Remove room photo');
                        remove.innerHTML = '<svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg>';
                        div.append(link, removal, remove);
                        savedGallery.appendChild(div);
                    });
                }
                saveBtn.disabled = false;
                nameInput.focus();
            } catch (err) {
                showErrors([err.message || 'Unable to load room information. Please try again.']);
                modalSubtitle.textContent = 'Error loading room data.';
                saveBtn.disabled = true;
            }
        }
    });

    // Handle modal form submission
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saveBtn.disabled) return;
        clearErrors();

        const initialBtnText = saveBtn.textContent;
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';

        try {
            const formData = new FormData(form);
            const res = await fetch(form.action, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            });

            const data = await res.json().catch(() => null);

            if (!res.ok || !data || !data.success) {
                const errors = (data && data.errors) ? data.errors : ['Unable to save room. Please check your connection and inputs.'];
                showErrors(errors);
                saveBtn.disabled = false;
                saveBtn.textContent = initialBtnText;
                return;
            }

            modal.close();
            if (window.frameElement?.closest('.record-dialog')) {
                window.frameElement.dispatchEvent(new Event('room-saved'));
            }
            if (idInput.value && typeof Swal !== 'undefined') {
                await showAppAlert({
                    icon: 'success',
                    title: 'Changes saved',
                    timer: 1800,
                    timerProgressBar: true,
                    confirmButtonText: 'OK',
                    returnFocus: false
                });
            }
            window.location.reload();
        } catch (err) {
            showErrors([err.message || 'An unexpected error occurred while saving. Please try again.']);
            saveBtn.disabled = false;
            saveBtn.textContent = initialBtnText;
        }
    });
})();
