function startRadarIntro(map, opts)
{
    const pending = opts.pending || {};
    let active = true, raf = null, start = 0, angle = 0, canvas = null, dimEl = null, skip = null;

    function angleFrom(lat0, lng0, lat, lng) {
        const kx = 111.32 * Math.cos(lat0 * Math.PI / 180), ky = 110.57;
        const dx = (lng - lng0) * kx, dy = (lat - lat0) * ky;
        return (Math.atan2(dx, dy) * 180 / Math.PI + 360) % 360;
    }

    function drawBeam() {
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
        const intensity = (opts.deckkraft || 0) / 100;
        const N = 45, sweep = 80;
        for (let i = 0; i < N; i++) {
            const a1 = angle - (i + 1) * (sweep / N);
            const a2 = angle - i * (sweep / N);
            const alpha = intensity * 0.35 * Math.pow(1 - i / N, 1.6);
            ctx.fillStyle = 'rgba(57, 255, 142, ' + alpha.toFixed(3) + ')';
            ctx.beginPath();
            ctx.moveTo(cx, cy);
            ctx.arc(cx, cy, radius, (a1 - 90) * Math.PI / 180, (a2 - 90) * Math.PI / 180);
            ctx.closePath();
            ctx.fill();
        }
        const lead = (angle - 90) * Math.PI / 180;
        ctx.strokeStyle = 'rgba(57, 255, 142, ' + intensity.toFixed(3) + ')';
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.moveTo(cx, cy);
        ctx.lineTo(cx + Math.cos(lead) * radius, cy + Math.sin(lead) * radius);
        ctx.stroke();
        ctx.fillStyle = 'rgba(57, 255, 142, ' + (intensity * 0.9).toFixed(3) + ')';
        ctx.beginPath();
        ctx.arc(cx, cy, 4, 0, Math.PI * 2);
        ctx.fill();
    }

    function revealPassed() {
        const c = map.getCenter();
        for (const id in pending) {
            const p = pending[id];
            if (p.done) continue;
            if (angleFrom(c.lat, c.lng, p.lat, p.lng) <= angle + 3) {
                p.done = true;
                if (opts.onReveal) opts.onReveal(id);
            }
        }
    }

    function loop(now) {
        if (!active) return;
        const t = (now - start) / 1000;
        const frac = Math.min(1, t / opts.dauer);
        angle = frac * 360;
        drawBeam();
        revealPassed();
        if (frac >= 1) { api.end(); return; }
        raf = requestAnimationFrame(loop);
    }

    const container = map.getContainer();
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
                    if (opts.onReveal) opts.onReveal(id);
                }
            }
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
