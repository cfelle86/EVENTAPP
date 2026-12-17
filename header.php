<?php
require_once __DIR__ . '/lib.php';

$base = $base ?? '';
$u = current_user();
$unread = 0;
if ($u) {
    $unread = unread_notification_count((int)$u['id']);
}
$flash = take_flash();
$activePage = $activePage ?? '';
$navItems = [
    'index' => ['index.php', '🏠 Start'],
    'radar' => ['radar.php', '🗺️ Mitfahr-Radar'],
    'qr' => ['qr.php', '💳 Bezahlen'],
    'guthaben' => ['guthaben.php', '💰 Guthaben'],
    'bonus' => ['bonus.php', '⭐ Bonus'],
    'karte' => ['getraenke.php', '🍹 Karte'],
    'playroom' => ['playroom.php', '🎮 Playroom'],
    'rad' => ['gaesteliste.php', '🎟 Gaesteliste'],
];
$goldModus = gold_aktiv($u);
$bonusPunkte = $u ? bonus_stand((int)$u['id']) : 0;
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(APP_NAME) ?><?= isset($pageTitle) ? ' – ' . h($pageTitle) : '' ?></title>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="<?= $base ?>style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
</head>
<body class="<?= $goldModus ? 'gold-modus' : '' ?>">
<header class="topbar">
    <a class="logo" href="<?= $base ?>index.php">🎉 <?= h(APP_NAME) ?></a>
    <div class="loginbox">
        <?php if ($u): ?>
            <span class="whoami" title="<?= h($u['username']) ?>"><?= $goldModus ? '👑 ' : '' ?><?= h(gender_age($u)) ?> · <?= h($u['vorname']) ?> · <strong><?= money((float)$u['guthaben']) ?></strong></span>
            <a class="btn small punkte-chip<?= $goldModus ? ' gold' : '' ?>" href="<?= $base ?>bonus.php" title="Deine Bonus-Punkte">⭐ <?= $bonusPunkte ?></a>
            <?php if ($goldModus): ?>
                <a class="btn small gold-chip" href="<?= $base ?>bonus.php">👑 noch <?= gold_tage_rest($u) ?> Tage</a>
            <?php endif; ?>
            <?php if ((int)$u['is_admin']): ?>
                <a class="btn small ghost" href="<?= $base ?>admin/index.php">⚙️ Admin</a>
            <?php endif; ?>
            <a class="btn small ghost" href="<?= $base ?>stoerung.php" title="Störung melden">🚨</a>
            <a class="btn small ghost" href="<?= $base ?>einstellungen.php">⚙️</a>
            <a class="btn small ghost" href="<?= $base ?>logout.php">Logout</a>
        <?php else: ?>
            <form method="post" action="<?= $base ?>login.php" class="inline-login">
                <input type="text" name="username" placeholder="Benutzername" required>
                <input type="password" name="passwort" placeholder="Passwort" required>
                <button class="btn small" type="submit">Login</button>
            </form>
        <?php endif; ?>
    </div>
</header>
<?php
$sperre = sperre_aktiv($u);
if ($sperre && ($activePage ?? '') !== 'einstellungen'):
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(APP_NAME) ?> – Konto gesperrt</title>
<link rel="stylesheet" href="<?= $base ?>style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body style="background:#000;min-height:100vh;display:flex;align-items:center;justify-content:center">
<div class="sperre-box">
    <h1>🚫 Konto gesperrt</h1>
    <p class="sperre-count" id="sperre-count"><?= h(sperre_rest_text($sperre['bis'])) ?></p>
    <?php if ($sperre['grund'] !== ''): ?><p class="sperre-grund">Grund: <?= h($sperre['grund']) ?></p><?php endif; ?>
    <p>Gesperrt bis: <strong><?= h(date('d.m.Y H:i', strtotime($sperre['bis']))) ?> Uhr</strong></p>
    <p class="muted">Während der Sperre ist die App komplett schwarz. Deine Daten, dein Guthaben und deine Einstellungen bleiben unverändert verfügbar.</p>
    <a class="btn" href="<?= $base ?>einstellungen.php">⚙️ Einstellungen & Daten</a>
</div>
<script>
(function () {
    var bis = <?= json_encode($sperre['bis']) ?>;
    function tick() {
        var rest = new Date(bis.replace(' ', 'T')) - new Date();
        if (rest <= 0) { location.reload(); return; }
        var t = Math.floor(rest / 86400000) + ' Tage, ' + Math.floor((rest % 86400000) / 3600000) + ' Std., ' + Math.floor((rest % 3600000) / 60000) + ' Min.';
        var el = document.getElementById('sperre-count');
        if (el) el.textContent = t;
        setTimeout(tick, 30000);
    }
    tick();
})();
</script>
</body>
</html>
<?php exit; endif; ?>
<?php
if ($u && empty($_SESSION['oeffnung_gezahlt'])) {
    $_SESSION['oeffnung_gezahlt'] = 1;
    db()->prepare('UPDATE users SET oeffnungs_zaehler = COALESCE(oeffnungs_zaehler, 0) + 1 WHERE id = ?')->execute([(int)$u['id']]);
    $st = db()->prepare('SELECT COALESCE(oeffnungs_zaehler, 0) AS z FROM users WHERE id = ?');
    $st->execute([(int)$u['id']]);
    $oeffnungsZaehler = (int)$st->fetch()['z'];
    $umfrageZeigen = ($oeffnungsZaehler % umfrage_intervall()) === 0 ? 1 : 0;
} else {
    $umfrageZeigen = 0;
}
$lootAnim = loot_anim_aktiv() ? 1 : 0;
?>
<script>
window.LOOT_ANIM = <?= $lootAnim ?>;
</script>
<?php if ($umfrageZeigen): ?>
<div id="umfrage-overlay" class="umfrage-overlay" hidden>
    <div class="umfrage-box">
        <h3>⚡ Schnelle Fragen</h3>
        <p class="muted">Hilf uns, die Party besser zu machen – jede Frage nur einmal, alles anonym ausgewertet.</p>
        <div id="umfrage-fragen"></div>
        <div style="display:flex;gap:10px;margin-top:14px">
            <button class="btn" id="umfrage-send">Absenden</button>
            <button class="btn ghost" id="umfrage-skip">Später</button>
        </div>
    </div>
</div>
<script>
(function () {
    var ov = document.getElementById('umfrage-overlay');
    if (!ov) return;
    fetch('<?= $base ?>api_umfrage.php?action=holen', { cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
            if (!j || !j.ok || !j.zeigen || !j.fragen.length) return;
            var holder = document.getElementById('umfrage-fragen');
            holder.innerHTML = '';
            j.fragen.forEach(function (f) {
                var div = document.createElement('div');
                div.className = 'umfrage-frage';
                div.dataset.frage = f.id;
                var label = document.createElement('label');
                label.textContent = f.frage;
                div.appendChild(label);
                if (f.typ === 'auswahl' && f.optionen.length) {
                    var sel = document.createElement('select');
                    sel.className = 'umfrage-feld';
                    var opt0 = document.createElement('option');
                    opt0.value = ''; opt0.textContent = '– bitte wählen –';
                    sel.appendChild(opt0);
                    f.optionen.forEach(function (o) {
                        var opt = document.createElement('option');
                        opt.value = o; opt.textContent = o;
                        sel.appendChild(opt);
                    });
                    div.appendChild(sel);
                } else {
                    var inp = document.createElement('input');
                    inp.type = 'text';
                    inp.className = 'umfrage-feld';
                    inp.maxLength = 200;
                    inp.placeholder = 'Deine Antwort …';
                    div.appendChild(inp);
                }
                holder.appendChild(div);
            });
            ov.hidden = false;
        })
        .catch(function () {});
    document.getElementById('umfrage-skip').addEventListener('click', function () { ov.hidden = true; });
    document.getElementById('umfrage-send').addEventListener('click', function () {
        var daten = [];
        ov.querySelectorAll('.umfrage-frage').forEach(function (div) {
            var feld = div.querySelector('.umfrage-feld');
            var wert = (feld.value || '').trim();
            if (wert !== '') daten.push({ frage: parseInt(div.dataset.frage, 10), antwort: wert });
        });
        if (!daten.length) { ov.hidden = true; return; }
        var fd = new FormData();
        fd.set('action', 'antworten');
        fd.set('daten', JSON.stringify(daten));
        fetch('<?= $base ?>api_umfrage.php', { method: 'POST', body: fd })
            .then(function () { ov.hidden = true; })
            .catch(function () { ov.hidden = true; });
    });
})();
</script>
<?php endif; ?>
<?php if ($flash): ?>
    <div class="flash <?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div>
<?php endif; ?>
<main class="page">
