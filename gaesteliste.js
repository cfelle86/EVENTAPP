/* Gluecksrad: 35 Segmente, Ping-Pong-Ballphysik, Zieh-Geste */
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

    var SEG_COUNT = 35;
    var SECTOR = (2 * Math.PI) / SEG_COUNT;
    var twoPi = 2 * Math.PI;

    var cw = canvas.width, chh = canvas.height;
    var cx = cw / 2, cy = chh / 2;
    var R = Math.min(cw, chh) * 0.45;
    var rInner = 0.40 * R;
    var rPeg = 0.93 * R;
    var pegRadius = 0.018 * R;
    var BALL_FAKTOR = Math.min(0.08, Math.max(0.02, parseFloat(window.RAD_BALL || '0.04') || 0.04));
    var ballRadius = BALL_FAKTOR * R;
    function frischeBallGroesse() {
        if (window.RAD_TEST && window.RAD_BALL_LIVE) {
            ballRadius = Math.min(0.08, Math.max(0.02, parseFloat(window.RAD_BALL_LIVE) || BALL_FAKTOR)) * R;
        }
    }

    function segFarbe(i) {
        if (i === 9 || i === 19 || i === 29) return '#1976D2';
        if (i === 4 || i === 14 || i === 24 || i === 34) return '#E53935';
        return '#888888';
    }
    function segLabel(i) {
        if (i === 9 || i === 19 || i === 29) return 'Gewonnen';
        if (i === 4 || i === 14 || i === 24 || i === 34) return 'Joker';
        return '';
    }

    var cfg = {
        laufzeit: parseFloat(window.RAD_SLIDER_LAUFTZEIT || '1'),
        sens: parseFloat(window.RAD_SLIDER_SENS || '1'),
        widerstand: parseFloat(window.RAD_WIDERSTAND || '1')
    };

    var wheelAngle = 0, wheelVel = 0;
    var ballAngle = 0, ballVel = 0, ballR = 0.94 * R, radialVel = 0;
    var isSettled = false, pocketOffset = null;
    var isDragging = false;
    var startY = 0, lastY = 0, startTime = 0, lastTime = 0;
    var peakPullSpeed = 0, totalPullDist = 0;
    var preset = null;
    var laeuft = false;
    var darf = !!window.RAD_DARF;
    var letzteTs = 0;

    /* ---- Sound (Web Audio, synthetisiert) ---- */
    var audioCtx = null, surr = null;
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
        return audioCtx;
    }
    function klang(freq, vol) {
        if (!audioCtx || muted || vol <= 0) return;
        var t = audioCtx.currentTime;
        var o = audioCtx.createOscillator(); o.type = 'triangle'; o.frequency.value = freq;
        var o2 = audioCtx.createOscillator(); o2.type = 'square'; o2.frequency.value = freq * 1.5;
        var g = audioCtx.createGain();
        g.gain.setValueAtTime(Math.min(0.18, vol), t);
        g.gain.exponentialRampToValueAtTime(0.0001, t + 0.07);
        o.connect(g); o2.connect(g); g.connect(audioCtx.destination);
        o.start(t); o2.start(t);
        o.stop(t + 0.08); o2.stop(t + 0.08);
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
            $('rad-laufzeit-wert').textContent = sliderL.value;
        });
        cfg.laufzeit = parseFloat(sliderL.value);
    }
    if (sliderS) {
        sliderS.addEventListener('input', function () {
            cfg.sens = parseFloat(sliderS.value);
            $('rad-sens-wert').textContent = sliderS.value;
        });
        cfg.sens = parseFloat(sliderS.value);
    }
    if (window.RAD_WIDERSTAND) cfg.widerstand = parseFloat(window.RAD_WIDERSTAND);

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
        for (var i = 0; i < SEG_COUNT; i++) {
            var a = i * SECTOR + wheelAngle;
            list.push({ x: cx + rPeg * Math.cos(a), y: cy + rPeg * Math.sin(a) });
        }
        return list;
    }

    function zeichne() {
        frischeBallGroesse();
        ctx.clearRect(0, 0, cw, chh);
        ctx.save();
        ctx.translate(cx, cy);
        for (var i = 0; i < SEG_COUNT; i++) {
            var a0 = i * SECTOR + wheelAngle;
            var a1 = a0 + SECTOR;
            ctx.beginPath();
            ctx.moveTo(0, 0);
            ctx.arc(0, 0, R, a0, a1);
            ctx.closePath();
            ctx.fillStyle = segFarbe(i);
            ctx.fill();
            ctx.strokeStyle = '#FFFFFF';
            ctx.lineWidth = 2.5;
            ctx.stroke();
        }
        var labelSchrift = Math.max(10, Math.round(R * 0.055));
        ctx.font = '700 ' + labelSchrift + 'px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        for (var j = 0; j < SEG_COUNT; j++) {
            var txt = segLabel(j);
            if (!txt) continue;
            var mid = j * SECTOR + SECTOR / 2 + wheelAngle;
            ctx.save();
            ctx.rotate(mid);
            ctx.fillStyle = '#FFFFFF';
            var lr = 0.68 * R;
            ctx.fillText(txt, lr, 0);
            ctx.restore();
        }
        ctx.restore();
        var pegList = pegs();
        ctx.fillStyle = '#22262f';
        pegList.forEach(function (p) {
            ctx.beginPath();
            ctx.arc(p.x, p.y, pegRadius, 0, twoPi);
            ctx.fill();
            ctx.strokeStyle = '#ffffff';
            ctx.lineWidth = 1;
            ctx.stroke();
        });
        ctx.beginPath();
        ctx.arc(cx, cy, rInner, 0, twoPi);
        ctx.fillStyle = '#1b1f2a';
        ctx.fill();
        ctx.strokeStyle = '#0d0f15';
        ctx.lineWidth = 4;
        ctx.stroke();
        ctx.fillStyle = '#ffffff';
        ctx.font = '600 ' + Math.round(R * 0.07) + 'px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('🎟️', cx, cy);
        var bx = cx + ballR * Math.cos(ballAngle);
        var by = cy + ballR * Math.sin(ballAngle);
        ctx.save();
        ctx.shadowColor = 'rgba(0,0,0,.6)';
        ctx.shadowBlur = 8;
        ctx.shadowOffsetY = 3;
        var grad = ctx.createRadialGradient(bx - ballRadius * 0.3, by - ballRadius * 0.3, ballRadius * 0.1, bx, by, ballRadius);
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
        var box = $('rad-spannung');
        if (box) box.hidden = true;
        var now = performance.now();
        var holdDuration = Math.min(2000, now - startTime);
        var distFactor = Math.min(1, totalPullDist / 300);
        var jerkFactor = Math.min(1, peakPullSpeed / 2.5);
        var holdFactor = Math.min(1, holdDuration / 800);
        var rawIntensity = (0.45 * distFactor) + (0.40 * jerkFactor) + (0.15 * holdFactor);
        var intensity = Math.max(0.15, Math.min(1.0, rawIntensity * cfg.sens));
        wheelVel = (4 + intensity * 14) * Math.sqrt(cfg.laufzeit);
        ballVel = -(7 + intensity * 18) * Math.sqrt(cfg.laufzeit);
        ballR = 0.94 * R;
        radialVel = 0;
        isSettled = false;
        pocketOffset = null;
        laeuft = true;
        letzteTs = performance.now();
        e.preventDefault();
    });

    function physique(dt) {
        frischeBallGroesse();
        var wr = cfg.widerstand;
        if (window.RAD_TEST && window.RAD_WIDERSTAND) {
            wr = Math.min(3, Math.max(0.2, parseFloat(window.RAD_WIDERSTAND) || wr));
        }
        var baseDecay = (0.42 * wr) / cfg.laufzeit;
        var intensityGrob = Math.min(1, Math.abs(wheelVel) / 18);
        var speedBoost = 1 / (1 + 0.35 * intensityGrob);
        wheelVel *= Math.exp(-baseDecay * speedBoost * dt);
        wheelAngle = (wheelAngle + wheelVel * dt) % twoPi;
        if (!isSettled) {
            ballVel *= Math.exp(-(baseDecay * 1.15) * speedBoost * dt);
            ballAngle += ballVel * dt;
            var centrifugal = Math.min((ballVel * ballVel) * ballR * 0.08, 300);
            var inwardPull = 260;
            radialVel += (centrifugal - inwardPull) * dt;
            radialVel *= Math.exp(-1.2 * dt);
            ballR += radialVel * dt;
            if (ballR > R - ballRadius) {
                ballR = R - ballRadius;
                radialVel = -(Math.abs(radialVel) * 0.45 + 15);
                schlag(600, radialVel * 0.7);
            }
            if (ballR < rInner + ballRadius) {
                ballR = rInner + ballRadius;
                radialVel = Math.abs(radialVel) * 0.72 + 45;
                ballVel += (Math.random() - 0.5) * 1.8;
                schlag(950, radialVel);
            }
            var bx = cx + ballR * Math.cos(ballAngle);
            var by = cy + ballR * Math.sin(ballAngle);
            var pegList = pegs();
            for (var i = 0; i < pegList.length; i++) {
                var dx = bx - pegList[i].x;
                var dy = by - pegList[i].y;
                var dist = Math.hypot(dx, dy);
                if (dist < ballRadius + pegRadius && dist > 0.0001) {
                    if (radialVel < -20) {
                        schlag(600, 25);
                        continue;
                    }
                    var nx = dx / dist;
                    var ny = dy / dist;
                    var push = ballRadius + pegRadius;
                    bx = pegList[i].x + nx * push;
                    by = pegList[i].y + ny * push;
                    ballR = Math.hypot(bx - cx, by - cy);
                    ballAngle = Math.atan2(by - cy, bx - cx);
                    radialVel = -radialVel * 0.65 - 30;
                    ballVel += (Math.random() - 0.5) * 0.6;
                    schlag(600, radialVel);
                    break;
                }
            }
            if (Math.abs(ballVel) < 1.2 && Math.abs(radialVel) < 35 && ballR < 0.84 * R) {
                radialVel = 0;
                ballVel = wheelVel;
                ballR = Math.min(0.90 * R, ballR + 0.55 * R * dt);
            }
            if (Math.abs(ballVel) < 1.2 && Math.abs(ballVel - wheelVel) < 1.1 && Math.abs(radialVel) < 35 && ballR >= 0.84 * R) {
                if (preset !== null && preset !== undefined) {
                    var rel = (((ballAngle - wheelAngle) % twoPi) + twoPi) % twoPi;
                    var gelandet = Math.floor(rel / SECTOR) % SEG_COUNT;
                    if (gelandet !== preset) {
                        ballAngle = wheelAngle + (preset + Math.random()) * SECTOR;
                    }
                }
                var rel2 = (((ballAngle - wheelAngle) % twoPi) + twoPi) % twoPi;
                var seg = Math.floor(rel2 / SECTOR) % SEG_COUNT;
                pocketOffset = (seg + 0.5) * SECTOR;
                ballAngle = wheelAngle + pocketOffset;
                ballR = 0.90 * R;
                radialVel = 0;
                ballVel = wheelVel;
                isSettled = true;
                window._radSegment = seg;
            }
        } else {
            ballAngle = wheelAngle + (pocketOffset || 0);
            ballVel = wheelVel;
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
        if (seg === 9 || seg === 19 || seg === 29) {
            box.className = 'rad-ergebnis gewonnen';
            box.textContent = 'TEST: Gewinn! (Feld ' + (seg + 1) + ' \u2013 im Test wird nichts gebucht)';
        } else if (seg === 4 || seg === 14 || seg === 24 || seg === 34) {
            box.className = 'rad-ergebnis joker';
            box.textContent = 'TEST: Joker \u2013 nochmal drehen (Feld ' + (seg + 1) + ')';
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
        el.className = 'geldschein dock-schein rad-gewinn-schein';
        el.innerHTML = '<span class="schein-wert">Frei</span>' +
            '<span class="schein-titel">' + (g.titel || 'Gästeliste').replace(/[<>&]/g, '') + '</span>';
        el.title = (g.titel || 'Gästeliste') + ' – antippen für den QR-Code';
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
        if (laeuft && dt > 0) {
            physique(dt);
            surrUpdate();
            if (isSettled && Math.abs(wheelVel) < 0.35) {
                wheelVel = 0;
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
                });
            }
        }
        zeichne();
        requestAnimationFrame(loop);
    }

    var sndBtn = $('rad-sound-btn');
    function sndLabel() { if (sndBtn) sndBtn.textContent = muted ? '\uD83D\uDD07 Sound aus' : '\uD83D\uDD0A Sound an'; }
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
