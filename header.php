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
<?php if ($flash): ?>
    <div class="flash <?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div>
<?php endif; ?>
<main class="page">
