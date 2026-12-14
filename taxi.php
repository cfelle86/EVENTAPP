<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Partytaxi';
$activePage = 'taxi';
$u = require_login();
$S = taxi_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'buchen') {
        $r = taxi_tour_buchen($u, $_POST['richtung'] ?? '', $_POST['slot'] ?? '', (int)($_POST['zusatz'] ?? 0), $S);
        set_flash($r['msg'], $r['ok'] ? 'ok' : 'error');
    } elseif ($action === 'storno') {
        $r = taxi_buchung_stornieren((int)($_POST['buchung_id'] ?? 0), (int)$u['id'], $S);
        set_flash($r['msg'], $r['ok'] ? 'ok' : 'error');
    }
    header('Location: taxi.php');
    exit;
}

$adrVollkommen = trim((string)$u['strasse']) !== '' && trim((string)$u['plz']) !== '' && (float)$u['lat'] !== 0.0;
$berechtigt = taxi_5050_berechtigt($u, $S);

$st = db()->prepare("SELECT b.*, t.richtung, t.slot_start, t.status AS tour_status, t.km
    FROM taxi_buchungen b JOIN taxi_touren t ON t.id = b.tour_id
    WHERE b.user_id = ? AND b.status IN ('gebucht','abgerechnet') ORDER BY t.slot_start ASC");
$st->execute([(int)$u['id']]);
$meine = $st->fetchAll();

$stornoHinweis = (int)$S['storno_frist_h'] > 0
    ? ' Nach der Frist (' . (int)$S['storno_frist_h'] . ' h vor Abfahrt) fällt eine Gebühr von ' . money((float)$S['storno_gebuehr']) . ' an.'
    : '';
$belegung = [];
$st = db()->prepare("SELECT t.id, t.richtung, t.slot_start, SUM(b.personen) AS plaetze
    FROM taxi_touren t JOIN taxi_buchungen b ON b.tour_id = t.id AND b.status IN ('gebucht','abgerechnet')
    WHERE t.status IN ('offen','bestaetigt') GROUP BY t.id");
$st->execute();
foreach ($st->fetchAll() as $row) {
    $belegung[$row['richtung'] . '|' . date('H:i', strtotime((string)$row['slot_start']))] = (int)$row['plaetze'];
}

include __DIR__ . '/header.php';
?>

<h1>🚕 Partytaxi</h1>
<p class="muted">Gemeinsam im Taxi oder Bus-Shuttle zur Party und sicher nach Hause. Du buchst einen 30-Minuten-Korridor – das System plant die optimale Rundtour an allen Abholpunkten und rechnet die km automatisch.</p>

<?php if (!$S['aktiv']): ?>
    <div class="card"><p class="muted">Das Partytaxi ist aktuell deaktiviert.</p></div>
<?php elseif (!$adrVollkommen): ?>
    <div class="card"><p class="warn">⚠️ Für die Abholung brauchen wir deine vollständige Adresse (Straße, PLZ, Ort) – bitte unter ⚙️ Einstellungen ergänzen.</p></div>
<?php else: ?>
    <div class="card">
        <h3>50/50-Taxi (Landkreis Dingolfing-Landau)</h3>
        <?php if ($berechtigt): ?>
            <p>✅ Du bist als <strong>50/50-berechtigt</strong> hinterlegt (<?= (int)$S['alter_min'] ?>–<?= (int)$S['alter_max'] ?> Jahre, Landkreis-PLZ). Nach der Fahrt bekommst du <strong>50 % deiner Taxikosten zurück</strong>, sobald der Gutschein bestätigt wurde.</p>
        <?php else: ?>
            <p class="muted">Du bist aktuell nicht 50/50-berechtigt (Voraussetzung: Gutschein-Flag in deinen Daten, <?= (int)$S['alter_min'] ?>–<?= (int)$S['alter_max'] ?> Jahre, PLZ im Landkreis). Du kannst trotzdem mitfahren, zahlst dann deinen vollen Anteil.</p>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-top:16px">
        <h3>➡️ Hinfahrt zum Event (<?= h($S['hin_von']) ?>–<?= h($S['hin_bis']) ?> Uhr)</h3>
        <div class="slot-grid">
            <?php foreach (taxi_slots('hin', $S) as $slot): $belegt = $belegung['hin|' . $slot] ?? 0; $voll = $belegt >= $S['plaetze_bus']; ?>
                <form method="post" action="taxi.php" class="slot-box <?= $voll ? 'slot-voll' : '' ?>">
                    <input type="hidden" name="action" value="buchen">
                    <input type="hidden" name="richtung" value="hin">
                    <input type="hidden" name="slot" value="<?= h($slot) ?>">
                    <div class="slot-zeit"><?= h($slot) ?></div>
                    <div class="muted small"><?= $belegt ?>/<?= (int)$S['plaetze_bus'] ?> Plätze</div>
                    <?php if (!$voll): ?>
                        <select name="zusatz">
                            <?php for ($i = 0; $i <= min(3, $S['plaetze_bus'] - $belegt - 1); $i++): ?>
                                <option value="<?= $i ?>"><?= $i === 0 ? 'nur ich' : '+' . $i . ' Freunde' ?></option>
                            <?php endfor; ?>
                        </select>
                        <button class="btn small" type="submit">Buchen</button>
                    <?php else: ?>
                        <div class="small">voll</div>
                    <?php endif; ?>
                </form>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card" style="margin-top:16px">
        <h3>⬅️ Rückfahrt (<?= h($S['rueck_von']) ?>–<?= h($S['rueck_bis']) ?> Uhr)</h3>
        <div class="slot-grid">
            <?php foreach (taxi_slots('rueck', $S) as $slot): $belegt = $belegung['rueck|' . $slot] ?? 0; $voll = $belegt >= $S['plaetze_bus']; ?>
                <form method="post" action="taxi.php" class="slot-box <?= $voll ? 'slot-voll' : '' ?>">
                    <input type="hidden" name="action" value="buchen">
                    <input type="hidden" name="richtung" value="rueck">
                    <input type="hidden" name="slot" value="<?= h($slot) ?>">
                    <div class="slot-zeit"><?= h($slot) ?></div>
                    <div class="muted small"><?= $belegt ?>/<?= (int)$S['plaetze_bus'] ?> Plätze</div>
                    <?php if (!$voll): ?>
                        <select name="zusatz">
                            <?php for ($i = 0; $i <= min(3, $S['plaetze_bus'] - $belegt - 1); $i++): ?>
                                <option value="<?= $i ?>"><?= $i === 0 ? 'nur ich' : '+' . $i . ' Freunde' ?></option>
                            <?php endfor; ?>
                        </select>
                        <button class="btn small" type="submit">Buchen</button>
                    <?php else: ?>
                        <div class="small">voll</div>
                    <?php endif; ?>
                </form>
            <?php endforeach; ?>
        </div>
        <p class="muted small" style="margin-top:10px">Preisgarantie: Dein Buchungspreis wird nie teurer – wird die Route durch neue Mitfahrer kürzer oder billiger, bekommst du die Differenz automatisch zurück.</p>
    </div>
<?php endif; ?>

<?php if ($meine): ?>
    <div class="card" style="margin-top:16px">
        <h3>🎫 Meine Taxi-Buchungen</h3>
        <div class="table-wrap">
            <table class="list">
                <tr><th>Fahrt</th><th>Korridor</th><th>Personen</th><th>Preis</th><th>50/50</th><th>Status</th><th></th></tr>
                <?php foreach ($meine as $b): ?>
                    <tr>
                        <td><?= $b['richtung'] === 'hin' ? '➡️ Hin' : '⬅️ Rück' ?></td>
                        <td><?= h(date('d.m. H:i', strtotime((string)$b['slot_start']))) ?></td>
                        <td><?= (int)$b['personen'] ?></td>
                        <td><strong><?= money((float)$b['preis']) ?></strong></td>
                        <td><?= (int)$b['erstattet_5050'] ? '✅ 50 % zurück' : ((int)$b['berechtigt_5050'] ? '⏳ nach Fahrt' : '–') ?></td>
                        <td><?= $b['status'] === 'abgerechnet' ? '✔️ abgerechnet' : 'gebucht' ?></td>
                        <td>
                            <?php if ($b['status'] === 'gebucht'): ?>
                                <form method="post" action="taxi.php" onsubmit="return confirm('Wirklich stornieren?<?= h($stornoHinweis) ?>')">
                                    <input type="hidden" name="action" value="storno">
                                    <input type="hidden" name="buchung_id" value="<?= (int)$b['id'] ?>">
                                    <button class="btn small danger" type="submit">Storno</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="card" style="margin-top:16px">
    <h3>ℹ️ So wird gerechnet</h3>
    <p class="muted small">Grundgebühr <?= money((float)$S['grund_taxi']) ?> (Taxi) bzw. <?= money((float)$S['grund_bus']) ?> (Bus-Shuttle) + <?= h(number_format((float)$S['km_preis'], 2, ',', '.')) ?> €/km auf der optimalen Rundtour<?= (float)$S['nachtzuschlag'] > 0 ? ' + ' . h(number_format((float)$S['nachtzuschlag'], 2, ',', '.')) . ' € Nachtzuschlag ab 23 Uhr' : '' ?>. Der Betrag wird pro Platz aufgeteilt und pauschal aufgerundet. Ab <?= (int)$S['plaetze_taxi'] + 1 ?> Plätzen planen wir einen Bus-Shuttle. Mehr Infos zum 50/50-Taxi-Angebot des Landkreis Dingolfing-Landau gibt es beim Landkreis.</p>
</div>

<?php include __DIR__ . '/footer.php'; ?>
