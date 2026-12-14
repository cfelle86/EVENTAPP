<?php
require_once __DIR__ . '/lib.php';

$S = herz_settings();
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>💘 Herzblatt-Live</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        background: radial-gradient(1200px 800px at 50% 20%, #2b0a2e 0%, #0e0510 60%, #050208 100%);
        color: #ffe9f4;
        font-family: 'Segoe UI', system-ui, sans-serif;
        height: 100vh;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
    }
    .logo {
        position: fixed;
        top: 3vh;
        font-size: 2.4vw;
        letter-spacing: 4px;
        color: rgba(255, 170, 210, .55);
        text-transform: uppercase;
    }
    .herz-ziel {
        font-size: 5vw;
        font-weight: 800;
        background: linear-gradient(135deg, #ff2d78, #ff7bac);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
        margin-bottom: 1vh;
    }
    .herz-von {
        font-size: 2.2vw;
        color: #ffc2dd;
        margin-bottom: 3vh;
    }
    .herz-text {
        font-size: 4.2vw;
        line-height: 1.35;
        max-width: 82vw;
        text-shadow: 0 0 30px rgba(255, 45, 120, .35);
    }
    .idle {
        font-size: 9vw;
        animation: pumpen 1.6s ease-in-out infinite;
    }
    .idle-hinweis {
        margin-top: 3vh;
        font-size: 2vw;
        color: rgba(255, 170, 210, .6);
    }
    @keyframes pumpen {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.12); }
    }
    .sichtbar { animation: einfahren .6s cubic-bezier(.2, 1.2, .4, 1); }
    @keyframes einfahren {
        0% { opacity: 0; transform: translateY(30px) scale(.94); }
        100% { opacity: 1; transform: translateY(0) scale(1); }
    }
    .schwebend {
        position: fixed;
        bottom: -60px;
        font-size: 34px;
        animation: aufsteigen linear infinite;
        opacity: .5;
        z-index: 0;
    }
    @keyframes aufsteigen {
        0% { transform: translateY(0) rotate(-8deg); }
        100% { transform: translateY(-110vh) rotate(10deg); }
    }
</style>
</head>
<body>
<div class="logo">💘 Herzblatt-Live</div>
<div id="buehne">
    <div class="idle">💗</div>
    <div class="idle-hinweis">Schreib deine Nachricht in der App: Herzblatt-Live</div>
</div>
<script>
(function () {
    var intervallSek = <?= (int)$S['beamer_sek'] ?>;
    var timer = null;

    for (var i = 0; i < 12; i++) {
        var h = document.createElement('div');
        h.className = 'schwebend';
        h.textContent = Math.random() > 0.5 ? '💗' : '💘';
        h.style.left = (Math.random() * 96) + 'vw';
        h.style.animationDuration = (9 + Math.random() * 10) + 's';
        h.style.animationDelay = (-Math.random() * 12) + 's';
        document.body.appendChild(h);
    }

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }

    function zeige(n) {
        document.getElementById('buehne').innerHTML =
            '<div class="sichtbar">' +
            '<div class="herz-ziel">' + esc(n.ziel) + '</div>' +
            '<div class="herz-von">' + esc(n.von) + ' ' + esc(n.praefix) + ':</div>' +
            '<div class="herz-text">' + esc(n.text) + '</div>' +
            '</div>';
    }

    function idle() {
        document.getElementById('buehne').innerHTML =
            '<div class="idle">💗</div><div class="idle-hinweis">Schreib deine Nachricht in der App: Herzblatt-Live</div>';
    }

    var laeuft = false;
    function hole() {
        if (laeuft) return;
        laeuft = true;
        fetch('api_herz.php?action=feed', { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (j && j.intervall) intervallSek = Math.max(4, Math.min(60, parseInt(j.intervall, 10) || 8));
                var liste = (j && j.nachrichten) ? j.nachrichten : [];
                if (!liste.length) { laeuft = false; return; }
                var i = 0;
                function naechste() {
                    if (i >= liste.length) { laeuft = false; timer = setTimeout(hole, 1500); return; }
                    zeige(liste[i]);
                    i++;
                    timer = setTimeout(naechste, intervallSek * 1000);
                }
                if (timer) clearTimeout(timer);
                naechste();
            })
            .catch(function () { laeuft = false; });
    }

    hole();
    setInterval(hole, 25000);
})();
</script>
</body>
</html>
