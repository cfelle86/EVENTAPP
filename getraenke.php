<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Getränkekarte';
$activePage = 'karte';
$u = current_user();
if (!$u) {
    header('Location: login.php');
    exit;
}
gutscheine_settle();
getraenke_seed();
$alle = getraenke_alle(true);
$nachKategorie = [];
foreach ($alle as $g) {
    $nachKategorie[$g['kategorie']][] = $g;
}
$kategorien = [
    'softdrinks' => ['🥤', 'Softdrinks'],
    'bier' => ['🍺', 'Bier'],
    'wasser' => ['💧', 'Wasser'],
    'cocktails' => ['🍹', 'Cocktails'],
    'energy' => ['⚡', 'Energy'],
    'sekt' => ['🍾', 'Sekt'],
    'sonstiges' => ['🧊', 'Sonstiges'],
];
include __DIR__ . '/header.php';
?>
<div class="page-head">
    <h1>🍹 Getränkekarte</h1>
    <p class="muted">Bestelle an der Bar per App – direkt vom Guthaben oder per EC-Karte an der Kasse.</p>
</div>

<?php foreach ($nachKategorie as $kat => $liste): $meta = $kategorien[$kat] ?? ['🧊', ucfirst($kat)]; ?>
<div class="card">
    <h3><?= $meta[0] ?> <?= h($meta[1]) ?></h3>
    <div class="getraenke-grid">
        <?php foreach ($liste as $g): ?>
        <div class="getraenk-tile">
            <span class="g-emoji"><?= h($g['emoji']) ?></span>
            <strong><?= h($g['name']) ?></strong>
            <small class="muted"><?= h($g['groesse']) ?></small>
            <span class="g-preis"><?= money((float)$g['preis']) ?></span>
            <div class="g-aktionen">
                <button class="btn small g-minus" data-id="<?= (int)$g['id'] ?>" type="button">−</button>
                <span class="g-anzahl" data-anz="<?= (int)$g['id'] ?>">0</span>
                <button class="btn small g-plus" data-id="<?= (int)$g['id'] ?>" type="button">+</button>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>

<div class="warenkorb-leiste" id="wk-leiste" hidden>
    <span id="wk-text">0 Getränke · 0,00 €</span>
    <button class="btn" id="wk-btn" type="button">🛒 Zur Kasse</button>
</div>

<div class="wk-overlay" id="tip-overlay" hidden>
    <div class="wk-karte">
        <h3>Trinkgeld für die Bar?</h3>
        <p class="muted" id="tip-summe"></p>
        <div class="tip-buttons">
            <button class="btn ghost tip-btn" data-p="0" type="button">Nein</button>
            <button class="btn tip-btn" data-p="2" type="button">2%</button>
            <button class="btn tip-btn" data-p="3" type="button">3%</button>
            <button class="btn tip-btn" data-p="5" type="button">5%</button>
            <button class="btn tip-btn" data-p="7" type="button">7%</button>
        </div>
    </div>
</div>

<div class="wk-overlay" id="pay-overlay" hidden>
    <div class="wk-karte">
        <h3>Zahlungsart</h3>
        <p class="muted" id="pay-summe"></p>
        <button class="btn" id="pay-guthaben" type="button">💰 Mit Guthaben zahlen</button>
        <button class="btn ghost" id="pay-ec" type="button">💳 Mit EC-Karte an der Kasse</button>
        <button class="btn ghost" id="pay-cancel" type="button">Abbrechen</button>
    </div>
</div>

<div class="wk-overlay" id="qr-overlay" hidden>
    <div class="wk-karte">
        <h3 id="qr-titel">Deine Bestellung</h3>
        <div class="qrbox"><div class="qr-code" id="bestell-qr"></div></div>
        <p class="muted" id="qr-info">An den Scanner an der Bar halten.</p>
        <p class="muted" style="word-break:break-all" id="qr-code-text"></p>
        <button class="btn ghost" id="qr-close" type="button">Fertig</button>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/gh/davidshimjs/qrcodejs/qrcode.min.js"></script>
<script>window.MFR_GETRAENKE=<?= json_encode(array_map(fn($g) => ['id' => (int)$g['id'], 'name' => $g['name'], 'preis' => (float)$g['preis'], 'emoji' => $g['emoji']], $alle)) ?>;window.MFR_GUTHABEN=<?= json_encode((float)$u['guthaben']) ?>;</script>
<script src="<?= $base ?>getraenke.js?v=<?= filemtime(__DIR__ . '/getraenke.js') ?>"></script>
<?php include __DIR__ . '/footer.php'; ?>
