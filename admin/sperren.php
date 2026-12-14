<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Sperren';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'sperren') {
        $ziel = (int)($_POST['user_id'] ?? 0);
        $tage = max(1, min(365, (int)($_POST['tage'] ?? 3)));
        $grund = trim($_POST['grund'] ?? '');
        $zielUser = fetch_user($ziel);
        if (!$zielUser || (int)$zielUser['is_admin']) {
            set_flash('Nutzer nicht gefunden (oder Admin).', 'error');
        } else {
            $bis = date('Y-m-d H:i:s', time() + $tage * 86400);
            db()->prepare('UPDATE users SET sperre_bis = ?, sperre_grund = ? WHERE id = ?')->execute([$bis, $grund, $ziel]);
            notify($ziel, 'sperre', "⛔ Dein Konto wurde für $tage Tage gesperrt. Grund: " . ($grund !== '' ? $grund : 'Störung der Veranstaltung'));
            set_flash('⛔ ' . $zielUser['username'] . ' gesperrt bis ' . date('d.m.Y H:i', strtotime($bis)) . '.');
        }
    } elseif ($action === 'entsperren') {
        db()->prepare('UPDATE users SET sperre_bis = NULL, sperre_grund = NULL WHERE id = ?')->execute([(int)$_POST['user_id']]);
        notify((int)$_POST['user_id'], 'sperre', '✅ Deine Sperre wurde aufgehoben. Viel Spaß!');
        set_flash('Sperre aufgehoben.');
    }
    header('Location: sperren.php');
    exit;
}

$nutzer = db()->query('SELECT id, username, vorname, nachname, geschlecht, geburtsdatum, plz, ort, strasse, hausnummer, lat, lng, sperre_bis, sperre_grund FROM users ORDER BY username ASC')->fetchAll();
$gesperrt = [];
foreach ($nutzer as $n) {
    if ($n['sperre_bis'] && strtotime((string)$n['sperre_bis']) > time()) $gesperrt[] = $n;
}

include __DIR__ . '/../header.php';
?>

<h1>🚫 Störenfriede & Sperren</h1>
<p class="muted">Person identifizieren (App-Name), ggf. Standort prüfen und für wählbare Dauer sperren. Gesperrte sehen die App komplett schwarz – nur ein Tages-/Stunden-Countdown und die Einstellungen bleiben erreichbar.</p>

<div class="card">
    <h2>Person sperren</h2>
    <form method="post">
        <input type="hidden" name="action" value="sperren">
        <div class="form-row">
            <label>App-Name (Benutzer) <select name="user_id" required>
                <?php foreach ($nutzer as $n): if ((int)$n['is_admin']) continue; ?>
                    <option value="<?= (int)$n['id'] ?>"><?= h($n['username']) ?> – <?= h($n['vorname']) ?> <?= h($n['nachname']) ?> (<?= h(gender_age($n)) ?>)</option>
                <?php endforeach; ?>
            </select></label>
            <label>Sperre in Tagen <select name="tage">
                <?php foreach ([1, 2, 3, 7, 14, 30, 90, 365] as $t): ?>
                    <option value="<?= $t ?>" <?= $t === 3 ? 'selected' : '' ?>><?= $t ?> Tag<?= $t > 1 ? 'e' : '' ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Grund (wird dem Nutzer gezeigt) <input type="text" name="grund" maxlength="200" placeholder="z. B. Belästigung anderer Gäste"></label>
        </div>
        <button class="btn" type="submit">⛔ Sperre verhängen</button>
    </form>
</div>

<?php if ($gesperrt): ?>
<div class="card">
    <h2>Aktive Sperren (<?= count($gesperrt) ?>)</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>App-Name</th><th>Person</th><th>Geschlecht/Alter</th><th>Wohnort (Lokalisierung)</th><th>Gesperrt bis</th><th>Restlaufzeit</th><th>Grund</th><th></th></tr>
            <?php foreach ($gesperrt as $n): ?>
                <tr>
                    <td><strong><?= h($n['username']) ?></strong></td>
                    <td><?= h($n['vorname']) ?> <?= h($n['nachname']) ?></td>
                    <td><?= h(gender_age($n)) ?></td>
                    <td class="muted"><?= h($n['strasse']) ?> <?= h($n['hausnummer']) ?>, <?= h($n['plz']) ?> <?= h($n['ort']) ?><?= $n['lat'] ? ' · <a href="https://www.openstreetmap.org/?mlat=' . h((string)$n['lat']) . '&mlon=' . h((string)$n['lng']) . '#map=15/' . h((string)$n['lat']) . '/' . h((string)$n['lng']) . '" target="_blank" rel="noopener">Karte</a>' : '' ?></td>
                    <td><?= h(date('d.m.Y H:i', strtotime((string)$n['sperre_bis']))) ?></td>
                    <td><?= h(sperre_rest_text((string)$n['sperre_bis'])) ?></td>
                    <td class="muted"><?= h((string)$n['sperre_grund']) ?></td>
                    <td>
                        <form method="post"><input type="hidden" name="action" value="entsperren"><input type="hidden" name="user_id" value="<?= (int)$n['id'] ?>"><button class="btn small ghost" type="submit">Entsperren</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>
<?php else: ?>
<div class="card"><p class="muted">Aktuell keine aktiven Sperren.</p></div>
<?php endif; ?>

<div class="card">
    <h2>So funktioniert die Sperre</h2>
    <p class="muted">Während der Sperre sieht die betroffene Person nur eine schwarze Seite mit Countdown (Tage + Stunden), dem Grund und einem Link zu den Einstellungen. Dort können Daten, Guthaben und Passwort eingesehen/geändert werden. Alle anderen Seiten und Aktionen (Radar, Spiele, Börse, Tickets, Bezahlen) sind blockiert. Nach Ablauf läuft alles automatisch wieder.</p>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
