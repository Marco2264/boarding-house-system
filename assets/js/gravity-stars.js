(() => {
    const canvas = document.querySelector('.gravity-stars');
    const ctx = canvas?.getContext('2d');
    if (!ctx) return;
    const panel = canvas.parentElement;
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    let width, height, stars = [], frame = 0, visible = false;
    let pointerX = 0, pointerY = 0;

    function draw(move) {
        ctx.clearRect(0, 0, width, height);
        ctx.fillStyle = ctx.shadowColor = getComputedStyle(canvas).color;
        for (const star of stars) {
            if (move) {
                const dx = pointerX - star.x, dy = pointerY - star.y;
                const distance = Math.hypot(dx, dy);
                const influence = Math.max(0, 1 - distance / 100);
                const pull = 0.075 * influence / Math.max(1, distance);
                star.vx = star.vx * 0.995 + dx * pull;
                star.vy = star.vy * 0.995 + dy * pull;
                star.x = (star.x + star.vx + width) % width;
                star.y = (star.y + star.vy + height) % height;
                star.glow += (influence - star.glow) * 0.1;
            }
            ctx.globalAlpha = 0.75 + star.glow * 0.25;
            ctx.shadowBlur = 4 + 11 * star.glow;
            ctx.beginPath();
            ctx.arc(star.x, star.y, star.radius, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    function tick() {
        draw(true);
        frame = requestAnimationFrame(tick);
    }
    function refresh() {
        cancelAnimationFrame(frame);
        if (!width || !height || !visible || document.hidden) return;
        if (motion.matches) draw(false);
        else tick();
    }
    new ResizeObserver(() => {
        const bounds = canvas.getBoundingClientRect();
        width = bounds.width;
        height = bounds.height;
        const scale = window.devicePixelRatio || 1;
        canvas.width = Math.round(width * scale);
        canvas.height = Math.round(height * scale);
        ctx.setTransform(scale, 0, 0, scale, 0, 0);
        stars = Array.from({length: 75}, () => ({
            x: Math.random() * width, y: Math.random() * height,
            vx: (Math.random() * 2 - 1) * 0.3, vy: (Math.random() * 2 - 1) * 0.3,
            radius: 1 + Math.random() * 2, glow: 0
        }));
        refresh();
    }).observe(canvas);
    new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        refresh();
    }).observe(panel);
    panel.addEventListener('pointermove', event => {
        const bounds = canvas.getBoundingClientRect();
        pointerX = event.clientX - bounds.left;
        pointerY = event.clientY - bounds.top;
    });
    document.addEventListener('visibilitychange', refresh);
    motion.addEventListener('change', refresh);
})();
