(function () {
    'use strict';
    var dock = null;
    function erstelleDock() {
        dock = document.getElementById('scheine-dock');
        if (!dock) {
            dock = document.createElement('div');
            dock.id = 'scheine-dock';
            document.body.appendChild(dock);
        }
    }
    function fmtRest(sek) {
        var m = Math.floor(sek / 60);
        var s = sek % 60;
        return (m >= 60 ? Math.floor(m / 60) + ' h ' + (m % 60) + ' min' : m + ':' + (s < 10 ? '0' : '') + s);
    }
    function euroKlasse(wertText) {
        var m = String(wertText || '').match(/(\d+)(?:,\d+)?/);
        if (!m) return '';
        var v = parseInt(m[1], 10);
        if (v >= 50) return ' euro-50';
        if (v >= 20) return ' euro-20';
        if (v >= 10) return ' euro-10';
        return '';
    }
    function scheinEl(g) {
        var el = document.createElement('div');
        el.className = 'geldschein dock-schein' + euroKlasse(g.wert_text);
        var kritisch = g.rest_sek <= 600;
        el.innerHTML = '<span class="schein-wert">' + g.wert_text + '</span>' +
            '<span class="schein-titel">' + g.titel.replace(/[<>&]/g, '') + '</span>' +
            (kritisch
                ? '<span class="schein-countdown">' + fmtRest(g.rest_sek) + '</span>'
                : '<span class="schein-uhr">🕒 ' + g.laeuft_ab.substring(11, 16) + '</span>');
        el.title = g.titel + ' – gültig noch ' + fmtRest(g.rest_sek) + ' – zum Einlösen antippen';
        if (g.rest_sek <= 0) el.classList.add('verfallen');
        if (window.LOOT_ANIM) {
            el.classList.add('loot');
            el.addEventListener('click', function aufheben() {
                el.classList.remove('loot');
                el.removeEventListener('click', aufheben);
            });
        }
        makeDraggable(el);
        el.addEventListener('click', function (e) {
            if (el._dragged) return;
            zeigeQR(g, el);
        });
        return el;
    }
    function zeigeQR(g, el) {
        var ov = document.getElementById('schein-qr-overlay');
        if (!ov) {
            ov = document.createElement('div');
            ov.id = 'schein-qr-overlay';
            ov.className = 'wk-overlay';
            ov.innerHTML = '<div class="wk-karte"><h3>🎁 Gutschein einlösen</h3>' +
                '<div class="scheindetail" id="scheindetail"></div>' +
                '<div class="qrbox"><div class="qr-code" id="schein-qr"></div></div>' +
                '<p class="muted" id="schein-code" style="word-break:break-all"></p>' +
                '<button class="btn ghost" id="schein-qr-close">Fertig</button></div>';
            document.body.appendChild(ov);
            ov.querySelector('#schein-qr-close').onclick = function () { ov.hidden = true; };
        }
        ov.querySelector('#scheindetail').textContent = g.titel + ' · ' + g.wert_text + ' · noch ' + fmtRest(g.rest_sek);
        ov.querySelector('#schein-code').textContent = g.code;
        var qrBox = ov.querySelector('#schein-qr');
        qrBox.innerHTML = '';
        if (window.QRCode) new QRCode(qrBox, { text: g.code, width: 180, height: 180, correctLevel: QRCode.CorrectLevel.M });
        ov.hidden = false;
    }
    function makeDraggable(el) {
        var startX = 0, startY = 0, moved = false;
        function down(e) {
            moved = false;
            var pt = e.touches ? e.touches[0] : e;
            startX = pt.clientX - (parseFloat(el.dataset.dx) || 0);
            startY = pt.clientY - (parseFloat(el.dataset.dy) || 0);
            function move(ev) {
                var p = ev.touches ? ev.touches[0] : ev;
                var dx = p.clientX - startX, dy = p.clientY - startY;
                if (Math.abs(dx) > 3 || Math.abs(dy) > 3) moved = true;
                el.dataset.dx = dx;
                el.dataset.dy = dy;
                el.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
                ev.preventDefault();
            }
            function up() {
                document.removeEventListener('mousemove', move);
                document.removeEventListener('mouseup', up);
                document.removeEventListener('touchmove', move);
                document.removeEventListener('touchend', up);
                el._dragged = moved;
                setTimeout(function () { el._dragged = false; }, 50);
            }
            document.addEventListener('mousemove', move);
            document.addEventListener('mouseup', up);
            document.addEventListener('touchmove', move, { passive: false });
            document.addEventListener('touchend', up);
        }
        el.addEventListener('mousedown', down);
        el.addEventListener('touchstart', down, { passive: true });
    }
    var letzteSig = '';
    function lade() {
        fetch('api_gutscheine.php?action=meine').then(function (r) { return r.json(); }).then(function (r) {
            if (r.error || !dock) return;
            var gs = r.gutscheine || [];
            var sig = gs.map(function (g) { return g.id + ':' + g.rest_sek; }).join('|');
            if (sig === letzteSig && !gs.some(function (g) { return g.rest_sek <= 600; })) return;
            letzteSig = sig;
            dock.innerHTML = '';
            gs.slice(0, 6).forEach(function (g, i) {
                var el = scheinEl(g);
                el.style.top = (10 + i * 66) + 'px';
                if (g.rest_sek <= 600) el.classList.add('kritisch');
                dock.appendChild(el);
            });
        }).catch(function () {});
    }
    erstelleDock();
    lade();
    setInterval(lade, 15000);
})();
