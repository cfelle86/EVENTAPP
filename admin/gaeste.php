<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Gästekartei';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_user') {
        $id = (int)$_POST['id'];
        $geschlecht = in_array($_POST['geschlecht'] ?? '', ['M', 'W', 'D'], true) ? $_POST['geschlecht'] : 'D';
        $zahlungsart = in_array($_POST['zahlungsart'] ?? '', array_keys(PAYMENT_METHODS), true) ? $_POST['zahlungsart'] : 'paypal';
        $guthaben = max(0, (float)($_POST['guthaben'] ?? 0));
        $lat = ($_POST['lat'] ?? '') !== '' ? (float)$_POST['lat'] : null;
        $lng = ($_POST['lng'] ?? '') !== '' ? (float)$_POST['lng'] : null;
        db()->prepare(
            'UPDATE users SET username = ?, vorname = ?, nachname = ?, geburtsdatum = ?, plz = ?, ort = ?, strasse = ?, hausnummer = ?, handynummer = ?, geschlecht = ?, zahlungsart = ?, guthaben = ?, lat = ?, lng = ? WHERE id = ?'
        )->execute([
            trim($_POST['username']), trim($_POST['vorname']), trim($_POST['nachname']), $_POST['geburtsdatum'],
            trim($_POST['plz']), trim($_POST['ort']), trim($_POST['strasse']), trim($_POST['hausnummer']),
            trim($_POST['handynummer']), $geschlecht, $zahlungsart, $guthaben, $lat, $lng, $id,
        ]);
        $vorher = (float)$_POST['guthaben_alt'];
        if (abs($vorher - $guthaben) >= 0.005) {
            db()->prepare('INSERT INTO transactions (user_id, typ, betrag, info) VALUES (?, ?, ?, ?)')
                ->execute([$id, 'admin_korrektur', $guthaben - $vorher, 'Manuelle Korrektur durch Admin']);
        }
        set_flash('Nutzer #' . $id . ' gespeichert.');
    } elseif ($action === 'delete_user') {
        $id = (int)$_POST['id'];
        if ($id !== (int)$u['id']) {
            db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            set_flash('Nutzer #' . $id . ' gelöscht.', 'error');
        }
    } elseif ($action === 'add_user') {
        $vorname = trim($_POST['vorname'] ?? '');
        $nachname = trim($_POST['nachname'] ?? '');
        $geburtsdatum = $_POST['geburtsdatum'] ?? '2000-01-01';
        $geschlecht = in_array($_POST['geschlecht'] ?? '', ['M', 'W', 'D'], true) ? $_POST['geschlecht'] : 'D';
        if ($vorname !== '') {
            $username = auto_username($vorname, $geburtsdatum);
            db()->prepare(
                'INSERT INTO users (username, vorname, nachname, geburtsdatum, plz, ort, geschlecht, zahlungsart, guthaben, passwort_hash, is_admin, is_test, lat, lng, qr_token)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, NULL, NULL, ?)'
            )->execute([$username, $vorname, $nachname, $geburtsdatum, trim($_POST['plz'] ?? ''), trim($_POST['ort'] ?? ''), $geschlecht, 'paypal', (float)($_POST['guthaben'] ?? 0), password_hash('test123', PASSWORD_DEFAULT), new_qr_token()]);
            set_flash('Testnutzer angelegt: ' . $username);
        }
    }
    header('Location: gaeste.php');
    exit;
}

$users = db()->query('SELECT * FROM users ORDER BY id')->fetchAll();

include __DIR__ . '/../header.php';
?>

<h1>📋 Gästekartei</h1>
<p class="muted">Alle Angaben pro Nutzer in einer Zeile – direkt bearbeiten und speichern. Guthaben frei einstellbar (Änderungen werden als Transaktion protokolliert).</p>

<div class="card" id="neu">
    <h2>➕ Neues Testkonto anlegen</h2>
    <form method="post" action="gaeste.php">
        <input type="hidden" name="action" value="add_user">
        <div class="fldrow3">
            <div><label class="fld">Vorname</label><input type="text" name="vorname" required></div>
            <div><label class="fld">Nachname</label><input type="text" name="nachname"></div>
            <div><label class="fld">Geburtsdatum</label><input type="date" name="geburtsdatum" value="2003-01-01"></div>
        </div>
        <div class="fldrow3">
            <div><label class="fld">PLZ</label><input type="text" name="plz"></div>
            <div><label class="fld">Ort</label><input type="text" name="ort"></div>
            <div><label class="fld">Guthaben (€)</label><input type="number" name="guthaben" value="30" step="0.01"></div>
        </div>
        <div style="height:10px"></div>
        <button class="btn" type="submit">Anlegen (Benutzername wird automatisch generiert)</button>
    </form>
</div>

<div class="card">
    <h2>Benutzerdatenbank (<?= count($users) ?>)</h2>
    <div class="table-wrap">
        <table class="list">
            <tr>
                <th>ID</th><th>Benutzername</th><th>Vorname</th><th>Nachname</th><th>Geburtsdatum</th><th>Alter</th>
                <th>PLZ</th><th>Ort</th><th>Straße</th><th>Hnr</th><th>Handynummer</th><th>Geschlecht</th>
                <th>Zahlungsart</th><th>Guthaben €</th><th>Lat</th><th>Lng</th><th>Aktion</th>
            </tr>
            <?php foreach ($users as $row): $rid = (int)$row['id']; ?>
                <tr style="background:<?= (int)$row['is_admin'] ? 'rgba(124,77,255,.08)' : '' ?>">
                    <td><?= $rid ?></td>
                    <td><input type="text" form="frm<?= $rid ?>" name="username" value="<?= h($row['username']) ?>" size="12" required></td>
                    <td><input type="text" form="frm<?= $rid ?>" name="vorname" value="<?= h($row['vorname']) ?>" size="9"></td>
                    <td><input type="text" form="frm<?= $rid ?>" name="nachname" value="<?= h($row['nachname']) ?>" size="9"></td>
                    <td><input type="date" form="frm<?= $rid ?>" name="geburtsdatum" value="<?= h($row['geburtsdatum']) ?>"></td>
                    <td><?= age($row['geburtsdatum']) ?></td>
                    <td><input type="text" form="frm<?= $rid ?>" name="plz" value="<?= h($row['plz']) ?>" size="6"></td>
                    <td><input type="text" form="frm<?= $rid ?>" name="ort" value="<?= h($row['ort']) ?>" size="12"></td>
                    <td><input type="text" form="frm<?= $rid ?>" name="strasse" value="<?= h($row['strasse']) ?>" size="12"></td>
                    <td><input type="text" form="frm<?= $rid ?>" name="hausnummer" value="<?= h($row['hausnummer']) ?>" size="4"></td>
                    <td><input type="text" form="frm<?= $rid ?>" name="handynummer" value="<?= h($row['handynummer']) ?>" size="12"></td>
                    <td>
                        <select form="frm<?= $rid ?>" name="geschlecht" style="width:70px">
                            <option value="W" <?= $row['geschlecht'] === 'W' ? 'selected' : '' ?>>W</option>
                            <option value="M" <?= $row['geschlecht'] === 'M' ? 'selected' : '' ?>>M</option>
                            <option value="D" <?= $row['geschlecht'] === 'D' ? 'selected' : '' ?>>D</option>
                        </select>
                    </td>
                    <td>
                        <select form="frm<?= $rid ?>" name="zahlungsart" style="width:130px">
                            <?php foreach (PAYMENT_METHODS as $key => $label): ?>
                                <option value="<?= h($key) ?>" <?= $row['zahlungsart'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td><input type="number" form="frm<?= $rid ?>" name="guthaben" value="<?= h($row['guthaben']) ?>" step="0.01" style="width:90px"></td>
                    <td><input type="text" form="frm<?= $rid ?>" name="lat" value="<?= h($row['lat']) ?>" size="8"></td>
                    <td><input type="text" form="frm<?= $rid ?>" name="lng" value="<?= h($row['lng']) ?>" size="8"></td>
                    <td style="white-space:nowrap">
                        <button class="btn small" type="submit" form="frm<?= $rid ?>">💾</button>
                        <button class="btn small danger" type="submit" form="frm-del<?= $rid ?>"
                            <?= ($rid === (int)$u['id']) ? 'disabled' : '' ?>
                            onclick="return confirm('Nutzer wirklich löschen?')">🗑</button>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <p class="muted">Hinweis: Leere lat/lng = Nutzer hat keinen Wohnort gesetzt (kein Radar-Matching möglich). SMS-Verifizierung (seven.io) folgt in einem späteren Schritt; Feld handynummer ist vorbereitet.</p>
</div>

<?php foreach ($users as $row): $rid = (int)$row['id']; ?>
    <form id="frm<?= $rid ?>" method="post" action="gaeste.php">
        <input type="hidden" name="action" value="save_user">
        <input type="hidden" name="id" value="<?= $rid ?>">
        <input type="hidden" name="guthaben_alt" value="<?= h($row['guthaben']) ?>">
    </form>
    <form id="frm-del<?= $rid ?>" method="post" action="gaeste.php">
        <input type="hidden" name="action" value="delete_user">
        <input type="hidden" name="id" value="<?= $rid ?>">
    </form>
<?php endforeach; ?>

<?php include __DIR__ . '/../footer.php'; ?>
