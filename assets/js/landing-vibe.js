(() => {
    const header = document.querySelector('.landing-search-header');
    const heroSection = document.querySelector('.vibe-hero');
    if (!header || !heroSection) return;
    const spacer = document.createElement('div');
    spacer.setAttribute('aria-hidden', 'true');
    header.before(spacer);
    let queued = false;
    function updateHeader() {
        queued = false;
        const pastHero = heroSection.getBoundingClientRect().bottom <= 0;
        if (pastHero === header.classList.contains('is-past-hero')) return;
        spacer.style.height = pastHero ? header.offsetHeight + 'px' : '0px';
        header.classList.toggle('is-past-hero', pastHero);
    }
    window.addEventListener('scroll', () => {
        if (!queued) { queued = true; requestAnimationFrame(updateHeader); }
    }, { passive: true });
    window.addEventListener('resize', () => {
        if (header.classList.contains('is-past-hero')) spacer.style.height = header.offsetHeight + 'px';
        updateHeader();
    });
    updateHeader();
})();

(() => {
    const gallery=document.querySelector('[data-vibe-gallery]');
    if(gallery) {
        const slides=Array.from(gallery.querySelectorAll('[data-vibe-slide]'));let index=0;
        function show(offset) {
            index=(index+offset+slides.length)%slides.length;
            slides.forEach((slide,i)=>slide.hidden=i!==index);
            const position=gallery.querySelector('[data-vibe-position]');if(position)position.textContent=`${index+1} / ${slides.length}`;
        }
        gallery.querySelector('[data-vibe-prev]')?.addEventListener('click',()=>show(-1));
        gallery.querySelector('[data-vibe-next]')?.addEventListener('click',()=>show(1));
    }
})();

(() => {
    const hero = document.querySelector('[data-hero-rooms]');
    if (!hero) return;
    const slides = Array.from(hero.querySelectorAll('[data-hero-room]'));
    if (slides.length < 2) return;
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    let index = 0;
    const navigation = hero.parentElement.querySelector('[data-hero-navigation]');
    const indicators = document.createElement('div');
    indicators.className = 'vibe-hero-indicators';
    const indicatorButtons = slides.map((slide, slideIndex) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.setAttribute('aria-label', 'Go to room slide ' + (slideIndex + 1));
        button.setAttribute('aria-current', String(slideIndex === 0));
        button.addEventListener('click', () => {
            show(slideIndex, slideIndex > index ? 1 : -1);
            refresh();
        });
        indicators.append(button);
        return button;
    });
    const arrow = (text, label, direction) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'vibe-hero-arrow';
        button.textContent = text;
        button.setAttribute('aria-label', label);
        button.addEventListener('click', () => {
            show((index + direction + slides.length) % slides.length, direction);
            refresh();
        });
        return button;
    };
    hero.append(arrow('‹', 'Previous room slide', -1), arrow('›', 'Next room slide', 1));
    navigation.append(indicators);
    let timer;
    let gesture = null;
    let sliding = false;
    const show = (target, direction = 1, offset = 0) => {
        if (sliding || target === index) return;
        const outgoing = slides[index];
        const incoming = slides[target];
        incoming.hidden = false;
        index = target;
        indicatorButtons.forEach((button, i) => button.setAttribute('aria-current', String(i === index)));
        if (reducedMotion.matches || !incoming.animate) {
            outgoing.hidden = true;
            return;
        }
        sliding = true;
        const options = { duration: 380, easing: 'cubic-bezier(.22,1,.36,1)' };
        const leaving = outgoing.animate([
            { transform: 'translateX(' + offset + 'px)' }, { transform: 'translateX(' + (-direction * 100) + '%)' }
        ], options);
        const entering = incoming.animate([
            { transform: 'translateX(calc(' + (direction * 100) + '% + ' + offset + 'px))' }, { transform: 'translateX(0)' }
        ], options);
        Promise.allSettled([leaving.finished, entering.finished]).then(() => {
            outgoing.hidden = true;
            outgoing.style.transform = incoming.style.transform = '';
            sliding = false;
        });
    };
    const refresh = () => {
        clearInterval(timer);
        if (reducedMotion.matches || document.hidden || gesture || hero.matches(':hover, :focus-within')) return;
        timer = setInterval(() => show((index + 1) % slides.length), 5000);
    };
    hero.addEventListener('dragstart', event => event.preventDefault());
    hero.addEventListener('pointerdown', event => {
        if (event.button !== 0 || sliding || event.target.closest('button, a')) return;
        gesture = { x: event.clientX, y: event.clientY, offset: 0, neighbor: null, direction: 1 };
        clearInterval(timer);
        hero.setPointerCapture(event.pointerId);
        hero.classList.add('is-swiping');
    });
    hero.addEventListener('pointermove', event => {
        if (!gesture) return;
        const dx = event.clientX - gesture.x;
        if (Math.abs(dx) <= Math.abs(event.clientY - gesture.y) && !gesture.offset) return;
        const direction = dx < 0 ? 1 : -1;
        const neighbor = slides[(index + direction + slides.length) % slides.length];
        if (gesture.neighbor && gesture.neighbor !== neighbor) {
            gesture.neighbor.hidden = true;
            gesture.neighbor.style.transform = '';
        }
        gesture.offset = Math.max(-hero.clientWidth, Math.min(hero.clientWidth, dx));
        gesture.direction = direction;
        gesture.neighbor = neighbor;
        neighbor.hidden = false;
        slides[index].style.transform = 'translateX(' + gesture.offset + 'px)';
        neighbor.style.transform = 'translateX(calc(' + (direction * 100) + '% + ' + gesture.offset + 'px))';
    });
    const finish = event => {
        if (!gesture) return;
        const { offset, neighbor, direction } = gesture;
        gesture = null;
        hero.classList.remove('is-swiping');
        if (neighbor && event.type !== 'pointercancel' && Math.abs(offset) > Math.min(80, hero.clientWidth * .18)) {
            show((index + direction + slides.length) % slides.length, direction, offset);
        } else if (neighbor) {
            sliding = true;
            const current = slides[index];
            const options = { duration: reducedMotion.matches ? 0 : 220, easing: 'ease-out' };
            const animations = [
                current.animate([{ transform: current.style.transform }, { transform: 'translateX(0)' }], options),
                neighbor.animate([{ transform: neighbor.style.transform }, { transform: 'translateX(' + (direction * 100) + '%)' }], options)
            ];
            Promise.allSettled(animations.map(animation => animation.finished)).then(() => {
                current.style.transform = neighbor.style.transform = '';
                neighbor.hidden = true;
                sliding = false;
            });
        }
        refresh();
    };
    hero.addEventListener('pointerup', finish);
    hero.addEventListener('pointercancel', finish);
    hero.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        const direction = event.key === 'ArrowRight' ? 1 : -1;
        show((index + direction + slides.length) % slides.length, direction);
    });
    hero.addEventListener('mouseenter', refresh);
    hero.addEventListener('mouseleave', refresh);
    hero.addEventListener('focusin', refresh);
    hero.addEventListener('focusout', () => requestAnimationFrame(refresh));
    document.addEventListener('visibilitychange', refresh);
    reducedMotion.addEventListener('change', refresh);
    window.addEventListener('pagehide', () => clearInterval(timer));
    window.addEventListener('pageshow', refresh);
    refresh();
})();
