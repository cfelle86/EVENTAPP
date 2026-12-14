<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Tickets';
$activePage = 'index';
$u = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'kaufen') {
        $res = ticket_kaufen($u, (int)($_POST['typ_id'] ?? 0));
        set_flash($res['ok'] ? '🎟️ Ticket "' . $res['name'] . '" gekauft! Dein QR-Code liegt unter "Bezahlen".' : ($res['error'] ?? 'Fehler.'), $res['ok'] ? 'ok' : 'error');
    }
    header('Location: tickets.php');
    exit;
}

$events = db()->query('SELECT * FROM events ORDER BY datum ASC LIMIT 6')->fetchAll();
$meine = tickets_meine((int)$u['id']);

include __DIR__ . '/header.php';
?>

<h1>🎟️ Tickets</h1>
<p class="muted">Ticket-Angebote für die nächsten Events – bezahlt wird direkt mit deinem Party-Guthaben.</p>

<?php if (!$events): ?>
    <div class="card"><p class="muted">Noch keine Events angelegt.</p></div>
<?php endif; ?>

<?php foreach ($events as $e): $typen = ticket_typen_fuer_event((int)$e["id"], $u); ?>
    <div class="card">
        <h2><?= h($e['titel']) ?> <span class="muted">· <?= h(date('d.m.Y', strtotime((string)$e['datum']))) ?></span></h2>
        <?php if (!$typen): ?>
            <p class="muted">Für dieses Event gibt es noch keine Ticket-Angebote.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="list">
                    <tr><th>Ticket</th><th>Preis</th><th>Bedingung</th><th></th></tr>
                    <?php foreach ($typen as $t): ?>
                        <tr>
                            <td><strong><?= h($t['name']) ?></strong></td>
                            <td><?= (float)$t['preis'] > 0 ? money((float)$t['preis']) : '🎉 Kostenlos' ?></td>
                            <td class="muted"><?= $t['einlass_bis'] ? '⏰ Nur Einlass bis ' . h($t['einlass_bis']) . ' Uhr – bei späterem Erscheinen Differenz nachzahlen (' . (ticket_nachkauf_modus() === 'guthaben' ? 'wird vom Guthaben abgezogen' : 'Zahlung an der Kasse') . ')' : 'Keine Bedingungen' ?></td>
                            <td>
                                <form method="post">
                                    <input type="hidden" name="action" value="kaufen">
                                    <input type="hidden" name="typ_id" value="<?= (int)$t['id'] ?>">
                                    <button class="btn small" type="submit" <?= (float)$u['guthaben'] < (float)$t['preis'] ? 'title="Zu wenig Guthaben"' : '' ?>>Kaufen</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

<?php if ($meine): ?>
<div class="card">
    <h3>Meine Tickets</h3>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Event</th><th>Ticket</th><th>Bezahlt</th><th>Status</th><th>Bedingung</th></tr>
            <?php foreach ($meine as $t): ?>
                <tr>
                    <td><?= h($t['event_titel'] ?? 'alle Events') ?></td>
                    <td><?= h($t['typ_name'] ?? 'Ticket') ?></td>
                    <td><?= (float)$t['preis_bezahlt'] > 0 ? money((float)$t['preis_bezahlt']) : 'kostenlos' ?></td>
                    <td><?= $t['status'] === 'gueltig' ? '✅ gültig' : '✔️ eingelöst' ?></td>
                    <td class="muted"><?= $t['einlass_bis'] ? 'bis ' . h($t['einlass_bis']) . ' Uhr' : '–' ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <p class="muted">Deinen Ticket-QR-Code findest du unter <a href="qr.php">Bezahlen</a>.</p>
</div>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
