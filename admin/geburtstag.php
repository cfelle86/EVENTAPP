<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Geburtstags-Paket';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_settings') {
        set_setting('geb_aktiv', isset($_POST['aktiv']) ? '1' : '0');
        set_setting('geb_personen', (string)max(1, min(50, (int)($_POST['personen'] ?? 5))));
        $art = in_array($_POST['gueltigkeit_art'] ?? '', ['monatsende', 'tage', 'events'], true) ? $_POST['gueltigkeit_art'] : 'monatsende';
        set_setting('geb_gueltigkeit', $art);
        set_setting('geb_gueltigkeit_wert', (string)max(1, min(365, (int)($_POST['gueltigkeit_wert'] ?? 3))));
        set_setting('geb_einladen_min', (string)max(1, min(50, (int)($_POST['einladen_min'] ?? 5))));
        set_setting('geb_annahme_tage', (string)max(1, min(60, (int)($_POST['annahme_tage'] ?? 7))));
        set_setting('geb_checkin_min', (string)max(1, min(50, (int)($_POST['checkin_min'] ?? 3))));
        set_setting('geb_nicht_erfuellt', ($_POST['nicht_erfuellt'] ?? 'zahlen') === 'gueltig' ? 'gueltig' : 'zahlen');
        set_setting('geb_geschenk_aktiv', isset($_POST['geschenk_aktiv']) ? '1' : '0');
        set_setting('geb_geschenk', trim((string)($_POST['geschenk'] ?? '')) !== '' ? trim((string)$_POST['geschenk']) : '🍾 1 Flasche Sekt für die Gruppe');
        set_flash('Geburtstags-Einstellungen gespeichert.');
    } elseif ($action === 'manuell') {
        $ziel = fetch_user((int)($_POST['user_id'] ?? 0));
        if (!$ziel) {
            set_flash('Nutzer nicht gefunden.', 'error');
        } else {
            $res = geburtstag_paket_buchen($ziel, (int)($_POST['event_id'] ?? 0));
            set_flash($res['ok'] ? 'Paket für ' . $ziel['username'] . ' manuell angelegt (Test).' : ($res['error'] ?? 'Fehler.'), $res['ok'] ? 'ok' : 'error');
        }
    }
    header('Location: geburtstag.php');
    exit;
}

$S = geburtstag_settings();
$events = db()->query('SELECT * FROM events ORDER BY datum ASC LIMIT 10')->fetchAll();
$nutzer = db()->query('SELECT id, username, vorname, geburtsdatum FROM users WHERE is_admin = 0 ORDER BY username')->fetchAll();
$heute = db()->query("SELECT id, username, vorname, geburtsdatum FROM users WHERE is_admin = 0 AND substr(geburtsdatum, 6, 5) = substr('" . date('Y-m-d') . "', 6, 5)")->fetchAll();
$pakete = db()->query("SELECT p.*, u.username, u.vorname, e.titel AS event_titel,
    (SELECT COUNT(*) FROM geburtstag_gaeste g WHERE g.paket_id = p.id AND g.status = 'angenommen') AS zusagen,
    (SELECT COUNT(*) FROM geburtstag_gaeste g WHERE g.paket_id = p.id) AS eingeladen
    FROM geburtstag_pakete p JOIN users u ON u.id = p.user_id LEFT JOIN events e ON e.id = p.event_id ORDER BY p.id DESC LIMIT 20")->fetchAll();

include __DIR__ . '/../header.php';
?>

<h1>🎂 Geburtstags-Paket</h1>
<p class="muted">Am Geburtstag bekommen Nutzer ein Pop-up mit einem Gratis-Paket: Freunde einladen (Suche VORNAMETTMMJJJJ), Overlay-Tickets, Gruppen-Check-in am Eingang.</p>

<?php if ($heute): ?>
    <div class="card" style="border-color:#ffd166">
        <h3>🎉 Heute Geburtstag</h3>
        <p><?php foreach ($heute as $b): ?><?= h($b['vorname']) ?> (<?= h($b['username']) ?>)<?php endforeach; ?></p>
    </div>
<?php endif; ?>

<div class="card">
    <h2>Einstellungen</h2>
    <form method="post">
        <input type="hidden" name="action" value="save_settings">
        <div class="form-row">
            <label class="fld"><input type="checkbox" name="aktiv" <?= $S['aktiv'] ? 'checked' : '' ?>> Geburtstags-Paket aktiv</label>
            <label>Gratis-Freunde im Paket (X) <input type="number" name="personen" min="1" max="50" value="<?= (int)$S['personen'] ?>"></label>
            <label>Gültigkeit <select name="gueltigkeit_art">
                <option value="monatsende" <?= $S['gueltigkeit_art'] === 'monatsende' ? 'selected' : '' ?>>bis Ende des Monats</option>
                <option value="tage" <?= $S['gueltigkeit_art'] === 'tage' ? 'selected' : '' ?>>X Tage nach Geburtstag</option>
                <option value="events" <?= $S['gueltigkeit_art'] === 'events' ? 'selected' : '' ?>>für die kommenden X Events</option>
            </select></label>
            <label>X (Tage bzw. Events) <input type="number" name="gueltigkeit_wert" min="1" max="365" value="<?= (int)$S['gueltigkeit_wert'] ?>"></label>
        </div>
        <div class="form-row">
            <label>Mindestens einzuladen (Freunde) <input type="number" name="einladen_min" min="1" max="50" value="<?= (int)$S['einladen_min'] ?>"></label>
            <label>Annahme-Frist für Freunde (Tage) <input type="number" name="annahme_tage" min="1" max="60" value="<?= (int)$S['annahme_tage'] ?>"></label>
            <label>Mindestens zusammen einchecken (z. B. 3 von 5) <input type="number" name="checkin_min" min="1" max="50" value="<?= (int)$S['checkin_min'] ?>"></label>
            <label>Wenn Mindestzahl nicht erreicht <select name="nicht_erfuellt">
                <option value="zahlen" <?= $S['nicht_erfuellt'] === 'zahlen' ? 'selected' : '' ?>>alle zahlen – nur Geburtstagskind frei</option>
                <option value="gueltig" <?= $S['nicht_erfuellt'] === 'gueltig' ? 'selected' : '' ?>>Tickets bleiben gültig – aber kein Geschenk</option>
            </select></label>
        </div>
        <div class="form-row">
            <label class="fld"><input type="checkbox" name="geschenk_aktiv" <?= $S['geschenk_aktiv'] ? 'checked' : '' ?>> Extra-Geschenk bei erfüllter Mindestzahl</label>
            <label>Geschenk (Text, z. B. 🍾 1 Flasche Sekt / 🥃 Gratis-Shots) <input type="text" name="geschenk" maxlength="120" value="<?= h($S['geschenk']) ?>"></label>
        </div>
        <button class="btn" type="submit">Speichern</button>
    </form>
</div>

<div class="card">
    <h2>Test: Paket manuell anlegen</h2>
    <p class="muted">Zum Testen ohne echten Geburtstag: Nutzer wählen und Paket buchen – dann als dieser Nutzer einloggen (Quick-Switch) und Freunde einladen.</p>
    <form method="post" class="form-row">
        <input type="hidden" name="action" value="manuell">
        <label>Geburtstagskind <select name="user_id" required>
            <?php foreach ($nutzer as $n): ?>
                <option value="<?= (int)$n['id'] ?>"><?= h($n['username']) ?> (<?= h($n['vorname']) ?>, geb. <?= h(date('d.m.Y', strtotime((string)$n['geburtsdatum']))) ?>)</option>
            <?php endforeach; ?>
        </select></label>
        <label>Event <select name="event_id">
            <?php foreach ($events as $e): ?>
                <option value="<?= (int)$e['id'] ?>"><?= h($e['titel']) ?> (<?= h(date('d.m.Y', strtotime((string)$e['datum']))) ?>)</option>
            <?php endforeach; ?>
        </select></label>
        <button class="btn" type="submit">Paket anlegen</button>
    </form>
</div>

<div class="card">
    <h2>Pakete (letzte 20)</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Geburtstagskind</th><th>Event</th><th>Status</th><th>Eingeladen / Zusagen</th><th>Gültig bis</th></tr>
            <?php foreach ($pakete as $p): ?>
                <tr>
                    <td><?= h($p['vorname']) ?> (<?= h($p['username']) ?>)</td>
                    <td><?= h((string)$p['event_titel']) ?: '–' ?></td>
                    <td><?= $p['status'] === 'offen' ? 'offen' : ($p['status'] === 'bestaetigt' ? '✅ eingecheckt' : ($p['status'] === 'eingeloest' ? '✔️ eingelöst' : 'verfallen')) ?></td>
                    <td><?= (int)$p['zusagen'] ?> / <?= (int)$p['eingeladen'] ?></td>
                    <td><?= $p['gueltig_bis'] ? h(date('d.m.Y', strtotime((string)$p['gueltig_bis']))) : '–' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$pakete): ?><tr><td colspan="5" class="muted">Noch keine Pakete.</td></tr><?php endif; ?>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
