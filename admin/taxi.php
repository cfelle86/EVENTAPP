<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Partytaxi';
$base = '../';
$u = require_admin();
$S = taxi_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'einstellungen') {
        foreach ([
            'taxi_aktiv' => isset($_POST['aktiv']) ? '1' : '0',
            'taxi_hin_von' => $_POST['hin_von'] ?: '20:00',
            'taxi_hin_bis' => $_POST['hin_bis'] ?: '23:00',
            'taxi_rueck_von' => $_POST['rueck_von'] ?: '23:00',
            'taxi_rueck_bis' => $_POST['rueck_bis'] ?: '04:00',
            'taxi_slot_min' => (string)max(15, min(120, (int)($_POST['slot_min'] ?? 30))),
            'taxi_grund_taxi' => (string)max(0, (float)($_POST['grund_taxi'] ?? 5.7)),
            'taxi_grund_bus' => (string)max(0, (float)($_POST['grund_bus'] ?? 12)),
            'taxi_km_preis' => (string)max(0, (float)($_POST['km_preis'] ?? 2.2)),
            'taxi_nachtzuschlag' => (string)max(0, (float)($_POST['nachtzuschlag'] ?? 2.5)),
            'taxi_plaetze_taxi' => (string)max(1, (int)($_POST['plaetze_taxi'] ?? 4)),
            'taxi_plaetze_bus' => (string)max(2, (int)($_POST['plaetze_bus'] ?? 8)),
            'taxi_rundung' => ($_POST['rundung'] ?? '50cent') === '5cent' ? '5cent' : '50cent',
            'taxi_min_preis' => (string)max(0, (float)($_POST['min_preis'] ?? 6)),
            'taxi_storno_frist_h' => (string)max(0, (int)($_POST['storno_frist_h'] ?? 6)),
            'taxi_storno_gebuehr' => (string)max(0, (float)($_POST['storno_gebuehr'] ?? 5)),
            'taxi_min_teilnehmer' => (string)max(1, (int)($_POST['min_teilnehmer'] ?? 5)),
            'taxi_mindest_modus' => ($_POST['mindest_modus'] ?? 'storno') === 'club' ? 'club' : 'storno',
            'taxi_plz_liste' => trim($_POST['plz_liste'] ?? ''),
            'taxi_alter_min' => (string)max(14, (int)($_POST['alter_min'] ?? 18)),
            'taxi_alter_max' => (string)min(99, (int)($_POST['alter_max'] ?? 27)),
        ] as $k => $v) {
            set_setting($k, $v);
        }
        set_flash('Partytaxi-Einstellungen gespeichert.');
        header('Location: taxi.php');
        exit;
    } elseif ($action === 'tour_stornieren') {
        $tid = (int)$_POST['tour_id'];
        $st = db()->prepare("SELECT b.* FROM taxi_buchungen b WHERE b.tour_id = ? AND b.status = 'gebucht'");
        $st->execute([$tid]);
        foreach ($st->fetchAll() as $b) {
            db()->prepare("UPDATE taxi_buchungen SET status = 'storniert', storno_gebuehr = 0 WHERE id = ?")->execute([(int)$b['id']]);
            adjust_balance((int)$b['user_id'], (float)$b['preis'], 'taxi_storno', 'Tour #' . $tid . ' vom Club storniert – volle Rückerstattung');
        }
        db()->prepare("UPDATE taxi_touren SET status = 'storniert' WHERE id = ?")->execute([$tid]);
        set_flash('Tour #' . $tid . ' storniert – alle Buchungen voll erstattet.');
        header('Location: taxi.php');
        exit;
    } elseif ($action === 'tour_abrechnen') {
        $tid = (int)$_POST['tour_id'];
        $buchungen = taxi_buchungen_fuer_tour($tid);
        $summe = 0.0;
        foreach ($buchungen as $b) {
            db()->prepare("UPDATE taxi_buchungen SET status = 'abgerechnet' WHERE id = ?")->execute([(int)$b['id']]);
            $summe += (float)$b['preis'];
            bonus_taxi((int)$b['user_id'], $tid);
        }
        db()->prepare("UPDATE taxi_touren SET status = 'abgerechnet' WHERE id = ?")->execute([$tid]);
        set_flash('Tour #' . $tid . ' abgerechnet – Taxiunternehmen bekommt ' . money($summe) . ' von der Club-Kasse.');
        header('Location: taxi.php');
        exit;
    } elseif ($action === '5050') {
        $r = taxi_5050_erstattung((int)$_POST['buchung_id'], $S);
        set_flash($r['msg'], $r['ok'] ? 'ok' : 'error');
        header('Location: taxi.php');
        exit;
    }
}

$touren = db()->query("SELECT t.*, COUNT(b.id) AS n_buchungen, COALESCE(SUM(CASE WHEN b.status IN ('gebucht','abgerechnet') THEN b.personen ELSE 0 END), 0) AS plaetze
    FROM taxi_touren t LEFT JOIN taxi_buchungen b ON b.tour_id = t.id
    GROUP BY t.id ORDER BY t.slot_start DESC, t.id DESC LIMIT 40")->fetchAll();

include __DIR__ . '/../header.php';
?>

<h1>🚕 Partytaxi & 50/50</h1>

<div class="card" style="max-width:860px">
    <h3>⚙️ Einstellungen</h3>
    <form method="post" action="taxi.php">
        <input type="hidden" name="action" value="einstellungen">
        <label style="display:block;margin-bottom:10px"><input type="checkbox" name="aktiv" value="1" <?= $S['aktiv'] ? 'checked' : '' ?> style="width:auto"> Partytaxi aktiv (Kachel + Buchung sichtbar)</label>
        <div class="fldrow">
            <div><label class="fld">Hinfahrt von</label><input type="time" name="hin_von" value="<?= h($S['hin_von']) ?>"></div>
            <div><label class="fld">Hinfahrt bis</label><input type="time" name="hin_bis" value="<?= h($S['hin_bis']) ?>"></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Rückfahrt von</label><input type="time" name="rueck_von" value="<?= h($S['rueck_von']) ?>"></div>
            <div><label class="fld">Rückfahrt bis</label><input type="time" name="rueck_bis" value="<?= h($S['rueck_bis']) ?>"></div>
        </div>
        <div class="fldrow3">
            <div><label class="fld">Korridor-Länge (Min.)</label><input type="number" name="slot_min" min="15" max="120" value="<?= (int)$S['slot_min'] ?>"></div>
            <div><label class="fld">Plätze Taxi</label><input type="number" name="plaetze_taxi" min="1" max="9" value="<?= (int)$S['plaetze_taxi'] ?>"></div>
            <div><label class="fld">Plätze Bus-Shuttle</label><input type="number" name="plaetze_bus" min="2" max="16" value="<?= (int)$S['plaetze_bus'] ?>"></div>
        </div>
        <div class="fldrow3">
            <div><label class="fld">Grundgebühr Taxi €</label><input type="number" step="0.10" name="grund_taxi" value="<?= h((string)$S['grund_taxi']) ?>"></div>
            <div><label class="fld">Grundgebühr Bus €</label><input type="number" step="0.10" name="grund_bus" value="<?= h((string)$S['grund_bus']) ?>"></div>
            <div><label class="fld">Preis pro km €</label><input type="number" step="0.10" name="km_preis" value="<?= h((string)$S['km_preis']) ?>"></div>
        </div>
        <div class="fldrow3">
            <div><label class="fld">Nachtzuschlag € (ab 23 Uhr)</label><input type="number" step="0.10" name="nachtzuschlag" value="<?= h((string)$S['nachtzuschlag']) ?>"></div>
            <div><label class="fld">Rundung pro Platz</label>
                <select name="rundung">
                    <option value="50cent" <?= $S['rundung'] === '50cent' ? 'selected' : '' ?>>auf 50 Cent aufrunden (Puffer)</option>
                    <option value="5cent" <?= $S['rundung'] === '5cent' ? 'selected' : '' ?>>auf 5 Cent aufrunden (exakt)</option>
                </select>
            </div>
            <div><label class="fld">Mindestpreis pro Platz €</label><input type="number" step="0.50" name="min_preis" value="<?= h((string)$S['min_preis']) ?>"></div>
        </div>
        <div class="fldrow3">
            <div><label class="fld">Storno-Frist (Std. vor Abfahrt)</label><input type="number" name="storno_frist_h" min="0" max="48" value="<?= (int)$S['storno_frist_h'] ?>"></div>
            <div><label class="fld">Storno-Gebühr € (nach Frist)</label><input type="number" step="0.50" name="storno_gebuehr" value="<?= h((string)$S['storno_gebuehr']) ?>"></div>
            <div><label class="fld">Mindest-Plätze pro Tour</label><input type="number" name="min_teilnehmer" min="1" max="8" value="<?= (int)$S['min_teilnehmer'] ?>"></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Wenn Mindest-Plätze nicht erreicht</label>
                <select name="mindest_modus">
                    <option value="storno" <?= $S['mindest_modus'] === 'storno' ? 'selected' : '' ?>>Tour stornieren – alle bekommen alles zurück</option>
                    <option value="club" <?= $S['mindest_modus'] === 'club' ? 'selected' : '' ?>>Tour fährt trotzdem – Club zahlt die Differenz</option>
                </select>
            </div>
            <div><label class="fld">50/50: Alter von–bis</label>
                <div style="display:flex;gap:8px">
                    <input type="number" name="alter_min" min="14" max="60" value="<?= (int)$S['alter_min'] ?>">
                    <input type="number" name="alter_max" min="14" max="99" value="<?= (int)$S['alter_max'] ?>">
                </div>
            </div>
        </div>
        <label class="fld">50/50: Erlaubte PLZ im Landkreis (Komma-Liste)</label>
        <input type="text" name="plz_liste" value="<?= h($S['plz_liste']) ?>" style="width:100%">
        <div style="height:12px"></div>
        <button class="btn" type="submit">Speichern</button>
    </form>
</div>

<div class="card" style="max-width:1100px;margin-top:18px">
    <h3>🚌 Touren & Abrechnung</h3>
    <p class="muted">Touren entstehen automatisch mit der ersten Buchung. „Abrechnen" = Fahrt war da, Taxiunternehmen bekommt die Summe von der Kasse. 50/50-Erstattung erst anklicken, wenn der Gutschein vorgezeigt wurde.</p>
    <?php if (!$touren): ?>
        <p class="muted">Noch keine Taxi-Touren.</p>
    <?php endif; ?>
    <?php foreach ($touren as $t):
        $buchungen = taxi_buchungen_fuer_tour((int)$t['id']);
        $plaetze = (int)$t['plaetze'];
        $summe = array_sum(array_map(fn($b) => (float)$b['preis'], $buchungen));
        $unterMin = $plaetze < $S['min_teilnehmer'] && $t['status'] === 'offen';
        $abgelaufen = strtotime((string)$t['slot_start']) < time();
    ?>
        <div class="card" style="margin-top:12px;max-width:none">
            <h3 style="margin:0">
                <?= $t['richtung'] === 'hin' ? '➡️ Hinfahrt' : '⬅️ Rückfahrt' ?>
                <?= h(date('d.m.Y H:i', strtotime((string)$t['slot_start']))) ?> Uhr
                <span class="badge"><?= $t['status'] ?></span>
                <?php if ($plaetze > $S['plaetze_taxi']): ?><span class="badge">🚐 Bus-Shuttle</span><?php else: ?><span class="badge">🚕 Taxi</span><?php endif; ?>
                <?php if ($unterMin): ?><span class="badge" style="background:#c4001d">⚠️ nur <?= $plaetze ?>/<?= (int)$S['min_teilnehmer'] ?> Plätze<?= $abgelaufen ? ' – ' . ($S['mindest_modus'] === 'storno' ? 'stornieren empfohlen!' : 'Club zahlt drauf') : '' ?></span><?php endif; ?>
            </h3>
            <p class="muted">
                <?= count($buchungen) ?> Buchung(en) · <?= $plaetze ?> Plätze ·
                Route: <?= $t['km'] !== null ? h(number_format((float)$t['km'], 1, ',', '.')) . ' km' : 'noch nicht berechnet' ?> ·
                Fahrkosten: <?= $t['kosten'] !== null ? money((float)$t['kosten']) : '–' ?> ·
                <strong>Eingenommen: <?= money($summe) ?></strong>
                <?= $t['kosten'] !== null ? ' · Kasse-Differenz: ' . money($summe - (float)$t['kosten']) : '' ?>
            </p>
            <?php if ($buchungen): ?>
                <div class="table-wrap">
                    <table class="list">
                        <tr><th>Person</th><th>App-Name</th><th>PLZ/Ort</th><th>Plätze</th><th>Preis</th><th>50/50</th><th></th></tr>
                        <?php foreach ($buchungen as $b): ?>
                            <tr>
                                <td><?= h($b['vorname'] . ' ' . $b['nachname']) ?></td>
                                <td class="muted"><?= h($b['username']) ?></td>
                                <td class="muted"><?= h($b['plz']) ?> <?= h($b['ort']) ?></td>
                                <td><?= (int)$b['personen'] ?></td>
                                <td><strong><?= money((float)$b['preis']) ?></strong></td>
                                <td><?= (int)$b['erstattet_5050'] ? '✅ erstattet' : ((int)$b['berechtigt_5050'] ? 'berechtigt' : '–') ?></td>
                                <td>
                                    <?php if ((int)$b['berechtigt_5050'] && !(int)$b['erstattet_5050']): ?>
                                        <form method="post" style="display:inline">
                                            <input type="hidden" name="action" value="5050">
                                            <input type="hidden" name="buchung_id" value="<?= (int)$b['id'] ?>">
                                            <button class="btn small" type="submit">50 % erstatten (<?= money((float)$b['preis'] / 2) ?>)</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            <?php endif; ?>
            <?php if ($t['status'] === 'offen'): ?>
                <div style="margin-top:10px;display:flex;gap:10px">
                    <form method="post" onsubmit="return confirm('Tour wirklich stornieren? Alle bekommen ihr Geld komplett zurück.')">
                        <input type="hidden" name="action" value="tour_stornieren">
                        <input type="hidden" name="tour_id" value="<?= (int)$t['id'] ?>">
                        <button class="btn small danger" type="submit">❌ Tour stornieren (alle zurück)</button>
                    </form>
                    <form method="post" onsubmit="return confirm('Tour abrechnen? Danach kein Storno mehr möglich.')">
                        <input type="hidden" name="action" value="tour_abrechnen">
                        <input type="hidden" name="tour_id" value="<?= (int)$t['id'] ?>">
                        <button class="btn small ok" type="submit">💰 Abrechnen (Taxiunternehmen bezahlen)</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
