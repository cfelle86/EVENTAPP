function hexToRgb(hex)
{
    const m = /^#?([0-9a-f]{6})$/i.exec(String(hex || ''));
    if (!m) return [57, 255, 142];
    const n = parseInt(m[1], 16);
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

function startRadarIntro(map, opts)
{
    const pending = opts.pending || {};
    const farbe = opts.farbe || '#39ff8e';
    const rgb = hexToRgb(farbe);
    const rgba = (a) => 'rgba(' + rgb[0] + ',' + rgb[1] + ',' + rgb[2] + ',' + a.toFixed(3) + ')';
    const dauer = Math.max(0.5, opts.dauer || 4);
    const umdrehungen = Math.max(1, opts.umdrehungen || 1);
    const schweif = Math.max(10, Math.min(360, opts.schweif || 80));
    const intens = Math.max(0, Math.min(1, (opts.intensitaet === undefined ? 60 : opts.intensitaet) / 100));
    const abdunkeln = Math.max(0, Math.min(100, opts.abdunkeln === undefined ? 70 : opts.abdunkeln)) / 100;
    const stil = opts.stil || 1;
    const pingMax = Math.max(0, opts.pingDurchgaenge === undefined ? 1 : opts.pingDurchgaenge);

    let active = true, raf = null, start = 0, totalAngle = 0;
    let canvas = null, dimEl = null, skip = null;

    function angleFrom(lat0, lng0, lat, lng) {
        const kx = 111.32 * Math.cos(lat0 * Math.PI / 180), ky = 110.57;
        const dx = (lng - lng0) * kx, dy = (lat - lat0) * ky;
        return (Math.atan2(dx, dy) * 180 / Math.PI + 360) % 360;
    }

    function pinEl(id) { return document.querySelector('.req-' + id); }

    function pingEl(el) {
        el.classList.remove('ping');
        void el.offsetWidth;
        el.classList.add('ping');
    }

    function pass(id, p) {
        p.passCount = (p.passCount || 0) + 1;
        p.passAngle = totalAngle;
        p.next = p.angle + 360 * p.passCount;
        const el = pinEl(id);
        if (!el) return;
        if (!p.done) {
            p.done = true;
            el.classList.remove('veiled');
            el.classList.add('revealed');
            if (opts.onReveal) opts.onReveal(id);
        }
        if (p.passCount <= pingMax) pingEl(el);
    }

    function updatePins() {
        const c = map.getCenter();
        for (const id in pending) {
            const p = pending[id];
            if (!p.angleInit) {
                p.angle = angleFrom(c.lat, c.lng, p.lat, p.lng);
                p.next = p.angle;
                p.angleInit = true;
            }
            p.angle = angleFrom(c.lat, c.lng, p.lat, p.lng);
            if (totalAngle >= p.next) pass(id, p);
            if (p.done) {
                const frac = Math.min(1, (totalAngle - p.passAngle) / 360);
                const el = pinEl(id);
                if (el) el.style.opacity = (1 - abdunkeln * frac).toFixed(3);
            }
        }
    }

    function drawBeam(ctx, cx, cy, radius) {
        const N = Math.max(10, Math.min(90, Math.round(schweif / 2)));
        for (let i = 0; i < N; i++) {
            const a1 = totalAngle - (i + 1) * (schweif / N);
            const a2 = totalAngle - i * (schweif / N);
            const alpha = intens * 0.35 * Math.pow(1 - i / N, 1.6);
            ctx.fillStyle = rgba(alpha);
            ctx.beginPath();
            ctx.moveTo(cx, cy);
            ctx.arc(cx, cy, radius, (a1 - 90) * Math.PI / 180, (a2 - 90) * Math.PI / 180);
            ctx.closePath();
            ctx.fill();
        }
        const lead = (totalAngle - 90) * Math.PI / 180;
        ctx.strokeStyle = rgba(intens);
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.moveTo(cx, cy);
        ctx.lineTo(cx + Math.cos(lead) * radius, cy + Math.sin(lead) * radius);
        ctx.stroke();
        ctx.fillStyle = rgba(intens * 0.9);
        ctx.beginPath();
        ctx.arc(cx, cy, 4, 0, Math.PI * 2);
        ctx.fill();
    }

    function drawFig(ctx, x, y, s, alpha) {
        ctx.save();
        ctx.translate(x, y);
        ctx.fillStyle = rgba(alpha);
        ctx.beginPath();
        ctx.arc(0, -s * 0.32, s * 0.18, 0, Math.PI * 2);
        ctx.fill();
        ctx.beginPath();
        ctx.moveTo(-s * 0.22, s * 0.5);
        ctx.lineTo(0, -s * 0.1);
        ctx.lineTo(s * 0.22, s * 0.5);
        ctx.closePath();
        ctx.fill();
        ctx.restore();
    }

    function drawAussenring(ctx, cx, cy, R) {
        const G = Math.max(4, Math.min(16, opts.gegenlaeufer || 8));
        ctx.strokeStyle = rgba(intens * 0.5);
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.arc(cx, cy, R, 0, Math.PI * 2);
        ctx.stroke();
        for (let i = 0; i < G; i++) {
            const a = (-totalAngle + i * (360 / G)) * Math.PI / 180;
            drawFig(ctx, cx + Math.cos(a) * R, cy + Math.sin(a) * R, 14, intens * 0.9);
        }
    }

    function drawSonarRinge(ctx, cx, cy, R) {
        const ringe = Math.max(2, Math.min(4, opts.ringe || 3));
        const speed = Math.max(0.25, opts.ringSpeed || 1);
        for (let j = 0; j < ringe; j++) {
            const r = R * (0.5 + j * (0.5 / ringe));
            const dir = j % 2 === 0 ? 1 : -1;
            const rot = totalAngle * speed * (0.5 + j * 0.25) * dir;
            ctx.strokeStyle = rgba(intens * 0.14);
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.arc(cx, cy, r, 0, Math.PI * 2);
            ctx.stroke();
            const segs = 8;
            for (let s = 0; s < segs; s++) {
                const a0 = rot + s * (360 / segs);
                ctx.strokeStyle = rgba(intens * 0.22);
                ctx.lineWidth = 3;
                ctx.beginPath();
                ctx.arc(cx, cy, r, (a0 - 90) * Math.PI / 180, (a0 + 22 - 90) * Math.PI / 180);
                ctx.stroke();
            }
            const comet = rot * 1.6;
            ctx.save();
            ctx.shadowColor = rgba(intens);
            ctx.shadowBlur = 14;
            ctx.strokeStyle = rgba(intens * 0.85);
            ctx.lineWidth = 3;
            ctx.beginPath();
            ctx.arc(cx, cy, r, (comet - 40 - 90) * Math.PI / 180, (comet - 90) * Math.PI / 180);
            ctx.stroke();
            ctx.restore();
        }
    }

    function draw() {
        const dpr = window.devicePixelRatio || 1;
        const w = canvas.parentElement.clientWidth, h = canvas.parentElement.clientHeight;
        if (canvas.width !== Math.round(w * dpr) || canvas.height !== Math.round(h * dpr)) {
            canvas.width = Math.round(w * dpr);
            canvas.height = Math.round(h * dpr);
        }
        const ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, w, h);
        const cx = w / 2, cy = h / 2;
        const radius = Math.sqrt(w * w + h * h);
        drawBeam(ctx, cx, cy, radius);
        if (stil === 2) drawAussenring(ctx, cx, cy, Math.min(w, h) * 0.44);
        if (stil === 3) drawSonarRinge(ctx, cx, cy, Math.min(w, h) * 0.46);
    }

    function loop(now) {
        if (!active) return;
        const t = (now - start) / 1000;
        totalAngle = (t / dauer) * 360;
        draw();
        updatePins();
        if (t >= dauer * umdrehungen) { api.end(); return; }
        raf = requestAnimationFrame(loop);
    }

    const container = map.getContainer();
    container.classList.add('intro-live');
    container.style.setProperty('--radar', farbe);
    if ((opts.dimmung || 0) > 0) {
        dimEl = document.createElement('div');
        dimEl.className = 'radar-dim';
        dimEl.style.cssText = 'position:absolute;left:0;top:0;width:100%;height:100%;background:#000;pointer-events:none;z-index:440;opacity:0;transition:opacity .7s ease;';
        container.appendChild(dimEl);
        requestAnimationFrame(() => { requestAnimationFrame(() => { if (dimEl) dimEl.style.opacity = String((opts.dimmung || 0) / 100); }); });
    }
    canvas = document.createElement('canvas');
    canvas.className = 'radar-canvas';
    canvas.style.cssText = 'position:absolute;left:0;top:0;width:100%;height:100%;pointer-events:none;z-index:450;transition:opacity .7s ease;';
    container.appendChild(canvas);
    skip = document.createElement('button');
    skip.className = 'btn small radar-skip';
    skip.textContent = 'Radar überspringen';
    container.appendChild(skip);

    const api = {
        end() {
            if (!active) return;
            active = false;
            if (raf) cancelAnimationFrame(raf);
            for (const id in pending) {
                const p = pending[id];
                if (!p.done) {
                    p.done = true;
                    const el = pinEl(id);
                    if (el) { el.classList.remove('veiled'); el.classList.add('revealed'); }
                    if (opts.onReveal) opts.onReveal(id);
                }
                const el = pinEl(id);
                if (el) el.style.opacity = '';
            }
            container.classList.remove('intro-live');
            const fade = (el) => {
                if (!el) return;
                el.classList.add('fadeout');
                el.style.opacity = '0';
                setTimeout(() => el.remove(), 800);
            };
            fade(canvas);
            fade(dimEl);
            if (skip) skip.remove();
            if (opts.onEnd) opts.onEnd();
        }
    };
    skip.onclick = () => api.end();
    start = performance.now();
    raf = requestAnimationFrame(loop);
    return api;
}
