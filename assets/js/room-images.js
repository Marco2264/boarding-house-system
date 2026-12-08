document.querySelectorAll('[data-remove-saved-photo]').forEach(button => {
    button.addEventListener('click', () => {
        const photo = button.closest('.saved-room-photo');
        photo.querySelector('input[name="remove_images[]"]').disabled = false;
        photo.hidden = true;
    });
});
document.querySelectorAll('[data-image-input]:not(#modal_room_images)').forEach(input => {
    const preview = document.getElementById(input.dataset.imageInput);
    let urls = [];
    let selectedFiles = Array.from(input.files);
    const dropzone = input.closest('[data-room-dropzone]');
    if (dropzone) {
        ['dragenter', 'dragover'].forEach(type => dropzone.addEventListener(type, event => {
            event.preventDefault();
            dropzone.classList.add('drag-over');
        }));
        dropzone.addEventListener('dragleave', () => dropzone.classList.remove('drag-over'));
        dropzone.addEventListener('drop', event => {
            event.preventDefault();
            dropzone.classList.remove('drag-over');
            if (!event.dataTransfer.files.length) return;
            input.files = event.dataTransfer.files;
            input.dispatchEvent(new Event('change'));
        });
    }
    const renderSelection = () => {
        urls.forEach(url => URL.revokeObjectURL(url));
        urls = [];
        preview.replaceChildren();
        const status = document.getElementById('room-upload-status');
        if (status) status.textContent = input.files.length ? `${input.files.length} new photo${input.files.length === 1 ? '' : 's'} selected. Choose again to replace this selection.` : 'No new photos selected.';
        Array.from(input.files).forEach((file, index) => {
            const isImage=['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || (!file.type && /\.(jpe?g|png|webp)$/i.test(file.name));
            if (!isImage || file.size > 5 * 1024 * 1024) {
                const warning = document.createElement('p');
                warning.textContent = `${file.name}: choose a JPG, PNG or WebP image up to 5 MB.`;
                warning.className = 'muted';
                preview.append(warning);
                if (!isImage) return;
            }
            const figure = document.createElement('figure');
            figure.className = 'selected-room-photo';
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'selected-photo-remove';
            remove.innerHTML = '<svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg>';
            remove.setAttribute('aria-label', `Remove ${file.name}`);
            remove.addEventListener('click', () => {
                const remaining = new DataTransfer();
                Array.from(input.files).forEach((selected, selectedIndex) => {
                    if (selectedIndex !== index) remaining.items.add(selected);
                });
                input.files = remaining.files;
                selectedFiles = Array.from(remaining.files);
                renderSelection();
            });
            const image = document.createElement('img');
            const link = document.createElement('a');
            const caption = document.createElement('figcaption');
            const url = URL.createObjectURL(file);
            urls.push(url);
            image.src = url;
            link.href = url;
            link.setAttribute('data-room-preview','');
            image.alt = file.name;
            caption.textContent = file.name;
            link.append(image);
            figure.append(link, remove, caption);
            preview.append(figure);
        });
    };
    input.addEventListener('change', () => {
        const combined = new Map();
        [...selectedFiles, ...Array.from(input.files)].forEach(file => {
            combined.set(`${file.name}:${file.size}:${file.lastModified}`, file);
        });
        selectedFiles = Array.from(combined.values());
        const transfer = new DataTransfer();
        selectedFiles.forEach(file => transfer.items.add(file));
        input.files = transfer.files;
        renderSelection();
    });
    window.addEventListener('pagehide', () => urls.forEach(url => URL.revokeObjectURL(url)));
});
const viewer = document.createElement('dialog');
viewer.className = 'room-image-viewer';
viewer.id = 'room-photo-viewer';
viewer.setAttribute('aria-label','Room photo preview');
const toolbar=document.createElement('div');
toolbar.className='room-viewer-toolbar';
const count=document.createElement('span');
count.setAttribute('aria-live','polite');
const close = document.createElement('button');
close.type = 'button';
close.innerHTML = '<svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg>';
close.setAttribute('aria-label', 'Close photo preview');
close.className='btn btn-secondary';
const fullImage = document.createElement('img');
const imageError = document.createElement('p');
imageError.hidden = true;
imageError.textContent = 'This photo could not be loaded. Try another photo.';
imageError.setAttribute('role', 'status');
fullImage.addEventListener('error', () => { fullImage.hidden = true; imageError.hidden = false; });
const stage=document.createElement('div');
stage.className='room-viewer-stage';
const previous=document.createElement('button');
previous.type='button'; previous.textContent='‹'; previous.className='room-viewer-arrow btn-secondary'; previous.setAttribute('aria-label','Previous photo');
const next=document.createElement('button');
next.type='button'; next.textContent='›'; next.className='room-viewer-arrow btn-secondary'; next.setAttribute('aria-label','Next photo');
toolbar.append(count,close);
stage.append(previous,fullImage,imageError,next);
viewer.append(toolbar,stage);
document.body.append(viewer);
close.addEventListener('click', () => viewer.close());
let photos=[],photoIndex=0;
let previewTrigger;
viewer.addEventListener('close', () => previewTrigger?.focus({preventScroll:true}));
viewer.addEventListener('click', event => {
    if (event.target !== viewer) return;
    const rect = viewer.getBoundingClientRect();
    if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) viewer.close();
});
function showPhoto(index) {
    if (!photos.length) return;
    fullImage.hidden = false;
    imageError.hidden = true;
    photoIndex=(index+photos.length)%photos.length;
    fullImage.src=photos[photoIndex].href;
    fullImage.alt=photos[photoIndex].querySelector('img')?.alt || 'Room photo';
    count.textContent=`Photo ${photoIndex+1} of ${photos.length}`;
    previous.hidden=next.hidden=photos.length<2;
}
previous.addEventListener('click',()=>showPhoto(photoIndex-1));
next.addEventListener('click',()=>showPhoto(photoIndex+1));
viewer.addEventListener('keydown',event=>{
    if (event.key==='ArrowLeft' || event.key==='ArrowRight') { event.preventDefault(); showPhoto(photoIndex+(event.key==='ArrowLeft' ? -1 : 1)); }
});
let touchStart;
fullImage.addEventListener('touchstart',event=>{ touchStart=event.changedTouches[0].clientX; },{passive:true});
fullImage.addEventListener('touchend',event=>{
    const delta=event.changedTouches[0].clientX-touchStart;
    if (Math.abs(delta)>50) showPhoto(photoIndex+(delta<0 ? 1 : -1));
},{passive:true});
document.addEventListener('click', event => {
    const link=event.target.closest('[data-room-preview]');
    if (link) {
        event.preventDefault();
        if (link.closest('.room-photo-slider')) return;
        previewTrigger = link;
        photos=Array.from((link.closest('[data-room-dropzone]') || link.closest('.room-image-gallery') || link.parentElement).querySelectorAll('[data-room-preview]')).filter(photo => !photo.closest('[hidden]'));
        showPhoto(photos.indexOf(link));
        if (!viewer.open) viewer.showModal();
        close.focus({preventScroll:true});
    }
});

document.querySelectorAll('.room-photo-slider').forEach(gallery => {
    const slides = Array.from(gallery.querySelectorAll(':scope > a'));
    gallery.addEventListener('dragstart', event => event.preventDefault());
    gallery.addEventListener('click', event => {
        if (event.target.closest('a')) event.preventDefault();
    });
    const stage = document.createElement('div');
    stage.className = 'room-photo-stage';
    gallery.before(stage);
    stage.append(gallery);
    if (slides.length < 2) return;
    if (gallery.closest('.booking-preview-photos')) {
        const thumbnails = document.createElement('div');
        thumbnails.className = 'room-photo-thumbnails';
        thumbnails.setAttribute('aria-label', 'Choose room photo');
        slides.forEach((slide, photoNumber) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.setAttribute('aria-label', 'Show photo ' + (photoNumber + 1));
            const image = slide.querySelector('img').cloneNode();
            image.alt = '';
            button.append(image);
            button.addEventListener('click', () => gallery.scrollTo({ left: photoNumber * gallery.clientWidth }));
            thumbnails.append(button);
        });
        const updateThumbnails = () => {
            const current = Math.round(gallery.scrollLeft / gallery.clientWidth);
            Array.from(thumbnails.children).forEach((button, photoNumber) => button.setAttribute('aria-current', String(current === photoNumber)));
        };
        gallery.addEventListener('scroll', updateThumbnails, { passive: true });
        stage.before(thumbnails);
        updateThumbnails();
    }
    const controls = document.createElement('div');
    controls.className = 'room-photo-controls';

    const previous = document.createElement('button');
    const next = document.createElement('button');
    [previous, next].forEach(button => {
        button.type = 'button';
        button.className = 'btn btn-secondary';
    });
    previous.textContent = '‹';
    next.textContent = '›';
    previous.setAttribute('aria-label', 'Previous room photo');
    next.setAttribute('aria-label', 'Next room photo');
    const index = () => Math.round(gallery.scrollLeft / gallery.clientWidth);
    const move = direction => {
        const target = (index() + direction + slides.length) % slides.length;
        gallery.scrollTo({ left: target * gallery.clientWidth });
    };
    previous.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));

    controls.append(previous, next);
    stage.append(controls);
});
