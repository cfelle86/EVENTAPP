<?php
require_once __DIR__ . '/lib.php';

if (!function_exists('rad_settings')) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<div style="font-family:sans-serif;background:#0e1017;color:#fff;min-height:100vh;padding:40px">';
    echo '<h2>⚠️ Glücksrad: lib.php ist nicht aktuell</h2>';
    echo '<p>Auf dem Server fehlt die Funktion rad_settings() – die lib.php dort ist eine ältere Version.</p>';
    echo '<p>Bitte die <strong>lib.php aus dem aktuellen EVENTAPP.zip</strong> hochladen und dann die Seite mit Strg+F5 neu laden.</p>';
    echo '<p>Diagnose: <a style="color:#9f7bff" href="check.php">check.php öffnen</a></p></div>';
    exit;
}

$pageTitle = 'Gästeliste gewinnen';
$base = '';
$activePage = 'gaesteliste';
$u = current_user();
$S = rad_settings();
$K = rad_konfig();
include __DIR__ . '/header.php';
$darf = false;
$grund = '';
$streak = 0;
$sperre = null;
$gewinne = [];
$radDbFehler = '';
if ($u) {
    try {
        [$darf, $grund] = rad_darf_drehen($u, $S);
        $streak = rad_streak((int)$u['id']);
        $sperre = rad_sperre_bis((int)$u['id']);
        $st = db()->prepare("SELECT id, titel, code, verfaellt_am FROM gewinne WHERE user_id = ? AND art = 'freikarte' AND status = 'offen' AND code LIKE 'MFR-FREE:%' ORDER BY id DESC LIMIT 10");
        $st->execute([(int)$u['id']]);
        $gewinne = $st->fetchAll();
    } catch (Throwable $e) {
        $radDbFehler = $e->getMessage();
        $darf = false;
        $grund = 'Datenbank noch nicht bereit.';
    }
}
?>
<div class="page-head">
    <h1>🎟️ Gästelisten Platz gewinnen</h1>
    <p class="muted">Klick halten, mit einem Ruck nach unten ziehen und loslassen: Der Ball entscheidet, ob du auf die Gästeliste rückst. Blaues Feld = Gewonnen, rotes Feld = Joker (nochmal drehen).</p>
</div>

<?php if ($radDbFehler): ?>
<div class="card">
    <div class="rad-sperrbox">⚠️ Datenbank-Fehler im Glücksrad</div>
    <p class="muted" style="word-break:break-all"><?= h($radDbFehler) ?></p>
    <p class="muted">Meist fehlt die Tabelle <strong>rad_drehungen</strong>: Bitte die aktuelle <strong>db.php</strong> hochladen und dann <a href="check.php">check.php</a> öffnen – sie legt fehlende Tabellen automatisch an.</p>
</div>
<?php endif; ?>

<?php if (!$u): ?>
    <div class="card">
        <p class="muted">Du musst eingeloggt sein, um drehen zu können.</p>
        <a class="btn" href="login.php">Jetzt einloggen</a>
    </div>
<?php else: ?>

<div class="card">
    <?php if (!$darf): ?>
        <div class="rad-sperrbox" id="rad-sperrbox"><?= h($grund) ?></div>
        <?php if ($sperre): ?>
            <p class="muted">Gesperrt bis: <strong id="rad-sperr-uhr"><?= h(date('H:i', strtotime((string)$sperre))) ?></strong> Uhr · Seite aktualisiert sich automatisch.</p>
        <?php endif; ?>
    <?php else: ?>
        <div class="rad-hinweis" id="rad-hinweis" hidden></div>
    <?php endif; ?>
    <div class="rad-bereich">
        <div class="rad-ladehinweis" id="rad-ladehinweis">🎡 Das Glücksrad wird geladen …<br><span class="muted">Bleibt dieser Text stehen, ist gaesteliste.js nicht auf dem Server oder der Browser-Cache ist alt (Hard-Refresh: Strg+F5).</span></div>
        <canvas id="rad-canvas" width="560" height="560"></canvas>
        <div class="rad-spannung" id="rad-spannung" hidden>
            <div class="rad-spannung-fuellung" id="rad-spannung-fuellung"></div>
            <span class="rad-spannung-label">↨ Spannung</span>
        </div>
    </div>
    <div class="rad-regler">
        <button class="btn small ghost" id="rad-sound-btn" type="button">🔊 Sound an</button>
        <label>Laufzeit-Faktor: <strong id="rad-laufzeit-wert"><?= h((string)$S['laufzeit']) ?></strong>×</label>
        <input type="range" id="rad-laufzeit" min="0.5" max="3" step="0.1" value="<?= h((string)$S['laufzeit']) ?>">
        <label>Zug-Intensität: <strong id="rad-sens-wert"><?= h((string)$S['empfindlichkeit']) ?></strong>×</label>
        <input type="range" id="rad-sens" min="0" max="2" step="0.1" value="<?= h((string)$S['empfindlichkeit']) ?>">
    </div>
    <div class="rad-ergebnis" id="rad-ergebnis" hidden></div>
</div>

<div class="card">
    <h3>🎫 Meine Freitritt-QRs</h3>
    <?php if (!$gewinne): ?>
        <p class="muted">Noch kein Gewinn. Der Freitritt-QR erscheint hier – und als schwebender Schein auf der Seite – sobald du im blauen Feld landest. Beim Einchecken einfach vorzeigen.</p>
    <?php else: ?>
        <table class="tabelle">
            <tr><th>Gewinn</th><th>Code</th><th>Gültig bis</th><th>QR</th></tr>
            <?php foreach ($gewinne as $g): ?>
            <tr>
                <td><?= h($g['titel']) ?></td>
                <td class="muted" style="word-break:break-all"><?= h($g['code']) ?></td>
                <td><?= h(date('d.m.Y H:i', strtotime((string)$g['verfaellt_am']))) ?></td>
                <td><button class="btn small" type="button" onclick="radZeigeQR(this.getAttribute('data-code'))" data-code="<?= h($g['code']) ?>">QR zeigen</button></td>
            </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="wk-overlay rad-qr-overlay" id="rad-qr-overlay" hidden>
    <div class="rad-qr-karte">
        <button class="btn small ghost" id="rad-qr-x" type="button">✕</button>
        <h3>🎟️ Freier Eintritt</h3>
        <p class="muted">Beim Einchecken an der Security vorzeigen lassen</p>
        <div class="qrbox"><div class="qr-code" id="rad-qr"></div></div>
        <p class="muted" style="word-break:break-all" id="rad-qr-code"></p>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/gh/davidshimjs/qrcodejs/qrcode.min.js"></script>
<script>
window.RAD_DARF = <?= $u && $darf ? 'true' : 'false' ?>;
window.RAD_STREAK = <?= (int)$streak ?>;
window.RAD_WIDERSTAND = <?= (float)$S['widerstand'] ?>;
window.RAD_AUSLAUF_W = <?= (float)$S['auslauf_widerstand'] ?>;
window.RAD_RADIUS = <?= (float)$S['radius'] ?>;
window.RAD_INNER = <?= (float)$S['inner_kreis'] ?>;
window.RAD_INNER_SPITZE = <?= (float)$S['innen_spitze'] ?>;
window.RAD_INNER_SPEICHE = <?= (float)$S['innen_speiche'] ?>;
window.RAD_KRANZ = <?= (float)$S['kranz'] ?>;
window.RAD_RAND_SPITZE = <?= (float)$S['rand_spitze'] ?>;
window.RAD_HALT = <?= (float)$S['halt'] ?>;
window.RAD_BALL = <?= (float)$S['ball_groesse'] ?>;
window.RAD_GRAV = <?= (float)$S['grav'] ?>;
window.RAD_START_W = <?= (float)$S['start_widerstand'] ?>;
window.RAD_ELAST = <?= (float)$S['elast'] ?>;
window.RAD_ELAST_FEIN = <?= (float)$S['elast_fein'] ?>;
window.RAD_GRUNDFARBE = '<?= h($K['grundfarbe']) ?>';
window.RAD_SEGMENTE = <?= json_encode($K['segmente'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
window.RAD_GESCHLECHT = '<?= $u ? h(strtolower((string)$u['geschlecht'])) : 'm' ?>';
window.RAD_SPERR_BIS = <?= $sperre ? "'" . h((string)$sperre) . "'" : 'null' ?>;
window.addEventListener('error', function (e) {
    var h = document.getElementById('rad-ladehinweis');
    if (h) {
        h.hidden = false;
        h.innerHTML = '⚠️ Fehler im Rad-Skript: ' + (e.message || 'unbekannt') + '<br><span class="muted">Bitte neue gaesteliste.js hochladen und Cache leeren (Strg+F5).</span>';
    }
});
</script>
<script src="gaesteliste.js?v=<?= filemtime(__DIR__ . '/gaesteliste.js') ?>"></script>
<?php include __DIR__ . '/footer.php'; ?>
