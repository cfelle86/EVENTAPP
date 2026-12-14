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

    if ($action === 'einloesen') {
        $gid = (int)$_POST['gewinn_id'];
        $st = db()->prepare("SELECT * FROM gewinne WHERE id = ? AND status = 'offen'");
        $st->execute([$gid]);
        $g = $st->fetch();
        if ($g) {
            db()->prepare("UPDATE gewinne SET status = 'eingeloest' WHERE id = ?")->execute([$gid]);
            $target = fetch_user((int)$g['user_id']);
            set_flash('✅ Freikarte von ' . ($target ? $target['vorname'] : 'Nutzer #' . $g['user_id']) . ' eingelöst. Guten Appetit bzw. gutes Spiel!');
        } else {
            set_flash('Freikarte nicht (mehr) gültig – evtl. bereits eingelöst oder abgelaufen.', 'error');
        }
        header('Location: scan.php');
        exit;
    } elseif ($action === 'lookup' && count($parts) === 3 && in_array($parts[0], ['MFR-PAY', 'MFR-RIDE', 'MFR-FREE'], true)) {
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
    } elseif ($action === 'lookup' && count($parts) === 3 && $parts[0] === 'MFR-FREE') {
        $st = db()->prepare("SELECT g.*, a.titel AS aktion_titel FROM gewinne g LEFT JOIN aktionen a ON a.id = g.aktion_id WHERE g.user_id = ? AND g.code = ? AND g.status = 'offen'");
        $st->execute([(int)$parts[1], $code]);
        $g = $st->fetch();
        if ($g) {
            if ($g['verfaellt_am'] && $g['verfaellt_am'] <= date('Y-m-d H:i:s')) {
                gewinne_settle((int)$g['user_id']);
                set_flash('Diese Freikarte ist abgelaufen (' . $g['verfaellt_am'] . ').', 'error');
            } else {
                $lookup = ['type' => 'free', 'gewinn' => $g];
                $lookupType = 'free';
            }
        } else {
            set_flash('Unbekannter oder bereits eingelöster Freikarten-QR-Code.', 'error');
        }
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
<?php elseif ($lookupType === 'free' && $lookup): ?>
    <div class="card" style="max-width:560px">
        <h2>🎟️ Freikarte einlösen</h2>
        <p class="muted">Aktion: <strong><?= h($lookup['gewinn']['aktion_titel'] ?? 'Aktion') ?></strong>
            <?= $lookup['gewinn']['verfaellt_am'] ? '· gültig bis ' . h($lookup['gewinn']['verfaellt_am']) : '' ?></p>
        <form method="post" action="scan.php">
            <input type="hidden" name="action" value="einloesen">
            <input type="hidden" name="gewinn_id" value="<?= (int)$lookup['gewinn']['id'] ?>">
            <button class="btn ok" type="submit">✅ Freikarte bestätigen (Eintritt gewähren)</button>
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
