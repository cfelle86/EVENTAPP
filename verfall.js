(function () {
    'use strict';

    var gewinne = window.MFR_GEWINNE || [];
    if (!gewinne.length) return;

    var serverJetzt = window.MFR_JETZT || null;
    var offset = 0;
    if (serverJetzt) {
        var st = parseTime(serverJetzt);
        if (st !== null) offset = st - Date.now();
    }
    var box = null;
    var timer = null;

    function parseTime(t) {
        var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/.exec(t);
        if (!m) return null;
        return Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +m[6]);
    }

    function fmt(v) { return Number(v).toFixed(2).replace('.', ',') + ' €'; }

    function leseGuthaben() {
        var el = document.querySelector('.whoami strong');
        if (!el) return 0;
        var n = parseFloat(el.textContent.replace(/\./g, '').replace(',', '.'));
        return isNaN(n) ? 0 : n;
    }

    function setzeGuthaben(v, rot) {
        var el = document.querySelector('.whoami strong');
        if (!el) return;
        el.textContent = fmt(Math.max(0, v));
        if (rot) {
            el.style.color = '#ff5c7a';
            setTimeout(function () { el.style.color = ''; }, 2500);
        }
    }

    function ringFarbe(frac) {
        return 'hsl(' + Math.round(130 * frac) + ',85%,55%)';
    }

    function baueChip(g) {
        var chip = document.createElement('div');
        chip.className = 'verfall-chip';
        chip.id = 'verfall-' + g.id;
        var c = 2 * Math.PI * 9;
        chip.innerHTML =
            '<svg class="vring" viewBox="0 0 24 24">' +
            '<circle class="vring-bg" cx="12" cy="12" r="9"></circle>' +
            '<circle class="vring-fg" cx="12" cy="12" r="9" stroke-dasharray="' + c.toFixed(1) + '" stroke-dashoffset="0"></circle>' +
            '</svg>' +
            '<div class="vtext"><strong>' + (g.art === 'freikarte' ? '\u{1F39F}\uFE0F Freikarte' : '\u{1F4B5} ' + fmt(g.betrag)) + '</strong>' +
            '<span class="vrest">\u2013</span></div>';
        chip._c = c;
        chip._g = g;
        return chip;
    }

    function update() {
        var jetzt = Date.now() + offset;
        var alive = false;
        for (var i = 0; i < box.children.length; i++) {
            var chip = box.children[i];
            var g = chip._g;
            var end = parseTime(g.verfaellt);
            if (end === null) {
                chip.querySelector('.vrest').textContent = 'unbegrenzt';
                chip.querySelector('.vring-fg').style.display = 'none';
                alive = true;
                continue;
            }
            var rest = end - jetzt;
            if (rest <= 0) {
                platzt(chip);
                continue;
            }
            alive = true;
            var start = parseTime(g.erstellt) || (jetzt - 60000);
            var gesamt = Math.max(60000, end - start);
            var frac = Math.max(0, Math.min(1, rest / gesamt));
            chip.querySelector('.vring-fg').style.strokeDashoffset = (chip._c * (1 - frac)).toFixed(1);
            chip.querySelector('.vring-fg').style.stroke = ringFarbe(frac);
            var min = Math.floor(rest / 60000);
            var sek = Math.floor((rest % 60000) / 1000);
            chip.querySelector('.vrest').textContent = (min > 0 ? min + ' min ' : '') + (min > 0 ? sek + ' s' : Math.ceil(rest / 1000) + ' s');
            if (rest < 30000) chip.classList.add('bald');
            else chip.classList.remove('bald');
        }
        if (!alive) {
            clearInterval(timer);
            timer = null;
        }
    }

    function platzt(chip) {
        var g = chip._g;
        if (chip._pop) return;
        chip._pop = true;
        chip.classList.remove('bald');
        chip.classList.add('pop');
        if (g.art === 'guthaben' && g.betrag > 0) {
            setzeGuthaben(leseGuthaben() - g.betrag, true);
            fetch((window.MFR_BASE || '') + 'api_verfall.php', { method: 'POST' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (j && j.ok && typeof j.guthaben === 'number') setzeGuthaben(j.guthaben, true);
                })
                .catch(function () {});
        }
        setTimeout(function () {
            chip.remove();
            if (box && !box.children.length) {
                clearInterval(timer);
                timer = null;
                box.remove();
            }
        }, 900);
    }

    function init() {
        box = document.getElementById('verfall-box');
        if (!box) {
            box = document.createElement('div');
            box.id = 'verfall-box';
            document.body.appendChild(box);
        }
        gewinne.forEach(function (g) {
            if (document.getElementById('verfall-' + g.id)) return;
            box.appendChild(baueChip(g));
        });
        update();
        if (!timer) timer = setInterval(update, 1000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
