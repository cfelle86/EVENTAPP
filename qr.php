<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Bezahlen';
$activePage = 'qr';
$u = require_login();

$st = db()->prepare('SELECT * FROM rides WHERE mitfahrer_id = ? AND status IN (?, ?) ORDER BY id DESC LIMIT 1');
$st->execute([(int)$u['id'], 'reserviert', 'unterwegs']);
$ride = $st->fetch();

gewinne_settle((int)$u['id']);
$offeneGewinne = gewinne_offen((int)$u['id']);
$freikarte = null;
foreach ($offeneGewinne as $g) {
    if ($g['art'] === 'freikarte' && $g['code']) { $freikarte = $g; break; }
}

$payCode = 'MFR-PAY:' . $u['id'] . ':' . $u['qr_token'];
$rideCode = $ride ? 'MFR-RIDE:' . $ride['id'] . ':' . $ride['qr_token'] : null;
$ticket = null;
foreach (tickets_meine((int)$u['id']) as $t) {
    if ($t['status'] === 'gueltig') { $ticket = $t; break; }
}
$ticketCode = $ticket ? 'MFR-TICKET:' . $ticket['id'] . ':' . $ticket['qr_token'] : null;
$ausgangCode = schranke_aktiv() ? 'MFR-OUT:' . $u['id'] . ':' . $u['qr_token'] : null;
$goldCode = gold_aktiv($u) ? 'MFR-GOLD:' . $u['id'] . ':' . $u['qr_token'] : null;
$giftCodes = [];
foreach (bonus_geschenke_fuer((int)$u['id'], 10) as $g) {
    if ($g['status'] === 'geoeffnet') {
        $giftCodes[] = ['id' => (int)$g['id'], 'titel' => $g['titel'], 'code' => 'MFR-GIFT:' . $g['id'] . ':' . $g['qr_token']];
    }
}

include __DIR__ . '/header.php';
?>

<div class="card center" style="max-width:520px;margin:0 auto">
    <h2>💳 Bezahlen an der Theke</h2>
    <p class="muted">Guthaben: <strong><?= money((float)$u['guthaben']) ?></strong></p>
    <div class="qrbox">
        <div class="qr-code" id="payqr"></div>
        <div class="label">Vom Kassenpersonal scannen lassen</div>
    </div>
    <p class="muted" style="margin-top:12px;word-break:break-all"><?= h($payCode) ?></p>
</div>

<?php if ($freikarte): ?>
    <div class="card center" style="max-width:520px;margin:18px auto 0">
        <h2>🎟️ Meine Freikarte</h2>
        <p class="muted">Gewonnen bei: <strong><?= h($freikarte['titel'] ?? 'Aktion') ?></strong></p>
        <div class="qrbox">
            <div class="qr-code" id="freeqr"></div>
            <div class="label">An der Kasse einlösen – nur einmal gültig</div>
        </div>
        <?php if ($freikarte['verfaellt_am']): ?><p class="muted warn">⏳ gültig bis <?= h(substr((string)$freikarte['verfaellt_am'], 5, 11)) ?></p><?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($offeneGewinne && !$freikarte): ?>
    <div class="card" style="max-width:520px;margin:18px auto 0">
        <h3>🎯 Offene Gewinne</h3>
        <div class="gewinn-liste">
            <?php foreach ($offeneGewinne as $g): ?>
                <span class="gewinn-chip"><?= $g['art'] === 'freikarte' ? '🎟️ Freikarte' : '💶 ' . money((float)$g['betrag']) ?> · <?= h($g['titel'] ?? '') ?><?= $g['verfaellt_am'] ? ' · bis ' . h(substr((string)$g['verfaellt_am'], 11, 5)) . ' Uhr' : '' ?></span>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($rideCode): ?>
    <div class="card center" style="max-width:520px;margin:18px auto 0">
        <h2>🚗 Meine Mitfahrt</h2>
        <p class="muted">Zeige diesen Code dem Fahrer beim Einstieg (Scan 1) und bei der Ankunft (Scan 2).</p>
        <div class="qrbox">
            <div class="qr-code" id="rideqr"></div>
            <div class="label">Fahrten-QR</div>
        </div>
        <p class="muted" style="margin-top:12px;word-break:break-all"><?= h($rideCode) ?></p>
    </div>
<?php endif; ?>

<?php if ($ticket): ?>
    <div class="card center" style="max-width:520px;margin:18px auto 0">
        <h2>🎟️ Mein Ticket: <?= h($ticket['typ_name'] ?? 'Ticket') ?></h2>
        <p class="muted"><?= $ticket['event_titel'] ? h($ticket['event_titel']) . ' · ' : '' ?><?= (float)$ticket['preis_bezahlt'] > 0 ? 'Bezahlt: ' . money((float)$ticket['preis_bezahlt']) : 'Kostenlos' ?><?= $ticket['einlass_bis'] ? ' · ⏰ Einlass nur bis ' . h($ticket['einlass_bis']) . ' Uhr' : '' ?></p>
        <div class="qrbox">
            <div class="qr-code" id="ticketqr"></div>
            <div class="label">Am Eingang scannen lassen – nur einmal gültig</div>
        </div>
        <p class="muted" style="margin-top:12px;word-break:break-all"><?= h($ticketCode) ?></p>
    </div>
<?php endif; ?>

<?php if ($goldCode): ?>
    <div class="card center gold-card" style="max-width:520px;margin:18px auto 0">
        <h2>👑 Gold-Card</h2>
        <p class="muted">Noch <strong><?= gold_tage_rest($u) ?> Tage</strong> freier Einlass – zeig diesen Code am Eingang.</p>
        <div class="qrbox">
            <div class="qr-code" id="goldqr"></div>
            <div class="label">Gold-QR</div>
        </div>
    </div>
<?php endif; ?>

<?php foreach ($giftCodes as $gc): ?>
    <div class="card center" style="max-width:520px;margin:18px auto 0">
        <h2>🎁 Geschenk: <?= h($gc['titel']) ?></h2>
        <p class="muted">An der Theken-Kasse einlösen lassen.</p>
        <div class="qrbox">
            <div class="qr-code" id="giftqr<?= $gc['id'] ?>"></div>
            <div class="label">Geschenk-QR</div>
        </div>
    </div>
<?php endforeach; ?>

<?php if ($ausgangCode): ?>
    <div class="card center" style="max-width:520px;margin:18px auto 0">
        <h2>🚪 Ausgang / Check-out</h2>
        <p class="muted">Zeige diesen Code beim Verlassen der Location an der Ausgangs-Schranke.</p>
        <div class="qrbox">
            <div class="qr-code" id="ausgangqr"></div>
            <div class="label">Ausgangs-QR</div>
        </div>
        <p class="muted" style="margin-top:12px;word-break:break-all"><?= h($ausgangCode) ?></p>
    </div>
<?php endif; ?>

<div class="card" style="max-width:520px;margin:18px auto 0">
    <h3>So funktioniert's</h3>
    <p class="muted">1. Guthaben aufladen (Guthaben-Seite) → 2. QR an der Kasse scannen lassen → Betrag wird direkt vom Guthaben abgebucht. Das Guthaben ist nicht auszahlbar.</p>
</div>

<script src="https://cdn.jsdelivr.net/gh/davidshimjs/qrcodejs/qrcode.min.js"></script>
<script>
new QRCode(document.getElementById('payqr'), { text: <?= json_encode($payCode) ?>, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
<?php if ($freikarte): ?>
new QRCode(document.getElementById('freeqr'), { text: <?= json_encode($freikarte['code']) ?>, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
<?php endif; ?>
<?php if ($rideCode): ?>
new QRCode(document.getElementById('rideqr'), { text: <?= json_encode($rideCode) ?>, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
<?php endif; ?>
<?php if ($ticketCode): ?>
new QRCode(document.getElementById('ticketqr'), { text: <?= json_encode($ticketCode) ?>, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
<?php endif; ?>
<?php if ($ausgangCode): ?>
new QRCode(document.getElementById('ausgangqr'), { text: <?= json_encode($ausgangCode) ?>, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
<?php endif; ?>
<?php if ($goldCode): ?>
new QRCode(document.getElementById('goldqr'), { text: <?= json_encode($goldCode) ?>, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
<?php endif; ?>
<?php foreach ($giftCodes as $gc): ?>
new QRCode(document.getElementById('giftqr<?= $gc['id'] ?>'), { text: <?= json_encode($gc['code']) ?>, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
<?php endforeach; ?>
</script>

<?php include __DIR__ . '/footer.php'; ?>
