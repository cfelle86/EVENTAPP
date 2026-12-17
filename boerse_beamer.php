<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>📈 Börsencrash – Live</title>
<style>
    * { box-sizing: border-box; }
    html, body { margin: 0; height: 100%; overflow: hidden; }
    body {
        background: #000; color: #e6e9ef;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
        display: flex; flex-direction: column;
    }
    header {
        display: flex; align-items: center; gap: 10px;
        height: 52px; padding: 0 16px; flex: 0 0 auto;
        background: #000; border-bottom: 1px solid #222;
    }
    header h1 { font-size: 18px; margin: 0; flex: 1; }
    #uhrzeit { font-size: 16px; color: #9aa3b2; font-variant-numeric: tabular-nums; margin-right: 8px; }
    .btn {
        padding: 5px 10px; border-radius: 8px; border: 1px solid #3a4356;
        background: #0a0a0a; color: #cdd3de; font-size: 13px; cursor: pointer;
    }
    .btn:hover { filter: brightness(1.15); }
    .btn.aktiv { background: #1f6feb; border-color: #1f6feb; color: #fff; }
    #grid {
        flex: 1 1 auto; display: grid; gap: 12px; padding: 12px;
        min-height: 0; overflow: visible; background: #000;
    }
    #grid.l1 { grid-template-columns: 1fr; grid-template-rows: 1fr; }
    #grid.l2 { grid-template-columns: repeat(2, 1fr); grid-template-rows: 1fr; }
    #grid.l4 { grid-template-columns: repeat(2, 1fr); grid-template-rows: repeat(2, 1fr); }
    #grid.l8 { grid-template-columns: repeat(4, 1fr); grid-template-rows: repeat(2, 1fr); }
    #grid.lL { grid-template-columns: 1.15fr 1fr 1fr 1fr; grid-template-rows: repeat(3, 1fr); }
    .tile.listen-tile { grid-row: 1 / span 3; grid-column: 1; cursor: default; overflow: hidden; }
    .listen-tile .liste { flex: 1 1 auto; overflow: hidden; display: flex; flex-direction: column; }
    .listen-tile .liste .zeile {
        display: flex; align-items: baseline; gap: 10px;
        padding: 4px 2px; border-bottom: 1px solid rgba(255,255,255,.06); flex: 0 0 auto;
    }
    .listen-tile .liste .zeile .lname { flex: 1 1 auto; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .listen-tile .liste .zeile .lpreis { font-weight: 700; font-variant-numeric: tabular-nums; border-radius: 6px; padding: 0 8px; }
    .listen-tile .liste .zeile .lpct { font-weight: 700; font-variant-numeric: tabular-nums; }
    .lpct.up, .pct.up { color: #4caf50; }
    .lpct.down, .pct.down { color: #e53935; }
    .lpct.flat, .pct.flat { color: #9aa3b2; }
    .kopf .preis.flash-up { animation: preisFlashUp var(--flash) ease-out; }
    .kopf .preis.flash-down { animation: preisFlashDown var(--flash) ease-out; }
    @keyframes preisFlashUp { 0% { background: rgba(76, 175, 80, .95); color: #fff; } 85% { background: rgba(76, 175, 80, .9); color: #fff; } 100% { background: transparent; } }
    @keyframes preisFlashDown { 0% { background: rgba(229, 57, 53, .95); color: #fff; } 85% { background: rgba(229, 57, 53, .9); color: #fff; } 100% { background: transparent; } }
    .lpreis.flash-up { animation: preisFlashUp var(--flash) ease-out; }
    .lpreis.flash-down { animation: preisFlashDown var(--flash) ease-out; }
    .tile {
        position: relative; display: flex; flex-direction: column;
        background: #000; border: 1px solid #262c38; border-radius: 14px;
        padding: 10px 14px; min-height: 0; min-width: 0; overflow: visible;
        cursor: grab;
    }
    .tile.dragover { border-color: #1f6feb; }
    .tile.versteckt { display: none; }
    .kopf { display: flex; align-items: baseline; gap: 12px; flex: 0 0 auto; padding: 2px 4px 6px; flex-wrap: wrap; }
    .kopf .titel { color: var(--textfarbe, #e6e9ef); font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .kopf .preis { color: var(--textfarbe, #e6e9ef); font-weight: 700; font-variant-numeric: tabular-nums; }
    .kopf .pct { font-weight: 700; font-variant-numeric: tabular-nums; }
    .kopf .pct.up { color: #4caf50; }
    .kopf .pct.down { color: #e53935; }
    .kopf .pct.flat { color: #9aa3b2; }
    .kopf .delta { font-weight: 700; font-variant-numeric: tabular-nums; border-radius: 6px; padding: 1px 8px; }
    .kopf .delta.up { color: #4caf50; }
    .kopf .delta.down { color: #e53935; }
    .kopf .delta.flat { color: #9aa3b2; }
    .kopf .delta.flash-up { animation: flashUp var(--flash) ease-out; }
    .kopf .delta.flash-down { animation: flashDown var(--flash) ease-out; }
    @keyframes flashUp { 0% { background: rgba(76, 175, 80, .75); } 100% { background: transparent; } }
    @keyframes flashDown { 0% { background: rgba(229, 57, 53, .75); } 100% { background: transparent; } }
    .tile canvas { flex: 1 1 auto; min-height: 0; width: 100%; }
    .banner {
        display: none; position: absolute; top: 46px; left: 50%; transform: translateX(-50%);
        padding: 4px 16px; border-radius: 999px; font-weight: 800; z-index: 5; pointer-events: none;
    }
    .banner.crash { background: rgba(229, 57, 53, .92); color: #fff; border: 1px solid #ff8a80; }
    .banner.warn { background: rgba(245, 159, 10, .15); color: #ffb74d; border: 1px solid #f59f0a; }
    .tile.crash { animation: lampe 1s steps(2, end) infinite; }
    @keyframes lampe {
        0%, 100% { border-color: #ff5252; box-shadow: 0 0 var(--str) calc(var(--str) * 0.35) rgba(229, 57, 53, .5); }
        50% { border-color: #7f1d1d; box-shadow: 0 0 calc(var(--str) * 0.35) 0 rgba(229, 57, 53, .1); }
    }
    .tile.crash .banner.crash { display: block; }
    .tile.warn .banner.warn { display: block; }
    #leer { margin: auto; color: #9aa3b2; font-size: 18px; }
    #hinweis {
        position: fixed; bottom: 10px; right: 14px; color: #5b6472; font-size: 11px;
    }
</style>
</head>
<body>
<header>
    <h1 id="haupttitel">📈 Börsencrash – Live</h1>
    <span id="uhrzeit">--:--:--</span>
    <button class="btn" data-lay="1">1</button>
    <button class="btn" data-lay="2">2</button>
    <button class="btn" data-lay="4">4</button>
    <button class="btn" data-lay="8">8</button>
    <button class="btn" data-lay="L">📋 9+Liste</button>
    <button class="btn" id="btn-slide">🎞️ Slideshow</button>
    <button class="btn" id="btn-full">⛶ Vollbild</button>
</header>
<main id="grid" class="l4"></main>
<div id="leer" hidden>Warte auf Börsen-Daten …</div>
<div id="hinweis">Kacheln per Drag &amp; Drop tauschen · Tasten: 1/2/4/8 Layout · S Slideshow · F Vollbild</div>

<script>
(function () {
    'use strict';
    var D = null;
    var drinks = [];
    var tiles = {};
    var letzteAnim = {};
    var layout = localStorage.getItem('boerse_beamer_layout') || '4';
    var slideshow = localStorage.getItem('boerse_beamer_slide') === '1';
    var slideIdx = 0;
    var order = [];
    try { order = JSON.parse(localStorage.getItem('boerse_beamer_order') || '[]') || []; } catch (e) { order = []; }

    var grid = document.getElementById('grid');
    var leer = document.getElementById('leer');
    var btnSlide = document.getElementById('btn-slide');
    var listeTile = null;

    function fmt(v) { return Number(v).toFixed(2).replace('.', ',') + ' €'; }
    function fmtPct(v) {
        var s = v > 0 ? '+' : (v < 0 ? '−' : '±');
        return s + Math.abs(v).toFixed(1).replace('.', ',') + ' %';
    }
    function uhr(t) {
        var d = new Date(t * 1000);
        return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
    }
    function hexA(hex, a) {
        var n = parseInt(String(hex).slice(1), 16);
        return 'rgba(' + ((n >> 16) & 255) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + a + ')';
    }

    function sortiere() {
        var map = {};
        drinks.forEach(function (d) { map[d.id] = d; });
        var out = [];
        order.forEach(function (id) { if (map[id]) { out.push(map[id]); delete map[id]; } });
        Object.keys(map).map(function (k) { return map[k]; })
            .sort(function (a, b) { return a.name.localeCompare(b.name); })
            .forEach(function (d) { out.push(d); });
        order = out.map(function (d) { return d.id; });
        try { localStorage.setItem('boerse_beamer_order', JSON.stringify(order)); } catch (e) {}
        return out;
    }

    function sichtbare() {
        var sorted = sortiere();
        if (slideshow) return [sorted[slideIdx % Math.max(1, sorted.length)]];
        if (layout === 'L') return sorted.slice(0, 9);
        var n = layout === '1' ? 1 : layout === '2' ? 2 : layout === '8' ? 8 : 4;
        return sorted.slice(0, n);
    }

    function baueListe() {
        var tile = document.createElement('div');
        tile.className = 'tile listen-tile';
        var kopf = document.createElement('div');
        kopf.className = 'kopf';
        var titel = document.createElement('span');
        titel.className = 'titel';
        titel.textContent = 'Alle Getränke';
        kopf.appendChild(titel);
        var liste = document.createElement('div');
        liste.className = 'liste';
        tile.appendChild(kopf); tile.appendChild(liste);
        tile._liste = liste; tile._ltitel = titel;
        return tile;
    }

    function updateListe() {
        if (!listeTile) listeTile = baueListe();
        listeTile._ltitel.style.fontSize = px(D.px_titel, fFaktor(listeTile.clientHeight)) + 'px';
        var fs = px(Math.min(D.px_titel, 18), fFaktor(listeTile.clientHeight));
        var fsPreis = px(D.px_preis, fFaktor(listeTile.clientHeight) * 0.85);
        var fsPct = px(D.px_prozent, fFaktor(listeTile.clientHeight) * 0.8);
        var vorhanden = {};
        var rows = listeTile._liste.querySelectorAll('.zeile');
        var byId = {};
        rows.forEach(function (z) { byId[z.dataset.id] = z; });
        sortiere().forEach(function (d) {
            vorhanden[d.id] = true;
            var z = byId[d.id];
            if (!z) {
                z = document.createElement('div');
                z.className = 'zeile';
                z.dataset.id = d.id;
                var ln = document.createElement('span'); ln.className = 'lname';
                var lp = document.createElement('span'); lp.className = 'lpreis';
                var lc = document.createElement('span'); lc.className = 'lpct flat';
                z.appendChild(ln); z.appendChild(lp); z.appendChild(lc);
                z._ln = ln; z._lp = lp; z._lc = lc;
                listeTile._liste.appendChild(z);
            }
            z._ln.textContent = d.name;
            z._ln.style.fontSize = fs + 'px';
            z._lp.textContent = fmt(d.kurs);
            z._lp.style.fontSize = fsPreis + 'px';
            var p = d.start_kurs ? (d.anim - d.start_kurs) / d.start_kurs * 100 : 0;
            z._lc.textContent = fmtPct(p);
            z._lc.className = 'lpct ' + (p > 0.05 ? 'up' : (p < -0.05 ? 'down' : 'flat'));
            z._lc.style.fontSize = fsPct + 'px';
            if (D && D.flash_sek > 0 && letzteAnim[d.id] !== undefined && Math.abs(d.anim - letzteAnim[d.id]) >= 0.005) {
                z._lp.classList.remove('flash-up', 'flash-down');
                void z._lp.offsetWidth;
                z._lp.classList.add(d.anim > letzteAnim[d.id] ? 'flash-up' : 'flash-down');
                z._lp.style.setProperty('--flash', D.flash_sek + 's');
            }
        });
    }

    function baueTile(d) {
        var tile = document.createElement('div');
        tile.className = 'tile';
        tile.draggable = true;
        tile.dataset.id = d.id;
        var kopf = document.createElement('div');
        kopf.className = 'kopf';
        var titel = document.createElement('span');
        titel.className = 'titel';
        var preis = document.createElement('span');
        preis.className = 'preis';
        var pct = document.createElement('span');
        pct.className = 'pct flat';
        var delta = document.createElement('span');
        delta.className = 'delta flat';
        kopf.appendChild(titel); kopf.appendChild(preis); kopf.appendChild(pct); kopf.appendChild(delta);
        var canvas = document.createElement('canvas');
        var bCrash = document.createElement('div');
        bCrash.className = 'banner crash';
        bCrash.textContent = '💥 CRASH';
        var bWarn = document.createElement('div');
        bWarn.className = 'banner warn';
        bWarn.textContent = '⚠️ überhitzt';
        tile.appendChild(kopf); tile.appendChild(canvas); tile.appendChild(bCrash); tile.appendChild(bWarn);
        tile._titel = titel; tile._preis = preis; tile._pct = pct; tile._delta = delta; tile._canvas = canvas;

        tile.addEventListener('dragstart', function (e) {
            e.dataTransfer.setData('text/plain', String(d.id));
        });
        tile.addEventListener('dragover', function (e) { e.preventDefault(); tile.classList.add('dragover'); });
        tile.addEventListener('dragleave', function () { tile.classList.remove('dragover'); });
        tile.addEventListener('drop', function (e) {
            e.preventDefault();
            tile.classList.remove('dragover');
            var von = parseInt(e.dataTransfer.getData('text/plain'), 10);
            var nach = d.id;
            if (!von || von === nach) return;
            var i1 = order.indexOf(von), i2 = order.indexOf(nach);
            if (i1 < 0 || i2 < 0) return;
            order[i1] = nach; order[i2] = von;
            try { localStorage.setItem('boerse_beamer_order', JSON.stringify(order)); } catch (err) {}
            render();
        });
        grid.appendChild(tile);
        return tile;
    }

    function setDelta(tile, d) {
        var el = tile._delta;
        var cls = 'delta ';
        if (d.diff > 0.004) { cls += 'up'; el.textContent = '▲ +' + fmt(d.diff); }
        else if (d.diff < -0.004) { cls += 'down'; el.textContent = '▼ ' + fmt(d.diff); }
        else { cls += 'flat'; el.textContent = '● ±0,00'; }

        var pct = tile._pct;
        var pcls = 'pct ';
        if (D && D.prozent && d.start_kurs) {
            var p = (d.anim - d.start_kurs) / d.start_kurs * 100;
            if (p > 0.05) { pcls += 'up'; pct.textContent = fmtPct(p); }
            else if (p < -0.05) { pcls += 'down'; pct.textContent = fmtPct(p); }
            else { pcls += 'flat'; pct.textContent = fmtPct(0); }
            pct.style.display = '';
        } else {
            pcls += 'flat';
            pct.style.display = 'none';
        }
        pct.className = pcls;
        pct.style.fontSize = px(D.px_prozent, fFaktor(tile.clientHeight)) + 'px';

        var flashMs = (D && D.flash_sek ? D.flash_sek : 5) * 1000;
        var alt = letzteAnim[d.id];
        if (alt !== undefined && D && D.flash_sek > 0 && Math.abs(d.anim - alt) >= 0.005) {
            var flashCls = d.anim > alt ? 'flash-up' : 'flash-down';
            el.classList.remove('flash-up', 'flash-down');
            void el.offsetWidth;
            el.classList.add(flashCls);
            el.style.setProperty('--flash', D.flash_sek + 's');
            var preisEl = tile._preis;
            preisEl.classList.remove('flash-up', 'flash-down');
            void preisEl.offsetWidth;
            preisEl.classList.add(flashCls);
            preisEl.style.setProperty('--flash', D.flash_sek + 's');
            setTimeout(function () {
                el.classList.remove('flash-up', 'flash-down');
                preisEl.classList.remove('flash-up', 'flash-down');
            }, flashMs + 60);
        }
        letzteAnim[d.id] = d.anim;
        el.className = cls;
        el.style.fontSize = px(D.px_delta, fFaktor(tile.clientHeight)) + 'px';
    }

    function px(v, f) { return Math.max(7, Math.round(v * f)); }
    function fFaktor(h) { return Math.min(2, Math.max(0.5, h / 500)); }

    function rasterStep(span) {
        var steps = [0.1, 0.2, 0.5, 1, 2, 5, 10];
        for (var i = 0; i < steps.length; i++) {
            if (span / steps[i] <= 7) return steps[i];
        }
        return 10;
    }

    function zeichne(d, tile) {
        var canvas = tile._canvas;
        var cw = canvas.clientWidth, ch = canvas.clientHeight;
        if (cw < 40 || ch < 40) return;
        var dpr = window.devicePixelRatio || 1;
        if (canvas.width !== Math.round(cw * dpr) || canvas.height !== Math.round(ch * dpr)) {
            canvas.width = Math.round(cw * dpr);
            canvas.height = Math.round(ch * dpr);
        }
        var ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, cw, ch);
        var kerzen = d.kerzen || [];
        if (kerzen.length < 2) {
            ctx.fillStyle = D.achsenfarbe;
            ctx.font = '600 ' + px(D.px_y, fFaktor(ch)) + 'px sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText('Sammle Kurse …', cw / 2, ch / 2);
            return;
        }
        var f = fFaktor(ch);
        var badgeW = D.badge ? px(D.px_badge, f) * 2.2 : px(14, f);
        var padL = px(D.px_y, f) * 5.4 + 10;
        var padR = badgeW + 10;
        var padT = px(D.px_badge, f) * 0.6 + 8;
        var padB = px(D.px_x, f) * 1.9;
        var plotW = cw - padL - padR, plotH = ch - padT - padB;
        if (plotW < 30 || plotH < 30) return;

        var fenster = (window._fenster || 30);
        var minStart = kerzen[kerzen.length - 1].t;
        var t0 = minStart - (fenster - 1) * 60;
        var t1 = minStart + 60;

        var lo = Infinity, hi = -Infinity;
        kerzen.forEach(function (k) { lo = Math.min(lo, k.l); hi = Math.max(hi, k.h); });
        lo = Math.min(lo, d.kurs, d.anim);
        hi = Math.max(hi, d.kurs, d.anim, d.basis);
        var padY = (hi - lo) * 0.1 || 0.2;
        lo = Math.max(0, lo - padY);
        hi = hi + padY;
        var step = rasterStep(hi - lo);
        function yW(v) { return padT + (hi - v) / (hi - lo) * plotH; }
        function xT(t) { return padL + (t - t0) / (t1 - t0) * plotW; }

        ctx.font = '600 ' + px(D.px_y, f) + 'px sans-serif';
        ctx.textAlign = 'right';
        ctx.textBaseline = 'middle';
        for (var v = Math.ceil(lo / step) * step; v <= hi; v += step) {
            var yy = yW(v);
            ctx.strokeStyle = hexA(D.achsenfarbe, 0.18);
            ctx.lineWidth = 1;
            ctx.beginPath(); ctx.moveTo(padL, yy); ctx.lineTo(cw - padR, yy); ctx.stroke();
            ctx.fillStyle = D.achsenfarbe;
            ctx.fillText(fmt(v), padL - 8, yy);
        }

        var minLabel = D.label_min === 'auto'
            ? (fenster <= 15 ? 1 : 5)
            : parseInt(D.label_min, 10);
        var stepT = minLabel * 60;
        ctx.font = '600 ' + px(D.px_x, f) + 'px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'top';
        for (var tt = Math.ceil(t0 / stepT) * stepT; tt <= t1; tt += stepT) {
            var xx = xT(tt);
            ctx.strokeStyle = hexA(D.achsenfarbe, 0.12);
            ctx.beginPath(); ctx.moveTo(xx, padT); ctx.lineTo(xx, ch - padB); ctx.stroke();
            ctx.fillStyle = D.achsenfarbe;
            ctx.fillText(uhr(tt), xx, ch - padB + 6);
        }

        var yB = yW(d.basis);
        ctx.strokeStyle = hexA(D.achsenfarbe, 0.55);
        ctx.setLineDash([6, 5]);
        ctx.lineWidth = 1.2;
        ctx.beginPath(); ctx.moveTo(padL, yB); ctx.lineTo(cw - padR, yB); ctx.stroke();
        ctx.setLineDash([]);

        var tipX = xT(minStart + 60), tipY = yW(d.anim);

        if (D.chart_typ === 'kerzen') {
            var bw = Math.max(3, plotW / kerzen.length * 0.62);
            kerzen.forEach(function (k) {
                var xc = xT(k.t + 30);
                var istLive = k.t === minStart;
                var c = istLive ? d.anim : k.c;
                var farbe = c >= k.o ? '#4caf50' : '#e53935';
                ctx.strokeStyle = farbe;
                ctx.lineWidth = Math.max(1, bw * 0.14);
                if (k.e === 'CRASH') { ctx.shadowColor = '#ff1744'; ctx.shadowBlur = 12; }
                ctx.beginPath(); ctx.moveTo(xc, yW(k.h)); ctx.lineTo(xc, yW(k.l)); ctx.stroke();
                ctx.shadowBlur = 0;
                var yO = yW(k.o), yC = yW(c);
                ctx.fillStyle = farbe;
                ctx.fillRect(xc - bw / 2, Math.min(yO, yC), bw, Math.max(2, Math.abs(yC - yO)));
            });
        } else {
            ctx.strokeStyle = D.textfarbe;
            ctx.lineWidth = 2.5;
            ctx.lineJoin = 'round';
            ctx.beginPath();
            kerzen.forEach(function (k, i) {
                var xp = i === kerzen.length - 1 ? tipX : xT(k.t + 60);
                var yp = yW(i === kerzen.length - 1 ? d.anim : k.c);
                if (i === 0) ctx.moveTo(xp, yp);
                else ctx.lineTo(xp, yp);
            });
            ctx.stroke();
            ctx.lineTo(tipX, ch - padB);
            ctx.lineTo(xT(kerzen[0].t), ch - padB);
            ctx.closePath();
            var grad = ctx.createLinearGradient(0, padT, 0, ch - padB);
            grad.addColorStop(0, hexA(D.textfarbe, 0.14));
            grad.addColorStop(1, hexA(D.textfarbe, 0));
            ctx.fillStyle = grad;
            ctx.fill();

            kerzen.forEach(function (k, i) {
                if (k.e !== 'CRASH' && k.e !== 'ERHOLUNG') return;
                var xp = i === kerzen.length - 1 ? tipX : xT(k.t + 60);
                var yp = yW(i === kerzen.length - 1 ? d.anim : k.c);
                if (k.e === 'CRASH') {
                    ctx.strokeStyle = hexA('#e53935', 0.6);
                    ctx.setLineDash([4, 4]);
                    ctx.lineWidth = 1.5;
                    ctx.beginPath(); ctx.moveTo(xp, padT); ctx.lineTo(xp, ch - padB); ctx.stroke();
                    ctx.setLineDash([]);
                    ctx.fillStyle = '#ff1744';
                    ctx.beginPath(); ctx.arc(xp, yp, 5, 0, 2 * Math.PI); ctx.fill();
                } else {
                    ctx.fillStyle = '#4caf50';
                    ctx.beginPath(); ctx.arc(xp, yp, 4, 0, 2 * Math.PI); ctx.fill();
                }
            });
        }

        if (D.badge) {
            var txt = fmt(d.kurs);
            var fs = px(D.px_badge, f);
            ctx.font = '700 ' + fs + 'px sans-serif';
            var tw = ctx.measureText(txt).width + 14;
            var th = fs + 8;
            var bx2 = Math.min(cw - tw - 2, Math.max(padL, tipX - 4));
            var by2 = Math.min(ch - th - 2, Math.max(2, tipY - th / 2));
            ctx.save();
            ctx.globalAlpha = Math.max(0.1, Math.min(1, (D.badge_alpha === undefined ? 100 : D.badge_alpha) / 100));
            var bg = d.diff > 0.004 ? '#2e7d32' : (d.diff < -0.004 ? '#c62828' : '#455a64');
            var r = th / 2;
            ctx.beginPath();
            ctx.moveTo(bx2 + r, by2);
            ctx.arcTo(bx2 + tw, by2, bx2 + tw, by2 + th, r);
            ctx.arcTo(bx2 + tw, by2 + th, bx2, by2 + th, r);
            ctx.arcTo(bx2, by2 + th, bx2, by2, r);
            ctx.arcTo(bx2, by2, bx2 + tw, by2, r);
            ctx.closePath();
            ctx.fillStyle = bg;
            ctx.fill();
            ctx.fillStyle = '#fff';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(txt, bx2 + tw / 2, by2 + th / 2 + 1);
            ctx.restore();
        }
    }

    function render() {
        var sichtbar = sichtbare();
        var ids = {};
        sichtbar.forEach(function (d) { ids[d.id] = true; });
        grid.className = slideshow ? 'l1' : 'l' + layout;
        if (layout === 'L' && !slideshow) {
            if (!listeTile) listeTile = baueListe();
            grid.appendChild(listeTile);
            listeTile.classList.remove('versteckt');
            updateListe();
        } else if (listeTile) {
            listeTile.classList.add('versteckt');
        }
        sichtbar.forEach(function (d) { grid.appendChild(tiles[d.id] || (tiles[d.id] = baueTile(d))); });
        drinks.forEach(function (d) {
            var tile = tiles[d.id];
            if (!tile) tile = tiles[d.id] = baueTile(d);
            var aktiv = !!ids[d.id];
            tile.classList.toggle('versteckt', !aktiv);
            if (!aktiv) return;
            tile.classList.toggle('crash', !!d.crash_aktiv);
            tile.classList.toggle('warn', !!d.ueberhitzt);
            tile.style.setProperty('--str', Math.round((D ? D.abstrahl_px : 60) * fFaktor(tile.clientHeight)) + 'px');
            tile._titel.textContent = d.name;
            tile._titel.style.fontSize = px(D.px_titel, fFaktor(tile.clientHeight)) + 'px';
            tile._preis.textContent = fmt(d.kurs);
            tile._preis.style.fontSize = px(D.px_preis, fFaktor(tile.clientHeight)) + 'px';
            setDelta(tile, d);
            zeichne(d, tile);
        });
        leer.hidden = drinks.length > 0;
        btnSlide.classList.toggle('aktiv', slideshow);
    }

    function poll() {
        fetch('api_boerse_beamer.php', { cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.ok) return;
                D = j.design;
                window._fenster = j.fenster || 30;
                document.documentElement.style.setProperty('--textfarbe', D.textfarbe);
                document.getElementById('haupttitel').textContent = D.titel;
                document.title = D.titel;
                drinks = j.drinks;
                render();
            })
            .catch(function () {});
    }

    function setLayout(l) {
        layout = String(l);
        slideshow = false;
        try {
            localStorage.setItem('boerse_beamer_layout', layout);
            localStorage.setItem('boerse_beamer_slide', '0');
        } catch (e) {}
        aktualisiereButtons();
        render();
    }
    function aktualisiereButtons() {
        document.querySelectorAll('[data-lay]').forEach(function (b) {
            b.classList.toggle('aktiv', !slideshow && b.dataset.lay === layout);
        });
    }
    document.querySelectorAll('[data-lay]').forEach(function (b) {
        b.addEventListener('click', function () { setLayout(b.dataset.lay); });
    });
    btnSlide.addEventListener('click', function () {
        slideshow = !slideshow;
        try { localStorage.setItem('boerse_beamer_slide', slideshow ? '1' : '0'); } catch (e) {}
        aktualisiereButtons();
        render();
    });
    document.getElementById('btn-full').addEventListener('click', function () {
        if (document.fullscreenElement) document.exitFullscreen();
        else document.documentElement.requestFullscreen();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === '1' || e.key === '2' || e.key === '4' || e.key === '8' || e.key === 'l' || e.key === 'L') setLayout(e.key.toLowerCase() === 'l' ? 'L' : e.key);
        else if (e.key === 's' || e.key === 'S') btnSlide.click();
        else if (e.key === 'f' || e.key === 'F') document.getElementById('btn-full').click();
    });
    setInterval(function () {
        var d = new Date();
        document.getElementById('uhrzeit').textContent =
            ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2) + ':' + ('0' + d.getSeconds()).slice(-2);
    }, 1000);
    setInterval(function () {
        if (slideshow) { slideIdx++; render(); }
    }, 10000);
    setInterval(poll, 10000);
    window.addEventListener('resize', render);
    aktualisiereButtons();
    poll();
})();
</script>
</body>
</html>
