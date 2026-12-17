<?php
$base = $base ?? '';
$uVerfall = current_user();
if ($uVerfall) {
    gewinne_settle((int)$uVerfall['id']);
    $verfallListe = [];
    foreach (gewinne_offen((int)$uVerfall['id']) as $g) {
        $verfallListe[] = [
            'id' => (int)$g['id'],
            'art' => $g['art'],
            'betrag' => (float)$g['betrag'],
            'verfaellt' => $g['verfaellt_am'],
            'erstellt' => $g['created_at'],
        ];
    }
}
?>
<nav class="bottomnav">
    <?php
    $uNav = current_user();
    $badge = $uNav ? unread_notification_count((int)$uNav['id']) : 0;
    foreach ($navItems ?? [] as $key => $item): ?>
        <a class="navbtn <?= $activePage === $key ? 'active' : '' ?>" href="<?= $base . $item[0] ?>">
            <?= $item[1] ?>
            <?php if ($key === 'index' && $badge > 0): ?>
                <span class="badge"><?= $badge ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>
<?php
$paketOverlay = null;
if (!empty($uVerfall)) {
    $paketOverlay = geburtstag_paket_fuer_user((int)$uVerfall['id']);
}
?>
<?php if ($paketOverlay): ?>
<button class="paket-btn" id="paket-btn" type="button" title="Mein Party-Paket">🎂 Paket</button>
<div class="paket-overlay" id="paket-overlay">
    <div class="paket-karte">
        <button class="paket-x" id="paket-x" type="button">✕</button>
        <h3>🎂 <?= $paketOverlay['rolle'] === 'kind' ? 'Mein Geburtstags-Paket' : 'Einladung: Geburtstags-Paket von ' . h((string)$paketOverlay['kind_vorname']) ?></h3>
        <?php if ($paketOverlay['rolle'] === 'gast'): ?>
            <p class="muted">Status: <?= $paketOverlay['gast_status'] === 'angenommen' ? '✅ Zusage – du bist dabei!' : '⏳ Einladung offen – <a href="' . $base . 'geburtstag.php">jetzt antworten</a>' ?></p>
        <?php else: ?>
            <p class="muted"><?= $paketOverlay['event_titel'] ? h((string)$paketOverlay['event_titel']) . ' · ' : '' ?>gültig bis <?= h(date('d.m.Y', strtotime((string)$paketOverlay['gueltig_bis']))) ?></p>
        <?php endif; ?>
        <div class="qrbox"><div class="qr-code" id="paketqr"></div><div class="label">Am Eingang zusammen mit der Gruppe scannen lassen</div></div>
        <p class="muted" style="word-break:break-all">MFR-BDAY:<?= (int)$paketOverlay['id'] ?>:<?= h($paketOverlay['qr_token']) ?></p>
        <a class="btn ghost" href="<?= $base ?>geburtstag.php">Details & Freunde verwalten</a>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/gh/davidshimjs/qrcodejs/qrcode.min.js"></script>
<script>
(function () {
    var btn = document.getElementById('paket-btn');
    var ov = document.getElementById('paket-overlay');
    var offen = false;
    btn.onclick = function () {
        offen = !offen;
        ov.classList.toggle('sichtbar', offen);
        if (offen && !btn._qr) {
            new QRCode(document.getElementById('paketqr'), { text: 'MFR-BDAY:<?= (int)$paketOverlay['id'] ?>:<?= h($paketOverlay['qr_token']) ?>', width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M });
            btn._qr = true;
        }
    };
    document.getElementById('paket-x').onclick = function () { offen = false; ov.classList.remove('sichtbar'); };
})();
</script>
<?php endif; ?>

<?php
$playS = null;
$playPopupZeigen = false;
if (!empty($uVerfall)) {
    $playS = play_settings();
    if ($playS['aktiv']) {
        $playPopupZeigen = empty($_COOKIE['mfr_play_popup']);
    }
}
?>
<?php if (!empty($uVerfall)): ?>
<button class="scheine-dock-toggle" id="scheine-dock-toggle" type="button" title="Meine Gutscheine">🎟️</button>
<script src="https://cdn.jsdelivr.net/gh/davidshimjs/qrcodejs/qrcode.min.js"></script>
<script>window.LOOT_ANIM = <?= loot_anim_aktiv() ? '1' : '0' ?>;</script>
<script src="<?= $base ?>gutscheine.js?v=<?= filemtime(__DIR__ . '/gutscheine.js') ?>"></script>
<?php endif; ?>
<?php if ($playPopupZeigen && $playS): ?>
<div class="wk-overlay" id="play-popup" hidden>
    <div class="wk-karte play-popup-karte">
        <h3>🎮 Lust auf ein kurzes Spiel?</h3>
        <p>Nur 2 Minuten gegen jemand anderen – bei einem Sieg bekommst du einen Getränkegutschein im Wert von <strong><?= money($playS['wert']) ?></strong>!</p>
        <a class="btn" href="<?= $base ?>playroom.php">Jetzt spielen! 🚀</a>
        <button class="btn ghost" id="play-popup-spater" type="button">Später vielleicht</button>
    </div>
</div>
<script>
(function () {
    var sek = <?= (int)$playS['popup_sek'] ?>;
    setTimeout(function () {
        var el = document.getElementById('play-popup');
        if (!el) return;
        el.hidden = false;
        document.getElementById('play-popup-spater').onclick = function () {
            el.hidden = true;
            document.cookie = 'mfr_play_popup=1; path=/; max-age=21600';
        };
    }, sek * 1000);
})();
</script>
<?php endif; ?>
<?php if (!empty($uVerfall) && !empty($verfallListe)): ?>
<script>window.MFR_GEWINNE=<?= json_encode(array_values($verfallListe)) ?>;window.MFR_JETZT=<?= json_encode(date('Y-m-d H:i:s')) ?>;window.MFR_BASE=<?= json_encode($base) ?>;</script>
<script src="<?= $base ?>verfall.js?v=<?= filemtime(__DIR__ . '/verfall.js') ?>"></script>
<?php endif; ?>
</body>
</html>
