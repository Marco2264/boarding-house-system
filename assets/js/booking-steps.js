(() => {
    const form = document.querySelector('[data-booking-wizard]');
    if (!form) return;
    const phoneFields = Array.from(form.querySelectorAll('input[type="tel"]'));
    const phoneDigits = value => {
        const digits = value.replace(/\D/g, '');
        if (value.trim().startsWith('+63') || (digits.length >= 12 && digits.startsWith('63'))) {
            return digits.slice(2, 12);
        }
        return digits.replace(/^0/, '').slice(0, 10);
    };
    for (const field of phoneFields) {
        const wrapper = document.createElement('span');
        wrapper.className = 'reservation-phone';
        const prefix = document.createElement('span');
        prefix.textContent = '+63';
        prefix.setAttribute('aria-hidden', 'true');
        field.before(wrapper);
        wrapper.append(prefix, field);
        field.setAttribute('aria-description', 'Philippine mobile number, 10 digits after +63');
        field.inputMode = 'numeric';
        field.removeAttribute('maxlength');
        field.pattern = '9[0-9]{2} - [0-9]{3} - [0-9]{4}';
        field.placeholder = 'xxx - xxx - xxxx';
        field.removeAttribute('title');
        const format = () => {
            const value = field.value;
            const digits = phoneDigits(value);
            const position = phoneDigits(value.slice(0, field.selectionStart ?? value.length)).length;
            field.value = [digits.slice(0, 3), digits.slice(3, 6), digits.slice(6)].filter(Boolean).join(' - ');
            let caret = 0;
            let counted = 0;
            while (counted < position && caret < field.value.length) {
                if (/[0-9]/.test(field.value[caret++])) counted++;
            }
            field.setSelectionRange(caret, caret);
        };
        field.addEventListener('input', format);
        format();
    }
    form.addEventListener('formdata', event => {
        for (const field of phoneFields) {
            const digits = phoneDigits(field.value);
            event.formData.set(field.name, digits ? '+63' + digits : '');
        }
    });
    const sections = Array.from(form.querySelectorAll('.profile-section'));
    const labels = ['Your details', 'Address', 'Parents info'];
    const groups = [[sections[0], sections[3], sections[1]], [sections[2]], sections.slice(4)];
    const steps = groups.map((fields,index) => {
        const step = document.createElement('div');
        step.dataset.step = index;
        step.tabIndex = -1;
        step.setAttribute('role','region');
        step.setAttribute('aria-label',labels[index]);
        fields[0].before(step);
        for (const field of fields) {
            field.querySelector('.profile-step')?.remove();
            step.append(field);
        }
        return step;
    });
    steps[0].append(sections[5]);
    const progress = document.createElement('ol');
    progress.className = 'booking-progress';
    progress.setAttribute('aria-label','Reservation progress');
    progress.innerHTML = labels.map((label,index) => `<li><button type="button" class="booking-progress-link" aria-label="Go to ${label}"><span class="booking-progress-number">${index+1}</span><span class="booking-progress-label">${label}</span></button></li>`).join('');
    const heading = document.querySelector('.reservation-form-heading');
    heading.append(progress);
    const navigation = document.createElement('div');
    navigation.className = 'booking-step-actions';
    const back = document.createElement('button');
    back.type = 'button'; back.className = 'btn-secondary'; back.textContent = 'Back';
    const next = document.createElement('button');
    next.type = 'button'; next.textContent = 'Next';
    navigation.append(back,next);
    const submit = form.querySelector('button[type="submit"]');
    submit.before(navigation);
    navigation.append(submit);
    const note = form.querySelector('.alert.info');
    const parentStep = steps[steps.length-1];
    function updateReviewButton() {
        const hasDetails = Array.from(parentStep.querySelectorAll('input, textarea'))
            .some(field => field.value.trim());
        submit.textContent = hasDetails ? 'Review reservation' : 'Skip';
    }
    parentStep.addEventListener('input', updateReviewButton);
    updateReviewButton();
    const review=document.createElement('dialog');
    review.className='booking-review-modal';
    review.setAttribute('aria-labelledby','booking-review-title');
    review.innerHTML='<header><div><h2 id="booking-review-title">Review your reservation</h2><p>Check your details before sending your request.</p></div><button type="button" class="booking-review-close" aria-label="Close review"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button></header><div class="booking-review-body"></div><footer><button type="button" class="btn btn-secondary" data-review-edit>Back to edit</button><button type="button" class="btn" data-review-confirm>Confirm reservation</button></footer>';
    document.body.append(review);
    let confirmed=false;
    const closeReview=()=>review.close();
    review.querySelector('.booking-review-close').addEventListener('click',closeReview);
    review.querySelector('[data-review-edit]').addEventListener('click',closeReview);
    review.addEventListener('close',()=>{
        confirmed=false;
        if (!submit.hidden) submit.focus({preventScroll:true});
    });
    review.querySelector('[data-review-confirm]').addEventListener('click',()=>{
        confirmed=true;
        form.requestSubmit(submit);
    });
    function openReview() {
        const body=review.querySelector('.booking-review-body');
        body.replaceChildren();
        const room=document.querySelector('.reservation-room-panel h3')?.textContent || '';
        const price=document.querySelector('.reservation-panel-price')?.textContent || '';
        const summary=document.createElement('div');
        summary.className='booking-review-room';
        const photo=document.querySelector('.reservation-room-photo img');
        if (photo) {
            const thumbnail=document.createElement('img');
            thumbnail.src=photo.src;
            thumbnail.alt='';
            summary.append(thumbnail);
        }
        const roomDetails=document.createElement('div');
        const roomName=document.createElement('strong');
        roomName.textContent=room;
        const roomRate=document.createElement('p');
        const amount=document.createElement('strong');
        amount.textContent=price;
        roomRate.append(amount, ' per occupant / month');
        roomDetails.append(roomName,roomRate);
        summary.append(roomDetails);
        body.append(summary);
        const fields=[
            ['first_name middle_initial last_name','Full name'],
            ['birthday','Birthday'],['contact_number','Contact number'],['email','Email'],
            ['address_line barangay_code city_code province_code','Home address',', '],
            ['boarder_type','Classification'],['occupation','Occupation'],
            ['father_first_name father_middle_initial father_last_name','Father’s name'],
            ['father_contact_number','Father’s contact'],
            ['mother_first_name mother_middle_initial mother_last_name','Mother’s name'],
            ['mother_contact_number','Mother’s contact'],['reason','Reservation note']
        ];
        const lists=labels.map((label,index)=>{
            const section=document.createElement('section');
            section.className='booking-review-section';
            const heading=document.createElement('h3');
            heading.textContent=label;
            const edit=document.createElement('button');
            edit.type='button';
            edit.className='btn btn-secondary';
            edit.textContent='Edit';
            edit.setAttribute('aria-label',`Edit ${label.toLowerCase()}`);
            edit.addEventListener('click',()=>{
                review.close();
                show(index,true);
            });
            const header=document.createElement('div');
            header.className='booking-review-section-heading';
            header.append(heading,edit);
            const list=document.createElement('dl');
            section.append(header,list);
            body.append(section);
            return list;
        });
        fields.forEach(([names,label,separator=' '])=>{
            const inputs=names.split(' ').map(name=>form.elements.namedItem(name));
            const filled=inputs.filter(field=>field && !field.disabled && field.value?.trim());
            if(!filled.length) return;
            const value=filled.map(field=>{
                if (field.tagName==='SELECT') return field.selectedOptions[0]?.textContent.trim();
                return field.type==='tel' ? '+63 ' + field.value.trim() : field.value.trim();
            }).join(separator);
            const row=document.createElement('div');
            if (names.startsWith('father_')) row.classList.add('booking-review-father');
            else if (names.startsWith('mother_')) row.classList.add('booking-review-mother');
            else if (names==='boarder_type' || names==='reason') row.classList.add('booking-review-full-row');
            const term=document.createElement('dt'); term.textContent=label;
            const detail=document.createElement('dd'); detail.textContent=value;
            row.append(term,detail);
            lists[Number(filled[0].closest('[data-step]').dataset.step)].append(row);
        });
        lists[2].parentElement.hidden = !lists[2].childElementCount;
        review.showModal();
        body.scrollTop=0;
    }
    let current = 0;
    const reducedMotion=window.matchMedia('(prefers-reduced-motion: reduce)');
    form.noValidate = true;
    function show(index, navigate=false) {
        const direction=index>=current ? 1 : -1;
        current = index;
        steps.forEach((step,i) => { step.hidden = i !== index; });
        Array.from(progress.children).forEach((item,i) => {
            item.classList.toggle('active',i===index);
            item.classList.toggle('complete',i<index);
            item.querySelector('button').disabled=i===index;
            if (i===index) item.setAttribute('aria-current','step');
            else item.removeAttribute('aria-current');
        });
        back.disabled = index===0;
        next.hidden = index===steps.length-1;
        submit.hidden = index!==steps.length-1;
        if (note) note.hidden = index!==steps.length-1;
        next.textContent=index<steps.length-1 ? `Next: ${labels[index+1]}` : 'Next';
        if (navigate) {
            steps[index].focus({preventScroll:true});
            const panel=document.getElementById('reservation-form');
            if (getComputedStyle(form).overflowY==='auto') {
                form.scrollTo({top:0,behavior:'instant'});
            } else {
                const top=panel.getBoundingClientRect().top;
                const header=document.querySelector('.public-navbar');
                const offset=(header?.getBoundingClientRect().height || 0)+16;
                if (top<offset || top>window.innerHeight*.4) window.scrollTo({top:Math.max(0,window.scrollY+top-offset),behavior:reducedMotion.matches?'instant':'smooth'});
            }
            steps[index].getAnimations().forEach(animation=>animation.cancel());
            if (!reducedMotion.matches) steps[index].animate([{opacity:0,transform:`translateX(${direction*8}px)`},{opacity:1,transform:'translateX(0)'}],{duration:160,easing:'ease-out'});
        }
    }
    function valid(index, report=true) {
        if (index===1 && ['province_code','city_code','barangay_code'].some(id => {
            const field = document.getElementById(id);
            return field.disabled || !field.value;
        })) {
            if (report) {
                document.getElementById('address-status').textContent = 'Choose your province, city or municipality, and barangay before continuing.';
                steps[index].querySelector(':is(select, input[role="combobox"]):enabled:invalid')?.reportValidity();
            }
            return false;
        }
        for (const field of steps[index].querySelectorAll('input,select,textarea')) {
            if (!field.checkValidity()) {
                if (report) {
                    const disclosure = field.closest('details');
                    if (disclosure) disclosure.open = true;
                    field.reportValidity();
                }
                return false;
            }
        }
        return true;
    }
    function goTo(index) {
        if (index>current) {
            for (let check=current; check<index; check++) {
                if (!valid(check,false)) { show(check,true); valid(check); return; }
            }
        }
        show(index,true);
    }
    back.addEventListener('click',() => goTo(current-1));
    Array.from(progress.children).forEach((item,index)=>{
        item.querySelector('button').addEventListener('click',()=>{
            goTo(index);
        });
    });
    next.addEventListener('click',() => goTo(current+1));
    form.addEventListener('submit',event => {
        if (current!==steps.length-1) {
            event.preventDefault();
            goTo(current+1);
            return;
        }
        for (let index=0; index<steps.length; index++) {
            if (!valid(index,false)) {
                event.preventDefault();
                confirmed=false;
                if (review.open) review.close();
                show(index,true);
                valid(index);
                return;
            }
        }
        if(!confirmed) { event.preventDefault(); openReview(); return; }
        review.querySelector('[data-review-confirm]').disabled=true;
        review.querySelector('[data-review-confirm]').textContent='Sending…';
        submit.disabled=true;
    });
    show(0);
})();
