<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Personenschranke & Störungen';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'einstellungen') {
        set_setting('schranke_aktiv', isset($_POST['aktiv']) ? '1' : '0');
        set_setting('schranke_zonen', trim($_POST['zonen'] ?? ''));
        set_flash('Einstellungen gespeichert.');
        header('Location: schranke.php');
        exit;
    } elseif ($action === 'stoerungen_loeschen') {
        db()->exec('DELETE FROM stoerungen');
        set_flash('Alle Störungsmeldungen gelöscht.');
        header('Location: schranke.php');
        exit;
    }
}

$aktiv = schranke_aktiv();
$zonen = schranke_zonen();
$imHaus = noch_im_haus();
$cluster = stoerung_cluster(120);
$slots = stoerung_slots_heute();
$maxCluster = 0;
foreach ($cluster as $c) { $maxCluster = max($maxCluster, (int)$c['c']); }

include __DIR__ . '/../header.php';
?>

<h1>🚧 Personenschranke & Störungen</h1>

<div class="card" style="max-width:680px">
    <h3>⚙️ Schranke-Modus (Reverse-Check-out)</h3>
    <p class="muted">Wenn aktiv: Alle Gäste sehen auf ihrer Bezahlen-Seite zusätzlich einen <strong>Ausgangs-QR</strong>. Wer rausgeht, wird an der Ausgangs-Schranke gescannt. Die Liste „Noch im Haus" zeigt dann alle Check-ins ohne Check-out – der Störenfried ist die Person, die nie durch die Schranke geht.</p>
    <form method="post" action="schranke.php">
        <input type="hidden" name="action" value="einstellungen">
        <label style="display:block;margin-bottom:10px"><input type="checkbox" name="aktiv" value="1" <?= $aktiv ? 'checked' : '' ?> style="width:auto"> Schranke-Modus aktiv (Ausgangs-QR + Check-out-Scans)</label>
        <label class="fld">Zonen (durch Komma getrennt – für Störungsmeldungen)</label>
        <input type="text" name="zonen" value="<?= h(implode(', ', $zonen)) ?>" style="width:100%">
        <p class="muted small">z. B. Kasse, Dancefloor, Balkon, WC, Biergarten, Eingang – Gäste tippen beim „🚨 Störung melden" auf eine Zone.</p>
        <div style="height:10px"></div>
        <button class="btn" type="submit">Speichern</button>
    </form>
</div>

<div class="card" style="max-width:980px;margin-top:18px">
    <h3>🚨 Störungs-Hotspots (letzte 2 Stunden)</h3>
    <?php if (!$zonen): ?>
        <p class="muted">Keine Zonen definiert.</p>
    <?php else: ?>
        <div class="hotspot-grid">
            <?php $zaehler = [];
            foreach ($cluster as $c) { $zaehler[$c['zone']] = (int)$c['c']; }
            foreach ($zonen as $zone):
                $n = $zaehler[$zone] ?? 0;
                $anteil = $maxCluster > 0 ? $n / $maxCluster : 0;
                $farbe = $n === 0 ? '#2a3042' : ($anteil < 0.34 ? '#7a5c00' : ($anteil < 0.67 ? '#a33a00' : '#c4001d'));
            ?>
                <div class="hotspot-zone" style="background:<?= $farbe ?>;<?= $n > 0 ? 'animation:hotspot-pulse 1.2s infinite;' : '' ?>">
                    <div class="hotspot-name"><?= h($zone) ?></div>
                    <div class="hotspot-count"><?= $n ?> Meldung<?= $n === 1 ? '' : 'en' ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="muted small">Rot blinkend = viele Meldungen in kurzer Zeit. Meldungen sind anonym (nur Zone + Uhrzeit, keine Namen).</p>
    <?php endif; ?>

    <?php if ($slots): ?>
        <h3 style="margin-top:18px">Verlauf heute (30-Minuten-Slots)</h3>
        <div class="table-wrap">
            <table class="list">
                <tr><th>Uhrzeit</th><th>Zone</th><th>Meldungen</th></tr>
                <?php foreach ($slots as $slot):
                    $start = sprintf('%02d:%02d', (int)$slot['stunde'], ((int)$slot['drittel']) * 30);
                    $ende = sprintf('%02d:%02d', (int)$slot['stunde'] + (intdiv(((int)$slot['drittel']) * 30 + 30, 60)), (((int)$slot['drittel']) * 30 + 30) % 60);
                ?>
                    <tr>
                        <td><?= $start ?>–<?= $ende ?></td>
                        <td><?= h($slot['zone']) ?></td>
                        <td><strong><?= (int)$slot['c'] ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php else: ?>
        <p class="muted" style="margin-top:12px">Heute noch keine Störungsmeldungen.</p>
    <?php endif; ?>
    <form method="post" action="schranke.php" style="margin-top:12px" onsubmit="return confirm('Alle Störungsmeldungen wirklich löschen?')">
        <input type="hidden" name="action" value="stoerungen_loeschen">
        <button class="btn small danger" type="submit">🗑 Alle Meldungen löschen</button>
    </form>
</div>

<div class="card" style="max-width:980px;margin-top:18px">
    <h3>📍 Noch im Haus (<?= count($imHaus) ?>)</h3>
    <p class="muted">Check-in heute (Ticket-Einlösung) minus Ausgangs-Scans. Der Störenfried, den Security vorführt, ist die Person aus dieser Liste, die nie durch die Ausgangs-Schranke geht.</p>
    <?php if (!$imHaus): ?>
        <p class="muted">Niemand – alle, die heute reinkamen, sind wieder rausgescannt (oder es gab noch keine Check-ins).</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="list">
                <tr><th>Person</th><th>App-Name</th><th>Ticket</th><th>Check-in</th><th>Adresse</th></tr>
                <?php foreach ($imHaus as $p): ?>
                    <tr>
                        <td><strong><?= h(gender_age($p)) ?> <?= h($p['vorname'] . ' ' . $p['nachname']) ?></strong></td>
                        <td class="muted"><?= h($p['username']) ?></td>
                        <td><?= h((string)($p['typ_name'] ?? 'Ticket')) ?></td>
                        <td class="muted"><?= h(substr((string)$p['checkin_am'], 11, 5)) ?> Uhr</td>
                        <td class="muted"><a href="https://www.openstreetmap.org/search?query=<?= urlencode(trim(($p['strasse'] ?? '') . ' ' . ($p['hausnummer'] ?? '') . ', ' . ($p['plz'] ?? '') . ' ' . ($p['ort'] ?? ''))) ?>" target="_blank" rel="noopener"><?= h(($p['strasse'] ?? '') . ' ' . ($p['hausnummer'] ?? '') . ', ' . ($p['plz'] ?? '') . ' ' . ($p['ort'] ?? '')) ?></a></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
