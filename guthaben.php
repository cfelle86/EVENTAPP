<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Guthaben';
$activePage = 'guthaben';
$u = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'aufladen') {
        $betrag = (float)($_POST['betrag'] ?? 0);
        if ($betrag > 0 && $betrag <= 500) {
            $neu = adjust_balance((int)$u['id'], $betrag, 'aufladung_demo', 'Demo-Aufladung (' . PAYMENT_METHODS[$u['zahlungsart']] . ')');
            set_flash('Guthaben um ' . money($betrag) . ' aufgeladen. Neuer Stand: ' . money($neu) . ' (Demo – PayPal/Stripe/Überweisung werden später live eingebunden).');
        } else {
            set_flash('Ungültiger Betrag.', 'error');
        }
    } elseif ($action === 'zahlungsart') {
        $art = in_array($_POST['zahlungsart'] ?? '', array_keys(PAYMENT_METHODS), true) ? $_POST['zahlungsart'] : 'paypal';
        db()->prepare('UPDATE users SET zahlungsart = ? WHERE id = ?')->execute([$art, (int)$u['id']]);
        set_flash('Zahlungsart geändert: ' . PAYMENT_METHODS[$art]);
    }
    header('Location: guthaben.php');
    exit;
}

gewinne_settle((int)$u['id']);
$offeneGewinne = gewinne_offen((int)$u['id']);

$st = db()->prepare('SELECT * FROM transactions WHERE user_id = ? ORDER BY id DESC LIMIT 50');
$st->execute([(int)$u['id']]);
$transactions = $st->fetchAll();
$u = current_user() ?? $u;

include __DIR__ . '/header.php';
?>

<div class="card center">
    <h2>💰 Mein Party-Guthaben</h2>
    <div class="balance-big"><?= money((float)$u['guthaben']) ?></div>
    <p class="muted">Nicht auszahlbar – nur auf der Website einlösbar (Theke, Mitfahrten).</p>
</div>

<div class="card">
    <h2>Guthaben aufladen</h2>
    <p class="muted">Zahlungsart: <strong><?= h(PAYMENT_METHODS[$u['zahlungsart']]) ?></strong></p>
    <div class="bidbtns">
        <?php foreach ([10, 20, 50] as $b): ?>
            <form method="post" action="guthaben.php" style="display:inline">
                <input type="hidden" name="action" value="aufladen">
                <input type="hidden" name="betrag" value="<?= $b ?>">
                <button class="btn" type="submit">+ <?= $b ?> €</button>
            </form>
        <?php endforeach; ?>
    </div>
    <div class="hint">Demo-Aufladung. PayPal & Stripe (Zahlungsdienstleister) sowie manuelle Freigabe bei Überweisung werden im nächsten Schritt live eingebunden.</div>
</div>

<?php if ($offeneGewinne): ?>
<div class="card">
    <h2>🎯 Offene Gewinne</h2>
    <p class="muted">Guthaben-Gewinne sind bereits im Kontostand enthalten – werden sie nicht rechtzeitig eingelöst, laufen sie ab und werden automatisch abgezogen.</p>
    <div class="gewinn-liste">
        <?php foreach ($offeneGewinne as $g): ?>
            <div class="notif">
                <div><?= $g['art'] === 'freikarte' ? '🎟️ Freikarte' : '💶 <strong>' . money((float)$g['betrag']) . '</strong>' ?> · <?= h($g['titel'] ?? 'Aktion') ?><?= $g['verfaellt_am'] ? ' · <span class="warn">verfällt: ' . h(substr((string)$g['verfaellt_am'], 5, 11)) . '</span>' : '' ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <h2>Zahlungsart ändern</h2>
    <form method="post" action="guthaben.php">
        <input type="hidden" name="action" value="zahlungsart">
        <div class="fldrow">
            <div>
                <select name="zahlungsart">
                    <?php foreach (PAYMENT_METHODS as $key => $label): ?>
                        <option value="<?= h($key) ?>" <?= $u['zahlungsart'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><button class="btn" type="submit">Speichern</button></div>
        </div>
    </form>
</div>

<div class="card">
    <h2>Transaktionen</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Datum</th><th>Typ</th><th>Betrag</th><th>Info</th></tr>
            <?php if (!$transactions): ?>
                <tr><td colspan="4" class="muted">Noch keine Transaktionen.</td></tr>
            <?php endif; ?>
            <?php foreach ($transactions as $t): ?>
                <tr>
                    <td><?= h(substr((string)$t['created_at'], 0, 16)) ?></td>
                    <td><?= h($t['typ']) ?></td>
                    <td style="color:<?= (float)$t['betrag'] >= 0 ? 'var(--ok)' : 'var(--error)' ?>"><?= money((float)$t['betrag']) ?></td>
                    <td class="muted"><?= h($t['info']) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
