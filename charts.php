<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'DJ-Chart-Game';
$activePage = 'index';
$u = require_login();
gewinne_settle((int)$u['id']);

$einsatz = max(0, (float)boerse_setting('charts_einsatz', 1));
$gewinn = max(0, (float)boerse_setting('charts_gewinn', 2));

$historie = db()->query("SELECT r.*, s.titel AS gewinner_titel, s.kuenstler AS gewinner_kuenstler
    FROM charts_runden r LEFT JOIN charts_songs s ON s.id = r.gewinner_song_id
    WHERE r.status = 'beendet' ORDER BY r.id DESC LIMIT 8")->fetchAll();

include __DIR__ . '/header.php';
?>

<div class="card center" style="max-width:720px;margin:0 auto">
    <h2>🎵 DJ-Chart-Game</h2>
    <p class="muted">Der DJ zeigt 5 Songs – einer davon läuft als Nächstes. Tipp richtig → <strong><?= money($gewinn) ?></strong> Party-Guthaben.
        Tipp falsch → <?= money($einsatz) ?> weg. Einsatz: <strong><?= money($einsatz) ?></strong></p>
    <div id="chart-status" class="muted">Lade aktuelle Runde …</div>
    <div id="chart-songs" class="chart-songs"></div>
    <p id="chart-msg" class="hint" style="display:none"></p>
</div>

<?php if ($historie): ?>
<div class="card" style="max-width:720px;margin:16px auto 0">
    <h3>Letzte Runden</h3>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Start</th><th>Gewinner-Song</th></tr>
            <?php foreach ($historie as $r): ?>
                <tr>
                    <td><?= h(date('d.m. H:i', strtotime((string)$r['started_at']))) ?></td>
                    <td><?= $r['gewinner_titel'] ? '🎵 ' . h($r['gewinner_titel']) . ' – ' . h($r['gewinner_kuenstler']) : '–' ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    var voted = false;
    var rundeId = 0;
    var elStatus = document.getElementById('chart-status');
    var elSongs = document.getElementById('chart-songs');
    var elMsg = document.getElementById('chart-msg');

    function api(data, cb) {
        var fd = new FormData();
        Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
        fetch('api_charts.php', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(cb)
            .catch(function () { elStatus.textContent = 'Verbindungsfehler.'; });
    }

    function baue(songs) {
        elSongs.innerHTML = '';
        songs.forEach(function (s) {
            var b = document.createElement('button');
            b.className = 'btn song-btn';
            b.type = 'button';
            b.innerHTML = '🎵 <strong>' + esc(s.titel) + '</strong><span class="muted">' + esc(s.kuenstler) + '</span>';
            b.onclick = function () { stimmeAb(s.id); };
            elSongs.appendChild(b);
        });
    }

    function esc(t) {
        var d = document.createElement('div');
        d.textContent = t || '';
        return d.innerHTML;
    }

    function setzeAbgegeben() {
        elStatus.textContent = '✅ Stimme abgegeben – Ergebnis kommt, wenn der DJ den nächsten Song startet.';
        var btns = elSongs.querySelectorAll('button');
        for (var i = 0; i < btns.length; i++) btns[i].disabled = true;
    }

    function stimmeAb(songId) {
        if (voted) return;
        elMsg.style.display = 'none';
        api({ action: 'vote', song_id: songId }, function (j) {
            if (!j.ok) {
                elMsg.textContent = j.error || 'Fehler.';
                elMsg.style.display = 'block';
                if (j.error === 'Du hast in dieser Runde schon abgestimmt.') { voted = true; setzeAbgegeben(); }
                return;
            }
            voted = true;
            if (typeof j.guthaben === 'number') {
                var who = document.querySelector('.whoami strong');
                if (who) who.textContent = j.guthaben.toFixed(2).replace('.', ',') + ' €';
            }
            setzeAbgegeben();
            elMsg.textContent = j.message || 'Tipp gespeichert!';
            elMsg.style.display = 'block';
        });
    }

    function lade() {
        api({ action: 'status' }, function (j) {
            if (!j.ok) { elStatus.textContent = 'Fehler beim Laden.'; return; }
            if (!j.runde) {
                voted = false;
                rundeId = 0;
                elStatus.innerHTML = 'Gerade läuft keine Abstimmung – die DJ-Runde startet bald. 🎧';
                elSongs.innerHTML = '';
                return;
            }
            if (j.runde.id !== rundeId) {
                rundeId = j.runde.id;
                voted = !!j.runde.gevoted;
                baue(j.runde.songs);
            }
            if (voted || j.runde.gevoted) { voted = true; setzeAbgegeben(); }
            else { elStatus.textContent = 'Welcher Song kommt als Nächstes? Jetzt tippen:'; }
        });
    }

    lade();
    setInterval(lade, 15000);
})();
</script>

<?php include __DIR__ . '/footer.php'; ?>
