// Snow accumulation and interactive snowballs for the storefront and dashboard.
(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const dashboard = ['admin', 'dashboard'].includes(document.currentScript?.dataset.snowArea);
    let enabled = document.body.dataset.snowEnabled !== '0', running = false;
    const cards = dashboard ? '.main-content .stat-card, .main-content .panel, .page-heading, .sidebar .nav-link' : '.category-card, .product-card, .offer-teaser, .home-gallery-card, .section-heading, .benefit-strip, .values-strip, .natural-banner, .page-intro, .content-card, .glass-card, .empty-state, .offer-detail, .detail-product-image, .cart-lines, .cart-summary, .order-confirmed, .auth-panel, .preferences-card, .account-orders, .about-copy, .about-image, .about-info-grid > *';
    const canvas = document.createElement('canvas');
    canvas.className = 'snow-canvas';
    canvas.hidden = !enabled;
    canvas.setAttribute('aria-hidden', 'true');
    document.body.append(canvas);
    const ctx = canvas.getContext('2d');
    if (!ctx) { canvas.remove(); return; }
    const header = document.querySelector('.store-header');
    const footer = document.querySelector('.store-footer');
    const piles = new Map(), caps = new Map(), edges = new Map(), balls = [];
    const step = 6, brush = 30, maxPile = 14;
    const anchors = CSS.supports('anchor-name: --hb-snow') && CSS.supports('top: anchor(top)');
    let serial = 0;
    const removeCap = el => {
        const cap = caps.get(el); cap?.remove(); caps.delete(el); edges.delete(el); el.style.removeProperty('anchor-name');
    };
    const placeFallback = (el, cap) => {
        if (anchors) return;
        const parent = el.parentElement;
        if (!parent) return;
        if (getComputedStyle(parent).position === 'static') parent.classList.add('snow-anchor');
        const a = el.getBoundingClientRect(), p = parent.getBoundingClientRect();
        cap.style.left = (a.left - p.left - parent.clientLeft + parent.scrollLeft) + 'px';
        cap.style.top = (a.top - p.top - parent.clientTop + parent.scrollTop - 16) + 'px';
        cap.style.width = a.width + 'px';
    };
    let width = 0, height = 0, floor = 0, flakes = [], surfaces = [];
    let dirty = true, last = performance.now(), gathering = null, dragging = null, pointer = null;
    let samples = [], pointerId = null;
    const pageX = () => window.scrollX;
    const pageY = () => window.scrollY;
    const flake = (anywhere) => {
        const r = 1 + Math.random() * 1.6;
        return { x: Math.random() * width, y: anywhere ? Math.random() * height : -10,
            r, speed: 18 + r * 12 + Math.random() * 8, phase: Math.random() * 6.28, sway: 6 + Math.random() * 14 };
    };
    const resize = () => {
        width = document.documentElement.clientWidth;
        height = window.innerHeight;
        canvas.width = width;
        canvas.height = height;
        flakes = Array.from({ length: Math.round(Math.min(90, width / 14)) }, () => flake(true));
        dirty = true;
    };
    const measure = () => {
        dirty = false;
        floor = footer ? footer.getBoundingClientRect().bottom + pageY() : document.documentElement.scrollHeight;
        const top = header ? Math.max(0, header.getBoundingClientRect().bottom) : 0;
        surfaces = [];
        for (const el of piles.keys()) if (!el.isConnected) {
            piles.delete(el); removeCap(el);
        }
        document.querySelectorAll(cards).forEach(el => {
            const rect = el.getBoundingClientRect();
            if (!rect.width || !rect.height || rect.bottom <= top || rect.top >= height) return;
            const track = el.closest('[data-gallery-track]')?.getBoundingClientRect();
            const left = Math.max(0, rect.left, track ? track.left : 0);
            const right = Math.min(width, rect.right, track ? track.right : width);
            if (right <= left) return;
            const count = Math.ceil(rect.width / step);
            if (piles.get(el)?.length !== count) {
                piles.set(el, new Array(count).fill(0));
                removeCap(el);
            }
            if (caps.has(el)) placeFallback(el, caps.get(el));
            surfaces.push({ el, rect, left, right, pile: piles.get(el), top });
        });
    };
    // Vija është pjesë e kartelës dhe lëviz natyrshëm me të gjatë scroll-it.
    const snowEdges = (el, rect) => {
        const cached = edges.get(el);
        if (cached && cached.width === rect.width && cached.height === rect.height) return cached;
        const style = getComputedStyle(el);
        const radius = value => {
            const parts = value.trim().split(/\s+/);
            const pixels = (v, size) => v.endsWith('%') ? parseFloat(v) * size / 100 : parseFloat(v) || 0;
            return [pixels(parts[0], rect.width), pixels(parts[1] || parts[0], rect.height)];
        };
        const tl = radius(style.borderTopLeftRadius), tr = radius(style.borderTopRightRadius);
        const bl = radius(style.borderBottomLeftRadius), br = radius(style.borderBottomRightRadius);
        const ratio = (size, sum) => sum > 0 ? size / sum : 1;
        const scale = Math.min(1, ratio(rect.width, tl[0] + tr[0]), ratio(rect.width, bl[0] + br[0]),
            ratio(rect.height, tl[1] + bl[1]), ratio(rect.height, tr[1] + br[1]));
        const result = { width: rect.width, height: rect.height, left: tl[0] * scale, right: tr[0] * scale };
        edges.set(el, result);
        return result;
    };
    const paintCap = surface => {
        let cap = caps.get(surface.el);
        if (!cap) {

            cap = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            cap.classList.add('snow-cap'); cap.setAttribute('aria-hidden', 'true');
            cap.setAttribute('preserveAspectRatio', 'none');
            for (const kind of ['snow-fill', 'snow-outline']) {
                const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                path.setAttribute('class', kind); cap.append(path);
            }
            if (anchors) {
                const name = '--hb-snow-' + (++serial);
                surface.el.style.setProperty('anchor-name', name);
                cap.style.setProperty('position-anchor', name);
            } else cap.classList.add('snow-cap-fallback');
            surface.el.parentElement.append(cap); caps.set(surface.el, cap);
            placeFallback(surface.el, cap);
        }
        const w = surface.rect.width, base = 16;
        const edge = snowEdges(surface.el, surface.rect);
        const left = edge.left + 0.5, right = w - edge.right - 0.5;
        cap.style.visibility = right > left ? '' : 'hidden';
        cap.setAttribute('viewBox', '0 0 ' + w + ' ' + base);
        let d = 'M ' + left + ' ' + base;
        if (right > left) surface.pile.forEach((h, i) => {
            const x = i * step + step / 2;
            if (x <= left || x >= right) return;
            const taper = Math.min(1, (x - left) / 12, (right - x) / 12);
            d += ' L ' + x + ' ' + (base - h * taper);
        });
        d += ' L ' + Math.max(left, right) + ' ' + base;
        cap.children[0].setAttribute('d', d + ' Z');
        cap.children[1].setAttribute('d', d);
    };
    const addSnow = (surface, i, amount) => {
        const pile = surface.pile;
        for (let d = -1; d <= 1; d++) {
            const j = i + d;
            if (j < 0 || j >= pile.length) continue;
            const edge = Math.min(1, (Math.min(j, pile.length - 1 - j) + 1) / 3);
            pile[j] = Math.min(maxPile * edge, pile[j] + amount * (d ? 0.6 : 1));
        }
        paintCap(surface);
    };
    const record = (x, y) => {
        const now = performance.now();
        samples.push({ x, y, t: now });
        samples = samples.filter(p => now - p.t < 110).slice(-8);
    };
    const velocity = () => {
        if (samples.length < 2 || performance.now() - samples.at(-1).t > 110) return { vx: 0, vy: 0 };
        const a = samples[0], b = samples.at(-1), dt = Math.max(0.016, (b.t - a.t) / 1000);
        const vx = (b.x - a.x) / dt, vy = (b.y - a.y) / dt;
        const scale = Math.min(1, 1800 / (Math.hypot(vx, vy) || 1));
        return { vx: vx * scale, vy: vy * scale };
    };
    const free = (ball, speed = { vx: 0, vy: 0 }) => {
        ball.mode = 'free'; ball.owner = null; ball.vx = speed.vx; ball.vy = speed.vy; ball.alpha = 1;
    };
    const surfaceRect = el => el?.isConnected ? el.getBoundingClientRect() : null;
    const dropGather = () => {
        if (!gathering) return;
        const ball = gathering;
        if (ball.owner?.isConnected && surfaceRect(ball.owner)) {
            const rect = surfaceRect(ball.owner);
            const x = ball.x - pageX();
            if (x >= rect.left && x <= rect.right) {
                ball.mode = 'card'; ball.localX = x - rect.left; ball.localY = Math.max(0, ball.y - pageY() - rect.top); ball.vy = 0;
            } else free(ball);
        } else free(ball);
        gathering = null;
    };
    const hit = (x, y) => {
        for (let i = balls.length - 1; i >= 0; i--) {
            const b = balls[i];
            if (b.mode !== 'fade' && Math.hypot(b.x - x, b.y - y) <= Math.max(13, b.r + 5)) return b;
        }
        return null;
    };
    const cursor = (kind) => {
        document.documentElement.classList.toggle('snow-grab', kind === 'grab');
        document.documentElement.classList.toggle('snow-grabbing', kind === 'drag');
    };
    const move = (event) => {
        if (pointerId !== null && event.pointerId !== pointerId) return;
        const x = event.clientX + pageX(), y = event.clientY + pageY();
        pointer = { x, y };
        if (dragging) {
            record(x, y); dragging.x = x; dragging.y = y;
            return;
        }
        if (event.pointerType === 'touch') return;
        cursor(hit(x, y) ? 'grab' : '');
        if (dirty) measure();
        if (gathering) {
            const rect = surfaceRect(gathering.owner);
            if (!rect) { dropGather(); return; }
            gathering.x = x; gathering.y = y; gathering.touched = performance.now();
            if (event.clientX < rect.left || event.clientX > rect.right) {
                free(gathering); gathering = null; return;
            }
        }
        for (const s of surfaces) {
            if (event.clientX < s.left - brush || event.clientX > s.right + brush || s.rect.top < s.top) continue;
            if (event.clientY < s.rect.top - maxPile - brush || event.clientY > s.rect.top + brush / 2) continue;
            if (gathering && gathering.owner !== s.el) continue;
            const from = Math.max(0, Math.floor((event.clientX - brush - s.rect.left) / step));
            const to = Math.min(s.pile.length - 1, Math.ceil((event.clientX + brush - s.rect.left) / step));
            let removed = 0;
            for (let i = from; i <= to; i++) {
                const amount = Math.min(5, s.pile[i]); s.pile[i] -= amount; removed += amount;
            }
            if (!removed) continue;
            paintCap(s);
            if (!gathering) {
                gathering = { x, y, r: 3, mass: 20, alpha: 1, mode: 'gather', owner: s.el, touched: performance.now() };
                if (balls.length >= 80) { const old = balls.findIndex(b => b.mode === 'fade' || b.mode === 'free'); if (old >= 0) balls.splice(old, 1); else balls.shift(); }
                balls.push(gathering);
            }
            gathering.mass = Math.min(700, gathering.mass + removed * step);
            gathering.r = Math.min(20, Math.sqrt(gathering.mass / Math.PI));
            break;
        }
    };
    window.addEventListener('pointermove', move, { passive: true });
    window.addEventListener('pointerdown', event => {
        if (event.button !== 0) return;
        const x = event.clientX + pageX(), y = event.clientY + pageY(), b = hit(x, y);
        if (!b) return;
        if (gathering === b) gathering = null;
        else dropGather();
        dragging = b; b.mode = 'drag'; b.x = x; b.y = y;
        pointerId = event.pointerId; samples = []; record(x, y);
        cursor('drag'); event.preventDefault(); event.stopPropagation();
        try { event.target.setPointerCapture(event.pointerId); } catch { /* pointer may already be released */ }
    }, { capture: true, passive: false });
    const finish = event => {
        if (pointerId !== null && event.pointerId !== pointerId) return;
        if (dragging) {
            free(dragging, velocity()); dragging = null; pointerId = null; samples = []; cursor('');
        }
        dropGather();
    };
    window.addEventListener('pointerup', finish);
    window.addEventListener('pointercancel', finish);
    window.addEventListener('blur', () => { if (dragging) free(dragging); dragging = null; pointerId = null; dropGather(); cursor(''); });
    document.addEventListener('pointerleave', () => { dropGather(); cursor(''); });
    window.addEventListener('touchmove', event => { if (dragging) event.preventDefault(); }, { passive: false });
    window.addEventListener('scroll', () => { dirty = true; if (gathering) dropGather(); }, { passive: true, capture: true });
    window.addEventListener('resize', resize);
    window.addEventListener('load', () => { dirty = true; });
    const frame = now => {
        if (!enabled) { running = false; return; }
        requestAnimationFrame(frame);
        if (now - last < 32) return;
        const dt = Math.min(0.05, (now - last) / 1000); last = now;
        if (dirty) measure();
        if (gathering && now - gathering.touched > 150) dropGather();
        ctx.clearRect(0, 0, width, height);
        ctx.fillStyle = '#fff'; ctx.strokeStyle = 'rgba(112,146,180,.55)'; ctx.lineWidth = 0.8;
        const dots = new Path2D();
        flakes.forEach((f, k) => {
            const prev = f.y; f.y += f.speed * dt; f.phase += dt * 1.2;
            f.x = (f.x + Math.cos(f.phase) * f.sway * dt + width) % width;
            for (const s of surfaces) {
                if (f.x < s.left || f.x >= s.right || s.rect.top < s.top) continue;
                const edge = snowEdges(s.el, s.rect);
                if (f.x < s.rect.left + edge.left || f.x > s.rect.right - edge.right) continue;
                const i = Math.floor((f.x - s.rect.left) / step), top = s.rect.top - s.pile[i];
                if (prev <= top + 1 && f.y >= top && Math.random() < 0.3) {
                    addSnow(s, i, f.r); flakes[k] = flake(false); return;
                }
            }
            if (f.y >= height) { flakes[k] = flake(false); return; }
            dots.moveTo(f.x + f.r, f.y); dots.arc(f.x, f.y, f.r, 0, Math.PI * 2);
        });
        ctx.fill(dots); ctx.stroke(dots);
        for (let i = balls.length - 1; i >= 0; i--) {
            const b = balls[i];
            if (b.mode === 'card') {
                if (!b.owner?.isConnected) free(b);
                else {
                    const r = surfaceRect(b.owner);
                    if (!r) { free(b); continue; }
                    b.x = pageX() + r.left + Math.min(r.width - b.r, Math.max(b.r, b.localX));
                    const bottom = pageY() + r.bottom - b.r;
                    b.vy += 900 * dt; b.localY = Math.min(r.height - b.r, b.localY + b.vy * dt);
                    b.y = pageY() + r.top + b.localY;
                    if (b.y >= bottom) b.vy = 0;
                }
            }
            if (b.mode === 'free') {
                b.vy = Math.min(2600, b.vy + 950 * dt); b.x += b.vx * dt; b.y += b.vy * dt;
                if (b.x < b.r || b.x > width - b.r) { b.x = Math.max(b.r, Math.min(width - b.r, b.x)); b.vx *= -0.55; }
                b.vx *= Math.pow(0.985, dt * 30);
                if (b.y >= floor - b.r) { b.y = floor - b.r; b.mode = 'fade'; b.age = 0; }
            }
            if (b.mode === 'fade') {
                b.age += dt; b.alpha = Math.max(0, 1 - b.age / 0.7);
                if (!b.alpha) { balls.splice(i, 1); continue; }
            }
            const x = b.x - pageX(), y = b.y - pageY();
            if (y < -b.r || y > height + b.r) continue;
            ctx.save(); ctx.globalAlpha = b.alpha; ctx.beginPath(); ctx.arc(x, y, b.r, 0, Math.PI * 2);
            ctx.fill(); ctx.stroke(); ctx.restore();
        }
    };
    const start = () => {
        if (!running) { running = true; last = performance.now(); requestAnimationFrame(frame); }
    };
    window.addEventListener('herbabloom:snow', event => {
        enabled = event.detail === true;
        document.body.dataset.snowEnabled = enabled ? '1' : '0';
        canvas.hidden = !enabled;
        if (enabled) start();
        else {
            gathering = null; dragging = null; pointerId = null; balls.length = 0; cursor('');
            for (const el of caps.keys()) removeCap(el);
            piles.clear(); edges.clear(); surfaces = []; dirty = true;
        }
    });
    resize(); if (enabled) start();
})();
