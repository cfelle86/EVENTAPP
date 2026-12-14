<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Registrieren';
$activePage = '';
$loc = event_location();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $vorname = trim($_POST['vorname'] ?? '');
    $nachname = trim($_POST['nachname'] ?? '');
    $geburtsdatum = $_POST['geburtsdatum'] ?? '';
    $plz = trim($_POST['plz'] ?? '');
    $ort = trim($_POST['ort'] ?? '');
    $strasse = trim($_POST['strasse'] ?? '');
    $hausnummer = trim($_POST['hausnummer'] ?? '');
    $handynummer = trim($_POST['handynummer'] ?? '');
    $geschlecht = in_array($_POST['geschlecht'] ?? '', ['M', 'W', 'D'], true) ? $_POST['geschlecht'] : 'D';
    $zahlungsart = in_array($_POST['zahlungsart'] ?? '', array_keys(PAYMENT_METHODS), true) ? $_POST['zahlungsart'] : 'paypal';
    $passwort = $_POST['passwort'] ?? '';
    $passwort2 = $_POST['passwort2'] ?? '';
    $lat = isset($_POST['lat']) && $_POST['lat'] !== '' ? (float)$_POST['lat'] : null;
    $lng = isset($_POST['lng']) && $_POST['lng'] !== '' ? (float)$_POST['lng'] : null;

    $errors = [];
    if ($vorname === '' || $nachname === '') { $errors[] = 'Vor- und Nachname sind Pflicht.'; }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $geburtsdatum)) { $errors[] = 'Geburtsdatum angeben.'; }
    if ($plz === '' || $ort === '' || $strasse === '' || $hausnummer === '') { $errors[] = 'Adresse vollständig ausfüllen.'; }
    if ($handynummer === '') { $errors[] = 'Handynummer angeben (für die spätere SMS-Verifizierung).'; }
    if (strlen($passwort) < 6) { $errors[] = 'Passwort muss mindestens 6 Zeichen haben.'; }
    if ($passwort !== $passwort2) { $errors[] = 'Passwörter stimmen nicht überein.'; }

    if (!$errors) {
        $username = auto_username($vorname, $geburtsdatum);
        db()->prepare(
            'INSERT INTO users (username, vorname, nachname, geburtsdatum, plz, ort, strasse, hausnummer, handynummer, geschlecht, zahlungsart, taxi_5050, guthaben, passwort_hash, is_admin, is_test, lat, lng, qr_token)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 0, 0, ?, ?, ?)'
        )->execute([$username, $vorname, $nachname, $geburtsdatum, $plz, $ort, $strasse, $hausnummer, $handynummer, $geschlecht, $zahlungsart, isset($_POST['taxi_5050']) ? 1 : 0, password_hash($passwort, PASSWORD_DEFAULT), $lat, $lng, new_qr_token()]);
        $id = (int)db()->lastInsertId();
        db()->prepare('UPDATE users SET invite_code = ? WHERE id = ?')->execute(['MFR-' . strtoupper(substr(new_qr_token(), 0, 8)), $id]);
        $ref = trim((string)($_POST['ref'] ?? $_GET['ref'] ?? ''));
        if ($ref !== '') {
            $stRef = db()->prepare('SELECT id FROM users WHERE invite_code = ?');
            $stRef->execute([$ref]);
            if ($inviter = $stRef->fetch()) {
                db()->prepare('UPDATE users SET eingeladen_von = ? WHERE id = ?')->execute([(int)$inviter['id'], $id]);
                bonus_einladung((int)$inviter['id'], $id);
            }
        }
        $Sbonus = bonus_settings();
        if ($Sbonus['aktiv'] && $Sbonus['startbonus'] > 0) {
            bonus_punkte_vergeben($id, $Sbonus['startbonus'], 'start', 'Startbonus');
        }
        $_SESSION['user_id'] = $id;
        session_regenerate_id(true);
        set_flash('Konto erstellt! Dein Benutzername: ' . $username . ' (später änderbar). Die SMS-Verifizierung über seven.io folgt bald.');
        header('Location: index.php');
        exit;
    }
    set_flash(implode(' ', $errors), 'error');
}

include __DIR__ . '/header.php';
?>

<div class="card" style="max-width:640px;margin:0 auto">
    <h2>Konto erstellen</h2>
    <p class="muted">Dein Benutzername wird automatisch aus Vorname + Geburtsdatum gebildet (z. B. <strong>Max150307</strong>) und ist später änderbar.</p>
    <form method="post" action="register.php">
        <input type="hidden" name="ref" value="<?= h($_GET['ref'] ?? '') ?>">
        <div class="fldrow">
            <div><label class="fld">Vorname</label><input type="text" name="vorname" required value="<?= h($_POST['vorname'] ?? '') ?>"></div>
            <div><label class="fld">Nachname</label><input type="text" name="nachname" required value="<?= h($_POST['nachname'] ?? '') ?>"></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Geburtsdatum</label><input type="date" name="geburtsdatum" required value="<?= h($_POST['geburtsdatum'] ?? '') ?>"></div>
            <div><label class="fld">Geschlecht</label>
                <select name="geschlecht">
                    <option value="W" <?= ($_POST['geschlecht'] ?? '') === 'W' ? 'selected' : '' ?>>Weiblich</option>
                    <option value="M" <?= ($_POST['geschlecht'] ?? '') === 'M' ? 'selected' : '' ?>>Männlich</option>
                    <option value="D" <?= ($_POST['geschlecht'] ?? 'D') === 'D' ? 'selected' : '' ?>>Divers</option>
                </select>
            </div>
        </div>
        <div class="fldrow3">
            <div><label class="fld">PLZ</label><input type="text" name="plz" required value="<?= h($_POST['plz'] ?? '') ?>"></div>
            <div><label class="fld">Ort</label><input type="text" name="ort" required value="<?= h($_POST['ort'] ?? '') ?>"></div>
            <div><label class="fld">Hausnummer</label><input type="text" name="hausnummer" required value="<?= h($_POST['hausnummer'] ?? '') ?>"></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Straße</label><input type="text" name="strasse" required value="<?= h($_POST['strasse'] ?? '') ?>"></div>
            <div><label class="fld">Handynummer</label><input type="tel" name="handynummer" required value="<?= h($_POST['handynummer'] ?? '') ?>"></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Zahlungsart</label>
                <select name="zahlungsart">
                    <?php foreach (PAYMENT_METHODS as $key => $label): ?>
                        <option value="<?= h($key) ?>" <?= ($_POST['zahlungsart'] ?? 'paypal') === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Passwort</label><input type="password" name="passwort" required></div>
            <div><label class="fld">Passwort wiederholen</label><input type="password" name="passwort2" required></div>
        </div>
        <label class="fld">🏠 Wohnort auf der Karte setzen (für den Mitfahr-Radar)</label>
        <div id="mini-map"></div>
        <p class="muted" id="mini-map-hint">Klicke in die Karte, um deinen Wohnort zu markieren (optional).</p>
        <input type="hidden" name="lat" id="home-lat" value="">
        <input type="hidden" name="lng" id="home-lng" value="">
        <label style="display:block;margin-top:12px"><input type="checkbox" name="taxi_5050" value="1" style="width:auto"> Ich habe einen 50/50-Taxi-Gutschein des Landkreis Dingolfing-Landau (18–27 Jahre – berechtigt zum 50 % Taxirabatt)</label>
        <div style="height:12px"></div>
        <button class="btn" type="submit" style="width:100%">Konto erstellen</button>
    </form>
</div>

<script>
const EV = <?= json_encode(['lat' => $loc['lat'], 'lng' => $loc['lng']]) ?>;
const miniMap = L.map('mini-map').setView([EV.lat, EV.lng], 11);
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(miniMap);
let homeMarker = null;
function setHome(latlng) {
    document.getElementById('home-lat').value = latlng.lat.toFixed(6);
    document.getElementById('home-lng').value = latlng.lng.toFixed(6);
    if (!homeMarker) { homeMarker = L.marker(latlng, { draggable: true }).addTo(miniMap); }
    else { homeMarker.setLatLng(latlng); }
    homeMarker.on('dragend', function () {
        const p = homeMarker.getLatLng();
        document.getElementById('home-lat').value = p.lat.toFixed(6);
        document.getElementById('home-lng').value = p.lng.toFixed(6);
    });
    document.getElementById('mini-map-hint').textContent = 'Wohnort gesetzt: ' + latlng.lat.toFixed(4) + ', ' + latlng.lng.toFixed(4);
}
miniMap.on('click', function (e) { setHome(e.latlng); });
</script>

<?php include __DIR__ . '/footer.php'; ?>
