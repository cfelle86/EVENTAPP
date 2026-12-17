/* Gluecksrad: 37 Segmente, Ballphysik mit Schwerkraft, Elastizitaet und Stegen */
(function () {
    'use strict';
    var canvas = document.getElementById('rad-canvas');
    var $ = function (id) { return document.getElementById(id); };
    var ladeHinweis = $('rad-ladehinweis');
    if (ladeHinweis) ladeHinweis.hidden = true;
    if (!canvas) {
        if (ladeHinweis) {
            ladeHinweis.hidden = false;
            ladeHinweis.innerHTML = '⚠️ Rad-Fläche (Canvas) nicht gefunden – die gaesteliste.php auf dem Server ist eine ältere Version. Bitte neu hochladen und Strg+F5 drücken.';
        }
        return;
    }
    var ctx = canvas.getContext('2d');
    if (!ctx) {
        if (ladeHinweis) {
            ladeHinweis.hidden = false;
            ladeHinweis.innerHTML = '⚠️ Canvas wird vom Browser nicht unterstützt.';
        }
        return;
    }

    var SEG_COUNT = 37;
    var SECTOR = (2 * Math.PI) / SEG_COUNT;
    var twoPi = 2 * Math.PI;

    var cw = canvas.width, chh = canvas.height;
    var cx = cw / 2, cy = chh / 2;
    var R0 = Math.min(cw, chh) * 0.45;
    var R = R0;
    var rInner = 0.40 * R;
    var rPeg = 0.93 * R;
    var pegRadius = 0.018 * R;
    var BOGEN_LAENGE = twoPi * 0.90 * R / SEG_COUNT;
    var BALL_STANDARD = BOGEN_LAENGE / 2;
    function gravitation() {
        var g = parseFloat(window.RAD_GRAV);
        if (window.RAD_TEST && window.RAD_GRAV_LIVE) g = parseFloat(window.RAD_GRAV_LIVE);
        if (isNaN(g) || g <= 0) g = 4.2;
        return Math.min(20, Math.max(1, g)) * R;
    }
    function startWiderstand() {
        var s = parseFloat(window.RAD_START_W);
        if (window.RAD_TEST && window.RAD_START_W_LIVE) s = parseFloat(window.RAD_START_W_LIVE);
        if (isNaN(s) || s <= 0) s = 1;
        return Math.min(5, Math.max(0.2, s));
    }

    function helleFarbe(hex, f) {
        var n = parseInt(String(hex).slice(1), 16);
        if (isNaN(n)) return hex;
        var r = (n >> 16) & 255, g = (n >> 8) & 255, b = n & 255;
        r = Math.round(r + (255 - r) * f);
        g = Math.round(g + (255 - g) * f);
        b = Math.round(b + (255 - b) * f);
        return 'rgb(' + r + ',' + g + ',' + b + ')';
    }
    var SEG_STANDARD = [];
    for (var si = 0; si < 37; si++) { SEG_STANDARD.push(['', 'g', 0, 'niete']); }
    [1, 7, 22].forEach(function (gi) { SEG_STANDARD[gi] = ['Gewonnen', 'b', 0, 'gaesteliste']; });
    [9, 30].forEach(function (ji) { SEG_STANDARD[ji] = ['Joker', 'r', 0, 'joker']; });
    var SEG_DATEN = (function () {
        var lst = window.RAD_SEGMENTE;
        if (!lst || !lst.length) return SEG_STANDARD;
        var out = [];
        for (var i = 0; i < 37; i++) {
            var e = lst[i] || {};
            var y = (e.y === 'gaesteliste' || e.y === 'joker') ? e.y : (/^c\d+$/.test(e.y || '') ? 'sonstig' : 'niete');
            var farbe = (e.c && /^#[0-9a-fA-F]{6}$/.test(e.c)) ? e.c
                : (y === 'gaesteliste' ? 'b' : y === 'joker' ? 'r' : 'g');
            var s = parseFloat(e.s);
            out.push([String(e.t || ''), farbe, isNaN(s) ? 0 : Math.max(0, Math.min(28, s)), y]);
        }
        return out;
    })();
    function segStil(i) {
        var farbe = SEG_DATEN[i][1];
        if (farbe === 'b') return { bg: '#1976D2', fg: '#FFFFFF', hell: '#64B5F6' };
        if (farbe === 'r') return { bg: '#E53935', fg: '#FFFFFF', hell: '#FF8A80' };
        var bg = farbe === 'g' ? (window.RAD_GRUNDFARBE || '#888888') : farbe;
        if (!/^#[0-9a-fA-F]{6}$/.test(bg)) bg = '#888888';
        var n = parseInt(bg.slice(1), 16);
        var lum = 0.299 * ((n >> 16) & 255) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255);
        return { bg: bg, fg: lum > 150 ? '#22262f' : '#FFFFFF', hell: helleFarbe(bg, 0.45) };
    }

    function radiusSkalierung() {
        var s = parseFloat(window.RAD_RADIUS);
        if (window.RAD_TEST && window.RAD_RADIUS_LIVE) s = parseFloat(window.RAD_RADIUS_LIVE);
        if (isNaN(s) || s < 0) s = 0;
        return Math.min(20, Math.max(0, s)) / 100;
    }
    function innerKreis() {
        var s = parseFloat(window.RAD_INNER);
        if (window.RAD_TEST && window.RAD_INNER_LIVE) s = parseFloat(window.RAD_INNER_LIVE);
        if (isNaN(s) || s <= 0) s = 40;
        return Math.min(40, Math.max(10, s)) / 100;
    }
    function innerSpitze() {
        var s = parseFloat(window.RAD_INNER_SPITZE);
        if (window.RAD_TEST && window.RAD_INNER_SPITZE_LIVE) s = parseFloat(window.RAD_INNER_SPITZE_LIVE);
        if (isNaN(s) || s < 0) s = 0;
        return Math.min(10, Math.max(0, s)) / 100;
    }
    function innerSpeiche() {
        var s = parseFloat(window.RAD_INNER_SPEICHE);
        if (window.RAD_TEST && window.RAD_INNER_SPEICHE_LIVE) s = parseFloat(window.RAD_INNER_SPEICHE_LIVE);
        if (isNaN(s) || s < 0) s = 0;
        return Math.min(10, Math.max(0, s)) / 100;
    }
    function muldenHalt() {
        var s = parseFloat(window.RAD_HALT);
        if (window.RAD_TEST && window.RAD_HALT_LIVE) s = parseFloat(window.RAD_HALT_LIVE);
        if (isNaN(s)) s = 0;
        return Math.min(100, Math.max(-100, s));
    }
    function kranzGroesse() {
        var s = parseFloat(window.RAD_KRANZ);
        if (window.RAD_TEST && window.RAD_KRANZ_LIVE) s = parseFloat(window.RAD_KRANZ_LIVE);
        if (isNaN(s) || s < 0) s = 100;
        return Math.min(100, Math.max(0, s)) / 100;
    }
    function randSpitze() {
        var s = parseFloat(window.RAD_RAND_SPITZE);
        if (window.RAD_TEST && window.RAD_RAND_SPITZE_LIVE) s = parseFloat(window.RAD_RAND_SPITZE_LIVE);
        if (isNaN(s) || s < 0) s = 0;
        return Math.min(10, Math.max(0, s)) / 100;
    }
    var BALL_SCALE = Math.min(2, Math.max(1, parseFloat(window.RAD_BALL || '1.8') || 1.8));
    var ballRadius = BALL_STANDARD * BALL_SCALE;
    var trackR = rPeg - ballRadius - pegRadius;
    var prAktiv = pegRadius, kranzAn = true, spitzeRand = 0, speicheIn = 0, spitzeIn = 0;
    var bandEnd = rInner + 0.8 * (R - rInner);
    function frischeBallGroesse() {
        var skal = radiusSkalierung();
        var basis = Math.ceil(R0 * (1 + skal) * 2 + 8);
        var personW = (window.RAD_PERSON !== false) ? Math.ceil(basis * 0.48) : 0;
        var noetig = basis + personW;
        if (cw !== noetig || chh !== basis) {
            var ocx = cx, ocy = cy;
            canvas.width = noetig; canvas.height = basis;
            radCanvas.width = noetig; radCanvas.height = basis;
            cw = noetig; chh = basis;
            cx = basis / 2; cy = basis / 2;
            if (isFinite(bx) && isFinite(by)) { bx += cx - ocx; by += cy - ocy; }
            radGebautSkal = null;
        }
        R = R0 * (1 + skal);
        pegRadius = 0.018 * R;
        rPeg = R - pegRadius;
        BOGEN_LAENGE = twoPi * 0.90 * R / SEG_COUNT;
        BALL_STANDARD = BOGEN_LAENGE / 2;
        var s = BALL_SCALE;
        if (window.RAD_TEST && window.RAD_BALL_LIVE) {
            s = Math.min(2, Math.max(1, parseFloat(window.RAD_BALL_LIVE) || BALL_SCALE));
        }
        ballRadius = BALL_STANDARD * s;
        prAktiv = pegRadius * kranzGroesse();
        kranzAn = prAktiv > 0.5;
        spitzeRand = Math.min(randSpitze() * R, 0.40 * R);
        var wandR = Infinity;
        if (kranzAn) wandR = rPeg - prAktiv;
        if (spitzeRand > 1) wandR = Math.min(wandR, R - pegRadius - spitzeRand);
        trackR = isFinite(wandR) ? (wandR - ballRadius) : (R - ballRadius);
        rInner = Math.min(Math.max(innerKreis() * R, 0.05 * R), trackR - ballRadius - 0.02 * R);
        bandEnd = rInner + 0.8 * (R - rInner);
        var kanal = Math.max(10, trackR - rInner - ballRadius);
        speicheIn = Math.min(innerSpeiche() * R, kanal * 0.55);
        spitzeIn = Math.max(0, Math.min(innerSpitze() * R, kanal * 0.55 - speicheIn));
        mitteFont = '600 ' + Math.round(R * 0.07) + 'px sans-serif';
    }
    function auslaufWiderstand() {
        var a = parseFloat(window.RAD_AUSLAUF_W);
        if (window.RAD_TEST && window.RAD_AUSLAUF_W_LIVE) a = parseFloat(window.RAD_AUSLAUF_W_LIVE);
        if (isNaN(a) || a <= 0) a = 1;
        return Math.min(3, Math.max(0.05, a));
    }
    function elastizitaet() {
        var e = parseFloat(window.RAD_ELAST);
        var f = parseFloat(window.RAD_ELAST_FEIN);
        if (window.RAD_TEST && window.RAD_ELAST_LIVE) e = parseFloat(window.RAD_ELAST_LIVE);
        if (window.RAD_TEST && window.RAD_ELAST_FEIN_LIVE) f = parseFloat(window.RAD_ELAST_FEIN_LIVE);
        if (isNaN(e)) e = 0.55;
        if (isNaN(f)) f = 0;
        return Math.min(2, Math.max(0.2, e + f));
    }

    var cfg = { laufzeit: 1, sens: 1 };

    var wheelAngle = 0, wheelVel = 0;
    var bx = cx, by = cy + trackR;
    var vx = 0, vy = 0;
    var isSettled = false, pocketOffset = null;
    var isDragging = false;
    var startY = 0, lastY = 0, startTime = 0, lastTime = 0;
    var peakPullSpeed = 0, totalPullDist = 0;
    var preset = null;
    var laeuft = false;
    var grabIdx = -1, grabFreigabe = false, grabLosZeit = 0, grabVonWinkel = -0.26;
    var darf = !!window.RAD_DARF;
    var letzteTs = 0;

    /* ---- Sound (Web Audio, synthetisiert) ---- */
    var audioCtx = null, surr = null, klangO1 = null, klangO2 = null, klangG = null;
    var muted = (typeof localStorage !== 'undefined') && localStorage.getItem('rad_muted') === '1';
    var letzterKlang = 0;
    function audio() {
        if (audioCtx) {
            if (audioCtx.state === 'suspended') audioCtx.resume();
            return audioCtx;
        }
        var AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return null;
        audioCtx = new AC();
        var o1 = audioCtx.createOscillator(); o1.type = 'sawtooth';
        var o2 = audioCtx.createOscillator(); o2.type = 'sawtooth';
        var f = audioCtx.createBiquadFilter(); f.type = 'lowpass'; f.frequency.value = 900; f.Q.value = 4;
        var g = audioCtx.createGain(); g.gain.value = 0;
        o1.connect(f); o2.connect(f); f.connect(g); g.connect(audioCtx.destination);
        o1.start(); o2.start();
        surr = { o1: o1, o2: o2, f: f, g: g };
        klangO1 = audioCtx.createOscillator(); klangO1.type = 'triangle';
        klangO2 = audioCtx.createOscillator(); klangO2.type = 'square';
        klangG = audioCtx.createGain(); klangG.gain.value = 0;
        klangO1.connect(klangG); klangO2.connect(klangG); klangG.connect(audioCtx.destination);
        klangO1.start(); klangO2.start();
        return audioCtx;
    }
    function klang(freq, vol) {
        if (!audioCtx || muted || vol <= 0 || !klangG) return;
        var t = audioCtx.currentTime;
        klangO1.frequency.setValueAtTime(freq, t);
        klangO2.frequency.setValueAtTime(freq * 1.5, t);
        klangG.gain.cancelScheduledValues(t);
        klangG.gain.setValueAtTime(Math.min(0.18, vol), t);
        klangG.gain.exponentialRampToValueAtTime(0.0001, t + 0.07);
    }
    function schlag(freq, staerke) {
        var now = performance.now();
        if (now - letzterKlang < 45) return;
        letzterKlang = now;
        klang(freq, 0.04 + Math.abs(staerke) * 0.0009);
    }
    function surrUpdate() {
        if (!surr || !audioCtx) return;
        var speed = Math.abs(wheelVel);
        var t = audioCtx.currentTime;
        var ziel = (laeuft && !muted && speed > 0.02) ? Math.min(0.05, 0.008 + speed * 0.0025) : 0;
        var freq = 30 + speed * 26;
        surr.o1.frequency.setTargetAtTime(freq, t, 0.05);
        surr.o2.frequency.setTargetAtTime(freq * 1.007 + 1.2, t, 0.05);
        surr.f.frequency.setTargetAtTime(400 + speed * 90, t, 0.08);
        surr.g.gain.setTargetAtTime(ziel, t, 0.08);
    }

    var sliderL = $('rad-laufzeit'), sliderS = $('rad-sens');
    if (sliderL) {
        sliderL.addEventListener('input', function () {
            cfg.laufzeit = parseFloat(sliderL.value);
            var x = $('rad-laufzeit-wert');
            if (x) x.textContent = sliderL.value;
        });
        cfg.laufzeit = parseFloat(sliderL.value) || 1;
    }
    if (sliderS) {
        sliderS.addEventListener('input', function () {
            cfg.sens = parseFloat(sliderS.value);
            var x = $('rad-sens-wert');
            if (x) x.textContent = sliderS.value;
        });
        cfg.sens = parseFloat(sliderS.value);
        if (isNaN(cfg.sens)) cfg.sens = 1;
    }

    function api(action, data) {
        var body = new URLSearchParams();
        body.set('action', action);
        if (data) Object.keys(data).forEach(function (k) { body.set(k, data[k]); });
        return fetch('api_gaesteliste.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        }).then(function (r) { return r.json(); });
    }

    function pegs() {
        var list = [];
        var i, a;
        if (kranzAn) {
            for (i = 0; i < SEG_COUNT; i++) {
                a = i * SECTOR + wheelAngle;
                list.push({ x: cx + rPeg * Math.cos(a), y: cy + rPeg * Math.sin(a), r: prAktiv });
            }
        }
        if (spitzeIn > 1) {
            var rTip = rInner + speicheIn + spitzeIn * 0.5;
            var rT = Math.max(2, spitzeIn * 0.5);
            for (i = 0; i < SEG_COUNT; i++) {
                a = (i + 0.5) * SECTOR + wheelAngle;
                list.push({ x: cx + rTip * Math.cos(a), y: cy + rTip * Math.sin(a), r: rT });
            }
        }
        if (spitzeRand > 1) {
            var rA = R - (kranzAn ? pegRadius : 0) - spitzeRand * 0.5;
            var rR2 = Math.max(2, spitzeRand * 0.5);
            for (i = 0; i < SEG_COUNT; i++) {
                a = i * SECTOR + wheelAngle;
                list.push({ x: cx + rA * Math.cos(a), y: cy + rA * Math.sin(a), r: rR2 });
            }
        }
        return list;
    }

    var radCanvas = document.createElement('canvas');
    radCanvas.width = cw; radCanvas.height = chh;
    var rctx = radCanvas.getContext('2d');
    var mitteFont = '600 ' + Math.round(R * 0.07) + 'px sans-serif';
    var radGebautSkal = '';
    var labelFont = '';
    function baueRad() {
        labelFont = '700 ' + (Math.max(9, Math.round(R * 0.048)) + 4) + 'px sans-serif';
        rctx.clearRect(0, 0, cw, chh);
        rctx.save();
        rctx.translate(cx, cy);
        rctx.beginPath();
        rctx.arc(0, 0, R, 0, twoPi);
        rctx.arc(0, 0, bandEnd, 0, twoPi, true);
        rctx.fillStyle = '#888888';
        rctx.fill();
        rctx.strokeStyle = '#FFFFFF';
        rctx.lineWidth = 2.5;
        for (var i = 0; i < SEG_COUNT; i++) {
            var a0 = i * SECTOR, a1 = a0 + SECTOR;
            rctx.beginPath();
            rctx.arc(0, 0, bandEnd, a0, a1);
            rctx.arc(0, 0, rInner, a1, a0, true);
            rctx.closePath();
            rctx.fillStyle = segStil(i).bg;
            rctx.fill();
            rctx.beginPath();
            rctx.moveTo(rInner * Math.cos(a0), rInner * Math.sin(a0));
            rctx.lineTo(bandEnd * Math.cos(a0), bandEnd * Math.sin(a0));
            rctx.stroke();
        }
        var labelPx = Math.max(9, Math.round(R * 0.048)) + 4;
        rctx.textAlign = 'center';
        rctx.textBaseline = 'middle';
        for (var j = 0; j < SEG_COUNT; j++) {
            var txtJ = SEG_DATEN[j][0];
            if (!txtJ) continue;
            var szJ = SEG_DATEN[j][2];
            rctx.font = '700 ' + (szJ > 0 ? Math.max(7, Math.round(szJ * R / 252)) : labelPx) + 'px sans-serif';
            rctx.save();
            rctx.rotate(j * SECTOR + SECTOR / 2);
            rctx.fillStyle = segStil(j).fg;
            rctx.fillText(txtJ, (rInner + bandEnd) / 2, 0);
            rctx.restore();
        }
        if (kranzAn) {
            rctx.fillStyle = '#22262f';
            rctx.strokeStyle = '#ffffff';
            rctx.lineWidth = 1;
            for (var p = 0; p < SEG_COUNT; p++) {
                var pa = p * SECTOR;
                rctx.beginPath();
                rctx.arc(rPeg * Math.cos(pa), rPeg * Math.sin(pa), prAktiv, 0, twoPi);
                rctx.fill();
                rctx.stroke();
            }
        }
        rctx.fillStyle = '#E53935';
        function spitzeDreieck(rBasis, rSpitze, wa, breite) {
            var bx3 = rBasis * Math.cos(wa), by3 = rBasis * Math.sin(wa);
            var tx3 = rSpitze * Math.cos(wa), ty3 = rSpitze * Math.sin(wa);
            var hx = -Math.sin(wa) * breite, hy = Math.cos(wa) * breite;
            rctx.beginPath();
            rctx.moveTo(bx3 - hx, by3 - hy);
            rctx.lineTo(bx3 + hx, by3 + hy);
            rctx.lineTo(tx3, ty3);
            rctx.closePath();
            rctx.fill();
        }
        if (speicheIn > 1) {
            rctx.strokeStyle = '#E53935';
            rctx.lineWidth = Math.max(2, 0.006 * R);
            rctx.lineCap = 'round';
            for (var q = 0; q < SEG_COUNT; q++) {
                var qa = (q + 0.5) * SECTOR;
                rctx.beginPath();
                rctx.moveTo(rInner * Math.cos(qa), rInner * Math.sin(qa));
                rctx.lineTo((rInner + speicheIn) * Math.cos(qa), (rInner + speicheIn) * Math.sin(qa));
                rctx.stroke();
            }
        }
        if (spitzeIn > 1) {
            var bw1 = Math.max(3, 0.008 * R);
            for (var q2 = 0; q2 < SEG_COUNT; q2++) spitzeDreieck(rInner + speicheIn, rInner + speicheIn + spitzeIn, (q2 + 0.5) * SECTOR, bw1);
        }
        if (spitzeRand > 1) {
            var bw2 = Math.max(3, 0.008 * R);
            for (var q3 = 0; q3 < SEG_COUNT; q3++) spitzeDreieck(R - (kranzAn ? pegRadius : 0), R - (kranzAn ? pegRadius : 0) - spitzeRand, q3 * SECTOR, bw2);
        }
        rctx.restore();
        radGebautSkal = radSignature();
    }
    function radSignature() {
        return radiusSkalierung() + '|' + innerKreis() + '|' + spitzeIn + '|' + speicheIn + '|' + prAktiv + '|' + spitzeRand;
    }
    baueRad();

    function grabWinkel() {
        if (grabIdx < 0) return -0.26;
        var w = ((grabIdx * SECTOR + wheelAngle) % twoPi + twoPi) % twoPi;
        if (w > Math.PI) w -= twoPi;
        return w;
    }
    function zeichnePerson() {
        if (window.RAD_PERSON === false) return;
        var g = window.RAD_GESCHLECHT === 'w' ? 'w' : (window.RAD_GESCHLECHT === 'd' ? 'd' : 'm');
        var handW = -0.26;
        if (isDragging && grabIdx >= 0 && !grabFreigabe) {
            handW = grabWinkel();
            if (handW > 1.05) {
                grabFreigabe = true;
                grabLosZeit = performance.now();
                grabVonWinkel = 1.05;
            }
        } else if (grabFreigabe) {
            var tf = Math.min(1, (performance.now() - grabLosZeit) / 450);
            tf = tf * (2 - tf);
            handW = grabVonWinkel + (-0.26 - grabVonWinkel) * tf;
            if (tf >= 1) { grabFreigabe = false; grabIdx = -1; }
        }
        var hx = cx + Math.cos(handW) * R * 0.985;
        var hy = cy + Math.sin(handW) * R * 0.985;
        var px0 = cx + R * 1.42;
        var headR = R * 0.115;
        var hcx = px0 - R * 0.02, hcy = cy;
        var sx = cx + R * 1.16, sy = cy + R * 0.14;
        var haut = g === 'w' ? '#eebd96' : (g === 'd' ? '#d9a97f' : '#e7b48c');
        var hautDunkel = g === 'w' ? '#d6a37c' : (g === 'd' ? '#c2956d' : '#cf9d74');
        var shirt = g === 'w' ? '#a83d74' : (g === 'd' ? '#7a5aa8' : '#3d6aa8');
        var shirtDunkel = g === 'w' ? '#8c315f' : (g === 'd' ? '#63488c' : '#315687');
        var haar = g === 'w' ? '#5a3a22' : (g === 'd' ? '#2f2a33' : '#3a2e26');
        ctx.save();
        ctx.shadowColor = 'rgba(0,0,0,.5)';
        ctx.shadowBlur = 12;
        var schulterY = hcy + headR * 1.9;
        var grT = ctx.createLinearGradient(px0 - R * 0.4, 0, px0 + R * 0.4, 0);
        grT.addColorStop(0, shirt);
        grT.addColorStop(1, shirtDunkel);
        ctx.beginPath();
        ctx.moveTo(px0 - R * 0.30, schulterY);
        ctx.quadraticCurveTo(px0 - R * 0.40, schulterY + R * 0.1, px0 - R * 0.38, schulterY + R * 0.35);
        ctx.lineTo(px0 - R * 0.40, chh);
        ctx.lineTo(px0 + R * 0.40, chh);
        ctx.lineTo(px0 + R * 0.38, schulterY + R * 0.35);
        ctx.quadraticCurveTo(px0 + R * 0.40, schulterY + R * 0.1, px0 + R * 0.30, schulterY);
        ctx.quadraticCurveTo(px0, schulterY - R * 0.12, px0 - R * 0.30, schulterY);
        ctx.closePath();
        ctx.fillStyle = grT;
        ctx.fill();
        ctx.shadowColor = 'transparent';
        ctx.fillStyle = hautDunkel;
        ctx.fillRect(hcx - R * 0.045, hcy + headR * 0.55, R * 0.09, schulterY - hcy - headR * 0.4);
        var grK = ctx.createRadialGradient(hcx - headR * 0.35, hcy - headR * 0.4, headR * 0.15, hcx, hcy, headR * 1.05);
        grK.addColorStop(0, '#f3cba6');
        grK.addColorStop(1, haut);
        ctx.beginPath();
        ctx.arc(hcx, hcy, headR, 0, twoPi);
        ctx.fillStyle = grK;
        ctx.fill();
        ctx.fillStyle = haar;
        ctx.beginPath();
        if (g === 'w') {
            ctx.arc(hcx, hcy - headR * 0.12, headR * 1.06, Math.PI * 0.86, Math.PI * 2.14);
            ctx.lineTo(hcx + headR * 0.95, hcy + headR * 2.1);
            ctx.lineTo(hcx - headR * 0.95, hcy + headR * 2.1);
            ctx.closePath();
        } else {
            ctx.arc(hcx, hcy - headR * 0.1, headR * 1.04, Math.PI * 0.92, Math.PI * 2.08);
            ctx.closePath();
        }
        ctx.fill();
        ctx.fillStyle = '#2a2320';
        ctx.beginPath(); ctx.arc(hcx - headR * 0.42, hcy - headR * 0.05, headR * 0.075, 0, twoPi); ctx.fill();
        ctx.beginPath(); ctx.arc(hcx + headR * 0.10, hcy - headR * 0.05, headR * 0.07, 0, twoPi); ctx.fill();
        ctx.strokeStyle = '#8a5f46';
        ctx.lineWidth = Math.max(1.5, headR * 0.09);
        ctx.beginPath(); ctx.arc(hcx - headR * 0.18, hcy + headR * 0.30, headR * 0.30, 0.25, Math.PI - 0.25); ctx.stroke();
        var L1 = R * 0.62, L2 = R * 0.58;
        var ddx = hx - sx, ddy = hy - sy;
        var dist0 = Math.hypot(ddx, ddy) || 0.0001;
        var maxD = (L1 + L2) * 0.999;
        if (dist0 > maxD) {
            hx = sx + ddx * maxD / dist0;
            hy = sy + ddy * maxD / dist0;
            ddx = hx - sx; ddy = hy - sy;
            dist0 = maxD;
        }
        var aI = (L1 * L1 - L2 * L2 + dist0 * dist0) / (2 * dist0);
        var hI = Math.sqrt(Math.max(0, L1 * L1 - aI * aI));
        var mxI = sx + ddx / dist0 * aI, myI = sy + ddy / dist0 * aI;
        var ex = mxI + ddy / dist0 * hI, ey = myI - ddx / dist0 * hI;
        ctx.lineCap = 'round';
        ctx.strokeStyle = shirtDunkel;
        ctx.lineWidth = R * 0.085;
        ctx.beginPath(); ctx.moveTo(sx, sy); ctx.lineTo(ex, ey); ctx.stroke();
        ctx.strokeStyle = haut;
        ctx.lineWidth = R * 0.062;
        ctx.beginPath(); ctx.moveTo(ex, ey); ctx.lineTo(hx, hy); ctx.stroke();
        ctx.beginPath();
        ctx.arc(hx, hy, R * 0.052, 0, twoPi);
        ctx.fillStyle = haut;
        ctx.fill();
        ctx.lineWidth = Math.max(1.5, R * 0.012);
        ctx.strokeStyle = hautDunkel;
        ctx.stroke();
        if (grabIdx >= 0 && !grabFreigabe && isDragging) {
            ctx.lineWidth = Math.max(1.2, R * 0.010);
            for (var fg2 = 0; fg2 < 3; fg2++) {
                var fw = handW - 0.18 + fg2 * 0.18;
                ctx.beginPath();
                ctx.moveTo(hx + Math.cos(fw) * R * 0.030, hy + Math.sin(fw) * R * 0.030);
                ctx.lineTo(hx + Math.cos(fw) * R * 0.062, hy + Math.sin(fw) * R * 0.062);
                ctx.stroke();
            }
        }
        ctx.restore();
    }
    function zeichne() {
        frischeBallGroesse();
        if (radGebautSkal !== radSignature()) baueRad();
        ctx.clearRect(0, 0, cw, chh);
        ctx.save();
        ctx.translate(cx, cy);
        ctx.rotate(wheelAngle);
        ctx.drawImage(radCanvas, -cx, -cy);
        ctx.restore();
        if (Math.abs(wheelVel) < 6 * twoPi && isFinite(bx) && isFinite(by)) {
            var ba = Math.atan2(by - cy, bx - cx);
            var relG = (((ba - wheelAngle) % twoPi) + twoPi) % twoPi;
            var segG = Math.floor(relG / SECTOR) % SEG_COUNT;
            var still = !laeuft && !isDragging && Math.abs(wheelVel) < 0.001;
            var leuchtet = still ? (Math.floor(performance.now() / 600) % 2 === 0) : true;
            if (leuchtet) {
                var fG = segStil(segG);
                ctx.save();
                ctx.translate(cx, cy);
                ctx.rotate(wheelAngle);
                ctx.beginPath();
                ctx.arc(0, 0, bandEnd, segG * SECTOR, (segG + 1) * SECTOR);
                ctx.arc(0, 0, rInner, (segG + 1) * SECTOR, segG * SECTOR, true);
                ctx.closePath();
                ctx.globalAlpha = 0.85;
                ctx.fillStyle = fG.hell;
                ctx.fill();
                ctx.globalAlpha = 1;
                ctx.rotate(segG * SECTOR + SECTOR / 2);
                ctx.fillStyle = fG.fg;
                var szG = SEG_DATEN[segG][2];
                ctx.font = '700 ' + (szG > 0 ? Math.max(7, Math.round(szG * R / 252)) : Math.max(9, Math.round(R * 0.048)) + 4) + 'px sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                var lt = SEG_DATEN[segG][0];
                if (lt) ctx.fillText(lt, (rInner + bandEnd) / 2, 0);
                ctx.restore();
            }
        }
        ctx.beginPath();
        ctx.arc(cx, cy, rInner, 0, twoPi);
        ctx.fillStyle = '#1b1f2a';
        ctx.fill();
        ctx.strokeStyle = '#0d0f15';
        ctx.lineWidth = 4;
        ctx.stroke();
        ctx.fillStyle = '#ffffff';
        ctx.font = mitteFont;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('🎡', cx, cy);
        ctx.save();
        ctx.shadowColor = 'rgba(0,0,0,.6)';
        ctx.shadowBlur = 8;
        ctx.shadowOffsetY = 3;
        var grad = ctx.createRadialGradient(bx - ballRadius * 0.3, by - ballRadius * 0.35, ballRadius * 0.1, bx, by, ballRadius);
        grad.addColorStop(0, '#ff8a80');
        grad.addColorStop(0.5, '#E53935');
        grad.addColorStop(1, '#b71c1c');
        ctx.beginPath();
        ctx.arc(bx, by, ballRadius, 0, twoPi);
        ctx.fillStyle = grad;
        ctx.fill();
        ctx.restore();
        ctx.beginPath();
        ctx.arc(bx - ballRadius * 0.3, by - ballRadius * 0.35, ballRadius * 0.25, 0, twoPi);
        ctx.fillStyle = 'rgba(255,255,255,.85)';
        ctx.fill();
        zeichnePerson();
    }

    function spannungZeigen() {
        var box = $('rad-spannung');
        var fuell = $('rad-spannung-fuellung');
        if (!box || !fuell) return;
        box.hidden = false;
        var distFactor = Math.min(1, totalPullDist / 300);
        var jerkFactor = Math.min(1, peakPullSpeed / 2.5);
        var grob = Math.max(distFactor, jerkFactor) * 100;
        fuell.style.width = Math.min(100, grob) + '%';
    }

    canvas.addEventListener('pointerdown', function (e) {
        if (!darf || laeuft) return;
        isDragging = true;
        grabIdx = -1; grabFreigabe = false;
        if (window.RAD_PERSON !== false) {
            var zielW = -0.26, besteD = 1e9;
            for (var gi = 0; gi < SEG_COUNT; gi++) {
                var wa4 = ((gi * SECTOR + wheelAngle) % twoPi + twoPi) % twoPi;
                var dW = Math.abs(Math.atan2(Math.sin(wa4 - zielW), Math.cos(wa4 - zielW)));
                if (dW < besteD) { besteD = dW; grabIdx = gi; }
            }
        }
        audio();
        startY = e.clientY;
        lastY = e.clientY;
        startTime = performance.now();
        lastTime = startTime;
        peakPullSpeed = 0;
        totalPullDist = 0;
        canvas.setPointerCapture(e.pointerId);
        if (window.RAD_TEST) {
            preset = null;
        } else {
            api('start').then(function (r) {
                if (r && r.ok) preset = (r.preset === null || r.preset === undefined) ? null : r.preset;
            }).catch(function () { preset = null; });
        }
        e.preventDefault();
    });

    canvas.addEventListener('pointermove', function (e) {
        if (!isDragging) return;
        var now = performance.now();
        var dtMove = Math.max(1, now - lastTime);
        var stepDy = e.clientY - lastY;
        var currentSpeed = Math.max(0, stepDy / dtMove);
        peakPullSpeed = Math.max(peakPullSpeed, currentSpeed);
        totalPullDist = Math.max(0, e.clientY - startY);
        lastY = e.clientY;
        lastTime = now;
        spannungZeigen();
        e.preventDefault();
    });

    canvas.addEventListener('pointerup', function (e) {
        if (!isDragging) return;
        isDragging = false;
        if (grabIdx >= 0 && !grabFreigabe) {
            grabFreigabe = true;
            grabLosZeit = performance.now();
            grabVonWinkel = grabWinkel();
            if (grabVonWinkel > 1.05) grabVonWinkel = 1.05;
        }
        var box = $('rad-spannung');
        if (box) box.hidden = true;
        var now = performance.now();
        var holdDuration = Math.min(2000, now - startTime);
        var distFactor = Math.min(1, Math.min(totalPullDist, 260) / 300);
        var jerkFactor = Math.min(1, Math.min(peakPullSpeed, 2.0) / 2.5);
        var holdFactor = Math.min(1, holdDuration / 800);
        var rawIntensity = (0.45 * distFactor) + (0.40 * jerkFactor) + (0.15 * holdFactor);
        var intensity = Math.max(0.15, Math.min(1.0, rawIntensity * cfg.sens));
        var wr0 = parseFloat(window.RAD_WIDERSTAND);
        if (isNaN(wr0) || wr0 <= 0) wr0 = 1;
        var startFaktor = Math.sqrt(cfg.laufzeit) / ((0.7 + 0.3 * wr0) * (0.55 + 0.45 * startWiderstand()));
        wheelVel = Math.min(7.5, (4 + intensity * 14) * startFaktor);
        var a0 = Math.random() * twoPi;
        var r0 = trackR;
        bx = cx + Math.cos(a0) * r0;
        by = cy + Math.sin(a0) * r0;
        var vt0 = -(5 + intensity * 11) * startFaktor * r0;
        vx = vt0 * (-Math.sin(a0));
        vy = vt0 * Math.cos(a0);
        isSettled = false;
        pocketOffset = null;
        laeuft = true;
        letzteTs = performance.now();
        e.preventDefault();
    });

    function ballSchritt(h, wr, pegList) {
        var E = elastizitaet();
        var ballDrag = 0.30 + 0.55 * wr;
        vy += gravitation() * h;
        var dF = Math.exp(-ballDrag * h);
        vx *= dF; vy *= dF;
        bx += vx * h; by += vy * h;
        var dx = bx - cx, dy = by - cy;
        var r = Math.hypot(dx, dy) || 0.0001;
        var ca = dx / r, sa = dy / r;
        if (r > R - ballRadius) {
            bx = cx + ca * (R - ballRadius);
            by = cy + sa * (R - ballRadius);
            var vn = vx * ca + vy * sa;
            if (vn > 0) {
                vx -= (1 + E) * vn * ca;
                vy -= (1 + E) * vn * sa;
                schlag(600, vn * 0.7);
            }
        }
        r = Math.hypot(bx - cx, by - cy) || 0.0001;
        if (r < rInner + ballRadius) {
            var ca2 = (bx - cx) / r, sa2 = (by - cy) / r;
            bx = cx + ca2 * (rInner + ballRadius);
            by = cy + sa2 * (rInner + ballRadius);
            var vn2 = vx * ca2 + vy * sa2;
            if (vn2 < 0) {
                vx -= (1 + E) * vn2 * ca2;
                vy -= (1 + E) * vn2 * sa2;
                var vn3 = vx * ca2 + vy * sa2;
                if (vn3 < 30) { vx += (30 - vn3) * ca2; vy += (30 - vn3) * sa2; }
                var jt = (Math.random() - 0.5) * 90;
                vx += -sa2 * jt; vy += ca2 * jt;
                schlag(950, Math.abs(vn2));
            }
        }
        for (var i = 0; i < pegList.length; i++) {
            var pdx = bx - pegList[i].x, pdy = by - pegList[i].y;
            var dist = Math.hypot(pdx, pdy);
            var minD = ballRadius + pegList[i].r;
            if (dist < minD && dist > 0.0001) {
                var nx = pdx / dist, ny = pdy / dist;
                bx = pegList[i].x + nx * minD;
                by = pegList[i].y + ny * minD;
                var vn4 = vx * nx + vy * ny;
                if (vn4 < 0) {
                    vx -= (1 + E) * vn4 * nx;
                    vy -= (1 + E) * vn4 * ny;
                }
                if (-vn4 > 60) {
                    var vj = (Math.random() - 0.5) * 100;
                    vx += -ny * vj; vy += nx * vj;
                    schlag(600, Math.abs(vn4));
                }
                break;
            }
        }
        if (speicheIn > 1) {
            for (var j2 = 0; j2 < SEG_COUNT; j2++) {
                var wa2 = (j2 + 0.5) * SECTOR + wheelAngle;
                var ux2 = Math.cos(wa2), uy2 = Math.sin(wa2);
                var t2 = (bx - cx) * ux2 + (by - cy) * uy2 - rInner;
                t2 = Math.max(0, Math.min(speicheIn, t2));
                var px2 = cx + (rInner + t2) * ux2, py2 = cy + (rInner + t2) * uy2;
                var ddx = bx - px2, ddy = by - py2;
                var dd = Math.hypot(ddx, ddy);
                if (dd < ballRadius && dd > 0.0001) {
                    var nx3 = ddx / dd, ny3 = ddy / dd;
                    bx = px2 + nx3 * ballRadius;
                    by = py2 + ny3 * ballRadius;
                    var vn6 = vx * nx3 + vy * ny3;
                    if (vn6 < 0) {
                        vx -= (1 + E) * vn6 * nx3;
                        vy -= (1 + E) * vn6 * ny3;
                    }
                    if (-vn6 > 60) schlag(700, Math.abs(vn6));
                    break;
                }
            }
        }
        var sp = Math.hypot(vx, vy);
        if (sp > 5000) { vx *= 5000 / sp; vy *= 5000 / sp; }
        var dx2 = bx - cx, dy2 = by - cy;
        var r2 = Math.hypot(dx2, dy2) || 0.0001;
        var ca3 = dx2 / r2, sa3 = dy2 / r2;
        var vtB = vx * (-sa3) + vy * ca3;
        var vrB = vx * ca3 + vy * sa3;
        var omegaB = vtB / r2;
        var unten = Math.sin(Math.atan2(dy2, dx2)) >= 0.5;
        if (unten && Math.abs(wheelVel) < 4.5 && Math.abs(omegaB - wheelVel) < 1.0 && Math.abs(vrB) < 40 && r2 >= trackR - 0.12 * R) {
            var aBall = Math.atan2(dy2, dx2);
            var rel = (((aBall - wheelAngle) % twoPi) + twoPi) % twoPi;
            var gelandet = Math.floor(rel / SECTOR) % SEG_COUNT;
            if (preset !== null && preset !== undefined && gelandet !== preset) {
                rel = preset * SECTOR;
            }
            var seg = Math.floor(rel / SECTOR) % SEG_COUNT;
            pocketOffset = (seg + 0.5) * SECTOR;
            isSettled = true;
            window._radSegment = seg;
        }
    }

    function physique(dt) {
        if (!isFinite(bx) || !isFinite(by) || !isFinite(vx) || !isFinite(vy)) {
            bx = cx; by = cy + trackR; vx = 0; vy = 0;
        }
        frischeBallGroesse();
        var wr = parseFloat(window.RAD_WIDERSTAND);
        if (isNaN(wr) || wr <= 0) wr = 1;
        var baseDecay = (0.42 * wr * wr) / cfg.laufzeit;
        var intensityGrob = Math.min(1, Math.abs(wheelVel) / 18);
        var speedBoost = 1 / (1 + 0.35 * intensityGrob);
        wheelVel *= Math.exp(-baseDecay * speedBoost * dt);
        if (Math.abs(wheelVel) < 1.2) {
            var lin = 0.6 * auslaufWiderstand() * dt;
            if (Math.abs(wheelVel) <= lin) wheelVel = 0;
            else wheelVel -= (wheelVel > 0 ? lin : -lin);
        }
        if (wheelVel < 0) wheelVel = 0;
        wheelAngle = (wheelAngle + wheelVel * dt) % twoPi;
        if (!isSettled) {
            var pegList = pegs();
            var schritte = 1 + Math.floor(Math.hypot(vx, vy) * dt / Math.max(4, ballRadius * 0.4));
            if (schritte > 12) schritte = 12;
            var h = dt / schritte;
            for (var s = 0; s < schritte; s++) {
                ballSchritt(h, wr, pegList);
                if (isSettled) break;
            }
        } else {
            var aw = wheelAngle + (pocketOffset || 0);
            var haltS = muldenHalt();
            var haltFast = -0.05 - (haltS / 100) * 0.95;
            var haltSlow = 0.45 - (haltS / 100) * 0.45;
            var haltMin = haltSlow - (haltSlow - haltFast) * Math.min(1, Math.abs(wheelVel) / 4);
            if (Math.abs(wheelVel) > 0.01 && Math.sin(aw) < haltMin) {
                isSettled = false;
                pocketOffset = null;
                vx = -Math.sin(aw) * wheelVel * trackR;
                vy = Math.cos(aw) * wheelVel * trackR;
            } else {
                var tx = cx + Math.cos(aw) * trackR;
                var ty = cy + Math.sin(aw) * trackR;
                var k = Math.min(1, 9 * dt);
                bx += (tx - bx) * k;
                by += (ty - by) * k;
            }
        }
    }

    function ergebnisAnzeigen(r) {
        var box = $('rad-ergebnis');
        var hinweis = $('rad-hinweis');
        if (!box) return;
        box.hidden = false;
        if (r.ergebnis === 'gaesteliste') {
            box.className = 'rad-ergebnis gewonnen';
            box.textContent = r.message;
            if (r.gewinn) {
                radScheinHinzufuegen(r.gewinn);
                radZeigeQR(r.gewinn.code);
            }
        } else if (r.ergebnis === 'joker') {
            box.className = 'rad-ergebnis joker';
            box.textContent = r.message;
            darf = true;
        } else if (r.ergebnis === 'sonstig') {
            box.className = 'rad-ergebnis gewonnen';
            box.textContent = r.message;
            darf = true;
        } else if ((r.streak || 0) === 1) {
            box.className = 'rad-ergebnis uebung';
            box.textContent = r.message;
            darf = true;
        } else {
            box.className = 'rad-ergebnis gesperrt';
            box.textContent = r.message;
            darf = false;
            sperrCountdown(r.gesperrt_bis);
        }
        if (hinweis) hinweis.hidden = true;
    }

    function testErgebnis(seg) {
        var box = $('rad-ergebnis');
        if (!box) return;
        box.hidden = false;
        var typT = SEG_DATEN[seg] ? SEG_DATEN[seg][3] : 'niete';
        var txtT = SEG_DATEN[seg] ? SEG_DATEN[seg][0] : '';
        if (typT === 'gaesteliste' || typT === 'sonstig') {
            box.className = 'rad-ergebnis gewonnen';
            box.textContent = 'TEST: Gewinn' + (txtT ? ' – ' + txtT : '') + '! (Feld ' + (seg + 1) + ' – im Test wird nichts gebucht)';
        } else if (typT === 'joker') {
            box.className = 'rad-ergebnis joker';
            box.textContent = 'TEST: Joker – nochmal drehen (Feld ' + (seg + 1) + ')';
        } else {
            box.className = 'rad-ergebnis gesperrt';
            box.textContent = 'TEST: Niete (Feld ' + (seg + 1) + ')';
        }
    }

    function sperrCountdown(bis) {
        var box = $('rad-sperrbox');
        if (!box) return;
        box.hidden = false;
        function tick() {
            var rest = bis ? Math.floor((new Date(bis.replace(' ', 'T')).getTime() - Date.now()) / 1000) : 0;
            if (rest <= 0) {
                window.location.reload();
                return;
            }
            var m = Math.floor(rest / 60), s = rest % 60;
            box.textContent = '⏳ Das Rad ist gesperrt: wieder verfügbar in ' + m + ':' + (s < 10 ? '0' : '') + s;
            setTimeout(tick, 1000);
        }
        tick();
    }

    function radScheinHinzufuegen(g) {
        var el = document.createElement('div');
        el.className = 'ticket-schein dock-schein rad-gewinn-schein';
        el.innerHTML = '<span class="ticket-kopf">🎟 TICKET</span>' +
            '<span class="schein-titel">' + (g.titel || 'Gästeliste').replace(/[<>&]/g, '') + '</span>' +
            '<span class="ticket-fuss">Freier Eintritt</span>';
        el.title = (g.titel || 'Gästeliste') + ' – antippen für den QR-Code';
        if (window.LOOT_ANIM) {
            el.classList.add('loot');
            el.addEventListener('click', function aufheben() {
                el.classList.remove('loot');
                el.removeEventListener('click', aufheben);
            });
        }
        el.addEventListener('click', function () { radZeigeQR(g.code); });
        document.body.appendChild(el);
    }

    var qrTimer = null;
    window.radZeigeQR = function (code) {
        var ov = $('rad-qr-overlay');
        if (!ov || !window.QRCode) return;
        var holder = $('rad-qr');
        holder.innerHTML = '';
        new QRCode(holder, { text: code, width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M });
        $('rad-qr-code').textContent = code;
        ov.hidden = false;
        if (qrTimer) clearTimeout(qrTimer);
    };
    var qrX = $('rad-qr-x');
    if (qrX) qrX.addEventListener('click', function () { $('rad-qr-overlay').hidden = true; });
    var qrOv = $('rad-qr-overlay');
    if (qrOv) qrOv.addEventListener('click', function (e) { if (e.target === qrOv) qrOv.hidden = true; });

    function loop(ts) {
        var dt = Math.min(0.05, (ts - letzteTs) / 1000);
        if (letzteTs === 0) dt = 0;
        letzteTs = ts;
        if ((laeuft || isSettled) && dt > 0) {
            physique(dt);
            if (laeuft && isSettled && wheelVel === 0) {
                laeuft = false;
                var seg = window._radSegment || 0;
                if (window.RAD_TEST) {
                    testErgebnis(seg);
                } else api('drehen', { segment: seg }).then(function (r) {
                    if (r && r.ok) {
                        ergebnisAnzeigen(r);
                    } else {
                        var box = $('rad-ergebnis');
                        if (box) {
                            box.hidden = false;
                            box.className = 'rad-ergebnis gesperrt';
                            box.textContent = (r && r.error) || 'Fehler beim Speichern.';
                            darf = false;
                        }
                    }
                }).catch(function () {
                    var box = $('rad-ergebnis');
                    if (box) {
                        box.hidden = false;
                        box.className = 'rad-ergebnis gesperrt';
                        box.textContent = 'Fehler beim Speichern.';
                        darf = false;
                    }
                });
            }
        }
        surrUpdate();
        zeichne();
        requestAnimationFrame(loop);
    }

    var sndBtn = $('rad-sound-btn');
    function sndLabel() { if (sndBtn) sndBtn.textContent = muted ? '🔇 Sound aus' : '🔊 Sound an'; }
    if (sndBtn) {
        sndLabel();
        sndBtn.addEventListener('click', function () {
            muted = !muted;
            try { localStorage.setItem('rad_muted', muted ? '1' : '0'); } catch (err) {}
            if (!muted) audio();
            sndLabel();
        });
    }
    if (!darf && window.RAD_SPERR_BIS) sperrCountdown(window.RAD_SPERR_BIS);
    zeichne();
    requestAnimationFrame(loop);
})();
