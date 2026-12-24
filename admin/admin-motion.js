// Animate numeric stat cards when they enter the viewport.
(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const animate = (el) => {
        const raw = el.textContent.trim();
        const match = raw.match(/^([+-]?(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?)(\s*(?:€|%)?)$/);
        if (!match) return;
        const number = match[1];
        const target = Number(number.replaceAll(',', ''));
        if (!Number.isFinite(target) || target === 0) return;
        const decimals = (number.split('.')[1] || '').length;
        if (decimals > 20) return;
        const format = new Intl.NumberFormat('en-US', {
            useGrouping: number.includes(','), minimumFractionDigits: decimals, maximumFractionDigits: decimals
        });
        const suffix = match[2];
        let start;
        const frame = (now) => {
            if (start === undefined) start = now;
            const progress = Math.min(1, (now - start) / 850);
            if (progress >= 1) { el.textContent = raw; return; }
            const eased = 1 - Math.pow(1 - progress, 3);
            el.textContent = format.format(target * eased) + suffix;
            requestAnimationFrame(frame);
        };
        el.textContent = format.format(0) + suffix;
        requestAnimationFrame(frame);
    };
    const cards = document.querySelectorAll('.stat-card strong:not(.stat-text)');
    if (!('IntersectionObserver' in window)) { cards.forEach(animate); return; }
    const observer = new IntersectionObserver((entries) => {
        for (const entry of entries) if (entry.isIntersecting) {
            observer.unobserve(entry.target); animate(entry.target);
        }
    }, { threshold: 0.15 });
    cards.forEach(el => observer.observe(el));
})();
