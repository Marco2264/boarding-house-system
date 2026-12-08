(() => {
    const home = document.querySelector('.landing-home');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    if (!home || reducedMotion.matches || !('IntersectionObserver' in window)) return;

    const running = new Set();
    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (!entry.isIntersecting) return;
            observer.unobserve(entry.target);
            if (reducedMotion.matches || !entry.target.animate) return;
            const animation = entry.target.animate([
                { opacity: 0.5, transform: 'translateY(16px)' },
                { opacity: 1, transform: 'translateY(0)' }
            ], { duration: 550, easing: 'cubic-bezier(.16,1,.3,1)', fill: 'none' });
            running.add(animation);
            animation.finished.then(() => running.delete(animation)).catch(() => running.delete(animation));
        });
    }, { threshold: 0.12 });

    home.querySelectorAll('.landing-story-photo, .landing-story-copy, .landing-reserve-note, .landing-location > .landing-section, .vibe-intro-copy, .vibe-gallery, .vibe-section-heading, .vibe-room-row, .vibe-browse-more, .vibe-no-rooms, .vibe-features > h2, .vibe-feature-grid > article, .vibe-footer-heading, .vibe-footer-bottom').forEach(element => observer.observe(element));

    reducedMotion.addEventListener('change', () => {
        if (!reducedMotion.matches) return;
        observer.disconnect();
        running.forEach(animation => animation.cancel());
        running.clear();
    });
})();
