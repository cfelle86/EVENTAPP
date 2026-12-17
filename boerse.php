<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Börsencrash';
$activePage = 'qr';
$u = require_login();
gewinne_settle((int)$u['id']);

include __DIR__ . '/header.php';
?>

<div class="card center" style="max-width:760px;margin:0 auto">
    <h2>📈 Börsencrash – Getränke-Börse</h2>
    <p class="muted">Die Kurse ändern sich laufend: Wer kauft, treibt den Preis hoch – wer lange wartet, kauft billiger.
        Achtung: Überhitzte Kurse können <strong>crashen</strong>! 💥 Bezahlung direkt mit deinem Party-Guthaben.</p>
    <button class="btn" type="button" onclick="window.open('boerse_beamer.php','boerse_beamer','width=1280,height=720')">🖼️ Beamer-Ansicht öffnen</button>
</div>

<div class="card" style="max-width:760px;margin:16px auto 0">
    <div id="boerse-liste"></div>
    <p id="boerse-msg" class="hint" style="display:none"></p>
</div>

<script>
(function () {
    var liste = document.getElementById('boerse-liste');
    var msg = document.getElementById('boerse-msg');

    function esc(t) {
        var d = document.createElement('div');
        d.textContent = t || '';
        return d.innerHTML;
    }

    function fmt(v) { return Number(v).toFixed(2).replace('.', ',') + ' €'; }

    function spark(history) {
        var w = 120, h = 34, n = history.length;
        var c = document.createElement('canvas');
        c.width = w * 2; c.height = h * 2;
        c.className = 'spark';
        c.style.width = w + 'px';
        c.style.height = h + 'px';
        if (n < 2) return c;
        var ctx = c.getContext('2d');
        var lo = Math.min.apply(null, history);
        var hi = Math.max.apply(null, history);
        if (hi - lo < 0.01) { hi = lo + 0.01; }
        ctx.scale(2, 2);
        ctx.strokeStyle = history[n - 1] >= history[0] ? '#4ade80' : '#ff5c7a';
        ctx.lineWidth = 2;
        ctx.beginPath();
        for (var i = 0; i < n; i++) {
            var x = (i / (n - 1)) * (w - 4) + 2;
            var y = h - 4 - ((history[i] - lo) / (hi - lo)) * (h - 8);
            if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
        }
        ctx.stroke();
        return c;
    }

    function baue(drinks) {
        liste.innerHTML = '';
        drinks.forEach(function (d) {
            var row = document.createElement('div');
            row.className = 'boerse-row' + (d.ereignis === 'CRASH' ? ' crash' : '');
            var trend = d.diff > 0.004 ? '▲' : (d.diff < -0.004 ? '▼' : '●');
            var tcls = d.diff > 0.004 ? 'trend-up' : (d.diff < -0.004 ? 'trend-down' : 'trend-flat');
            var badge = d.ereignis === 'CRASH' ? ' <span class="badge badge-crash">💥 CRASH</span>'
                : (d.ereignis === 'BOOM' ? ' <span class="badge badge-boom">🚀 BOOM</span>'
                : (d.ereignis === 'HAPPYHOUR' ? ' <span class="badge badge-hh">🎉 HAPPY HOUR</span>' : ''));
            var info = document.createElement('div');
            info.className = 'boerse-info';
            info.innerHTML = '<strong>' + esc(d.name) + '</strong>' + badge +
                '<div class="muted">Basis ' + fmt(d.basis) + ' · Minimum ' + fmt(d.min) + '</div>';
            var kurs = document.createElement('div');
            kurs.className = 'boerse-kurs';
            kurs.innerHTML = '<span class="kurs">' + fmt(d.kurs) + '</span> <span class="' + tcls + '">' + trend + ' ' + fmt(Math.abs(d.diff)) + '</span>';
            var rechts = document.createElement('div');
            rechts.className = 'boerse-right';
            rechts.appendChild(spark(d.history));
            var btn = document.createElement('button');
            btn.className = 'btn small';
            btn.type = 'button';
            btn.textContent = 'Kaufen';
            btn.onclick = function () { kaufen(d.id); };
            rechts.appendChild(btn);
            row.appendChild(info);
            row.appendChild(kurs);
            row.appendChild(rechts);
            liste.appendChild(row);
        });
    }

    function kaufen(drinkId) {
        msg.style.display = 'none';
        var fd = new FormData();
        fd.append('action', 'kaufen');
        fd.append('drink_id', drinkId);
        fetch('api_boerse.php', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                msg.textContent = j.ok
                    ? '🍹 Gekauft für ' + fmt(j.kurs) + ' – neuer Kurs: ' + fmt(j.neuer_kurs)
                    : (j.error || 'Fehler.');
                msg.style.display = 'block';
                if (j.ok && typeof j.guthaben === 'number') {
                    var who = document.querySelector('.whoami strong');
                    if (who) who.textContent = fmt(j.guthaben);
                }
                if (j.ok) lade();
            })
            .catch(function () { msg.textContent = 'Verbindungsfehler.'; msg.style.display = 'block'; });
    }

    function lade() {
        var fd = new FormData();
        fd.append('action', 'kurse');
        fetch('api_boerse.php', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) { liste.innerHTML = '<p class="muted">' + esc(j.error || 'Fehler.') + '</p>'; return; }
                if (!j.drinks.length) { liste.innerHTML = '<p class="muted">Die Börse ist gerade geschlossen – keine Getränke aktiv.</p>'; return; }
                baue(j.drinks);
            })
            .catch(function () {});
    }

    lade();
    setInterval(lade, 10000);
})();
</script>

<?php include __DIR__ . '/footer.php'; ?>
