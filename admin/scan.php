<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'QR scannen';
$base = '../';
$u = require_admin();

$lookup = null;
$lookupType = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $code = trim($_POST['code'] ?? '');
    $parts = explode(':', $code);

    if ($action === 'lookup' && count($parts) === 3 && in_array($parts[0], ['MFR-PAY', 'MFR-RIDE'], true)) {
        if ($parts[0] === 'MFR-PAY') {
            $st = db()->prepare('SELECT * FROM users WHERE id = ?');
            $st->execute([(int)$parts[1]]);
            $user = $st->fetch();
            if ($user && hash_equals($user['qr_token'], $parts[2])) {
                $lookup = ['type' => 'pay', 'user' => $user];
                $lookupType = 'pay';
            } else {
                set_flash('Unbekannter Zahlungs-QR-Code.', 'error');
            }
        } else {
            $st = db()->prepare('SELECT * FROM rides WHERE id = ?');
            $st->execute([(int)$parts[1]]);
            $ride = $st->fetch();
            if ($ride && hash_equals($ride['qr_token'], $parts[2])) {
                $lookup = ['type' => 'ride', 'ride' => $ride];
                $lookupType = 'ride';
            } else {
                set_flash('Unbekannter Fahrten-QR-Code.', 'error');
            }
        }
    } elseif ($action === 'charge') {
        $uid = (int)$_POST['user_id'];
        $betrag = (float)$_POST['betrag'];
        $target = fetch_user($uid);
        if (!$target) {
            set_flash('Nutzer nicht gefunden.', 'error');
        } elseif ($betrag <= 0) {
            set_flash('Betrag muss größer 0 sein.', 'error');
        } elseif ((float)$target['guthaben'] < $betrag) {
            set_flash('Guthaben reicht nicht aus (' . money((float)$target['guthaben']) . ').', 'error');
        } else {
            $neu = adjust_balance($uid, -$betrag, 'bar_zahlung', 'Theken-Zahlung (QR-Scan durch Kasse)');
            set_flash('✅ ' . money($betrag) . ' abgebucht für ' . $target['vorname'] . '. Neues Guthaben: ' . money($neu));
        }
        header('Location: scan.php');
        exit;
    } elseif ($action === 'complete_ride') {
        $rideId = (int)$_POST['ride_id'];
        $st = db()->prepare('SELECT * FROM rides WHERE id = ?');
        $st->execute([$rideId]);
        $ride = $st->fetch();
        if ($ride && $ride['status'] === 'unterwegs') {
            db()->prepare("UPDATE rides SET status = 'abgeschlossen', scan2_zeit = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $rideId]);
            adjust_balance((int)$ride['fahrer_id'], (float)$ride['betrag'], 'mitfahrt_verdienst', 'Verdienst Mitfahrt #' . $rideId . ' (Scan an der Location)');
            set_flash('Fahrt #' . $rideId . ' abgeschlossen – Fahrer-Guthaben aktualisiert.');
        } else {
            set_flash('Fahrt nicht im passenden Status.', 'error');
        }
        header('Location: scan.php');
        exit;
    } else {
        set_flash('Code konnte nicht gelesen werden. Format: MFR-PAY:id:token', 'error');
    }
}

include __DIR__ . '/../header.php';
?>

<h1>📷 Theken-Kasse: QR scannen</h1>
<p class="muted">USB-Barcode-Scanner oder manuelle Eingabe. Der Cursor steht automatisch im Eingabefeld.</p>

<div class="card" style="max-width:560px">
    <form method="post" action="scan.php">
        <input type="hidden" name="action" value="lookup">
        <label class="fld">QR-Code Inhalt</label>
        <input type="text" name="code" id="qr-input" placeholder="MFR-PAY:…" autofocus required
               style="font-family:monospace;font-size:1.1rem">
        <div style="height:10px"></div>
        <button class="btn" type="submit">Code prüfen</button>
    </form>
</div>

<?php if ($lookupType === 'pay' && $lookup): ?>
    <div class="card" style="max-width:560px">
        <h2>💳 Zahlung</h2>
        <p><strong><?= h(gender_age($lookup['user'])) ?> <?= h($lookup['user']['vorname'] . ' ' . $lookup['user']['nachname']) ?></strong>
            (<?= h($lookup['user']['username']) ?>)</p>
        <p>Aktuelles Guthaben: <strong><?= money((float)$lookup['user']['guthaben']) ?></strong></p>
        <form method="post" action="scan.php">
            <input type="hidden" name="action" value="charge">
            <input type="hidden" name="user_id" value="<?= (int)$lookup['user']['id'] ?>">
            <label class="fld">Betrag (€)</label>
            <input type="number" name="betrag" step="0.50" min="0.50" value="" required autofocus>
            <div style="height:10px"></div>
            <button class="btn ok" type="submit">Abbuchung durchführen</button>
        </form>
    </div>
<?php elseif ($lookupType === 'ride' && $lookup): ?>
    <div class="card" style="max-width:560px">
        <h2>🚗 Fahrt #<?= (int)$lookup['ride']['id'] ?></h2>
        <p class="muted">Status: <strong><?= h($lookup['ride']['status']) ?></strong> · Betrag: <?= money((float)$lookup['ride']['betrag']) ?></p>
        <?php if ($lookup['ride']['status'] === 'unterwegs'): ?>
            <form method="post" action="scan.php">
                <input type="hidden" name="action" value="complete_ride">
                <input type="hidden" name="ride_id" value="<?= (int)$lookup['ride']['id'] ?>">
                <button class="btn ok" type="submit">Ankunft bestätigen (Scan 2) – Fahrer auszahlen</button>
            </form>
        <?php else: ?>
            <p class="muted">Scan 2 (Auszahlung) erst nach Einstieg (Scan 1) möglich.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<script>document.getElementById('qr-input')?.focus();</script>

<?php include __DIR__ . '/../footer.php'; ?>
