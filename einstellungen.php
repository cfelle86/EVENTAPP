<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Einstellungen';
$activePage = 'einstellungen';
$u = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'daten') {
        $handy = trim($_POST['handynummer'] ?? '');
        $plz = trim($_POST['plz'] ?? '');
        $ort = trim($_POST['ort'] ?? '');
        $strasse = trim($_POST['strasse'] ?? '');
        $hausnr = trim($_POST['hausnummer'] ?? '');
        db()->prepare('UPDATE users SET handynummer = ?, plz = ?, ort = ?, strasse = ?, hausnummer = ?, taxi_5050 = ? WHERE id = ?')
            ->execute([$handy, $plz, $ort, $strasse, $hausnr, isset($_POST['taxi_5050']) ? 1 : 0, (int)$u['id']]);
        set_flash('Daten gespeichert.');
    } elseif ($action === 'passwort') {
        $alt = (string)($_POST['alt'] ?? '');
        $neu = (string)($_POST['neu'] ?? '');
        $neu2 = (string)($_POST['neu2'] ?? '');
        if ($u['passwort_hash'] !== null && $alt !== '' && !password_verify($alt, $u['passwort_hash'])) {
            set_flash('Altes Passwort ist falsch.', 'error');
        } elseif (strlen($neu) < 6) {
            set_flash('Neues Passwort muss mindestens 6 Zeichen haben.', 'error');
        } elseif ($neu !== $neu2) {
            set_flash('Neue Passwörter stimmen nicht überein.', 'error');
        } else {
            db()->prepare('UPDATE users SET passwort_hash = ? WHERE id = ?')
                ->execute([password_hash($neu, PASSWORD_DEFAULT), (int)$u['id']]);
            set_flash('Passwort geändert.');
        }
    }
    header('Location: einstellungen.php');
    exit;
}

$u = fetch_user((int)$u['id']);
$sperre = sperre_aktiv($u);
include __DIR__ . '/header.php';
?>

<h1>⚙️ Einstellungen & meine Daten</h1>

<?php if ($sperre): ?>
    <div class="card" style="border-color:#ff5c7a">
        <strong>⛔ Dein Konto ist gesperrt.</strong> Restlaufzeit: <?= h(sperre_rest_text($sperre['bis'])) ?>
        <?php if ($sperre['grund']): ?><p class="muted">Grund: <?= h($sperre['grund']) ?></p><?php endif; ?>
        <p class="muted">Du kannst hier deine Daten ansehen, dein Passwort ändern und dein Guthaben einsehen. Alle anderen App-Bereiche sind bis zum Ende der Sperre schwarz.</p>
    </div>
<?php endif; ?>

<div class="grid">
    <div class="card">
        <h3>💰 Mein Konto</h3>
        <p>Aktuelles Guthaben: <strong><?= money((float)$u['guthaben']) ?></strong></p>
        <p class="muted">Benutzername: <strong><?= h($u['username']) ?></strong></p>
        <p><a class="btn ghost" href="guthaben.php">Guthaben & Transaktionen</a></p>
    </div>
    <div class="card">
        <h3>🔐 Passwort ändern</h3>
        <form method="post">
            <input type="hidden" name="action" value="passwort">
            <?php if ($u['passwort_hash'] !== null): ?>
                <label class="fld">Altes Passwort <input type="password" name="alt" autocomplete="current-password"></label>
            <?php else: ?>
                <p class="muted">Du hast noch kein eigenes Passwort – lege jetzt eines fest.</p>
            <?php endif; ?>
            <label class="fld">Neues Passwort (min. 6 Zeichen) <input type="password" name="neu" required minlength="6" autocomplete="new-password"></label>
            <label class="fld">Wiederholen <input type="password" name="neu2" required minlength="6" autocomplete="new-password"></label>
            <button class="btn" type="submit">Passwort speichern</button>
        </form>
    </div>
</div>

<div class="card">
    <h3>👤 Meine Daten</h3>
    <form method="post">
        <input type="hidden" name="action" value="daten">
        <div class="form-row">
            <label>Vorname <input type="text" value="<?= h($u['vorname']) ?>" disabled></label>
            <label>Nachname <input type="text" value="<?= h($u['nachname']) ?>" disabled></label>
            <label>Geburtsdatum (TTMMJJJJ) <input type="text" value="<?= h(date('dmY', strtotime((string)$u['geburtsdatum']))) ?>" disabled></label>
            <label>Geschlecht <input type="text" value="<?= h(GENDER_LABELS[$u['geschlecht']] ?? $u['geschlecht']) ?>" disabled></label>
        </div>
        <div class="form-row">
            <label>Handynummer <input type="text" name="handynummer" value="<?= h($u['handynummer']) ?>" maxlength="32"></label>
            <label>PLZ <input type="text" name="plz" value="<?= h($u['plz']) ?>" maxlength="10"></label>
            <label>Ort <input type="text" name="ort" value="<?= h($u['ort']) ?>" maxlength="80"></label>
            <label>Straße <input type="text" name="strasse" value="<?= h($u['strasse']) ?>" maxlength="80"></label>
            <label>Hausnummer <input type="text" name="hausnummer" value="<?= h($u['hausnummer']) ?>" maxlength="10"></label>
        </div>
        <p class="muted">Zahlungsart: <?= h(PAYMENT_METHODS[$u['zahlungsart']] ?? $u['zahlungsart']) ?> · SMS-Verifizierung folgt später über seven.io.</p>
        <label style="display:block;margin-top:12px"><input type="checkbox" name="taxi_5050" value="1" <?= (int)$u['taxi_5050'] ? 'checked' : '' ?> style="width:auto"> Ich habe einen 50/50-Taxi-Gutschein des Landkreis Dingolfing-Landau (18–27 Jahre)</label>
        <div style="height:12px"></div>
        <button class="btn" type="submit">Daten speichern</button>
    </form>
</div>

<?php include __DIR__ . '/footer.php'; ?>
