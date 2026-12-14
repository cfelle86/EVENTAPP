<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Fahrten & Gesuche';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'delete_offer') {
        $id = (int)$_POST['id'];
        db()->prepare('DELETE FROM bids WHERE offer_id = ?')->execute([$id]);
        db()->prepare('DELETE FROM ride_offers WHERE id = ?')->execute([$id]);
        set_flash('Fahrtangebot #' . $id . ' gelöscht – der gelbe Streifen ist von der Karte entfernt.', 'error');
    } elseif ($action === 'delete_request') {
        $id = (int)$_POST['id'];
        db()->prepare('DELETE FROM ride_requests WHERE id = ?')->execute([$id]);
        set_flash('Gesuch #' . $id . ' gelöscht.', 'error');
    }
    header('Location: fahrten.php');
    exit;
}

$offers = db()->query(
    'SELECT o.*, u.username, u.vorname, (SELECT COUNT(*) FROM bids b WHERE b.offer_id = o.id) AS bid_count FROM ride_offers o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC'
)->fetchAll();
$requests = db()->query(
    'SELECT r.*, u.username, u.vorname, u.geburtsdatum, u.geschlecht FROM ride_requests r JOIN users u ON u.id = r.user_id ORDER BY r.id DESC'
)->fetchAll();

include __DIR__ . '/../header.php';
?>

<h1>🗺️ Fahrten & Gesuche</h1>
<p class="muted">Moderation der Karte: hier kannst du gelbe Streifen (Fahrtangebote) und Mitfahr-Gesuche entfernen. Laufende Fahrten (reserviert/unterwegs) werden nicht gelöscht.</p>

<div class="card">
    <h2>🚗 Fahrtangebote / gelbe Streifen (<?= count($offers) ?>)</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>#</th><th>Fahrer</th><th>Richtung</th><th>Hin</th><th>Zurück</th><th>Streifen</th><th>Gebote</th><th>Status</th><th>Angelegt</th><th>Aktion</th></tr>
            <?php if (!$offers): ?>
                <tr><td colspan="10" class="muted">Keine Angebote vorhanden.</td></tr>
            <?php endif; ?>
            <?php foreach ($offers as $o): ?>
                <tr>
                    <td><?= (int)$o['id'] ?></td>
                    <td><?= h($o['username']) ?> (<?= h($o['vorname']) ?>)</td>
                    <td><?= h(richtung_text($o['richtung'])) ?></td>
                    <td><?= (int)$o['hin_flexibel'] ? 'flexibel' : h(($o['hin_von'] ?? '?') . '–' . ($o['hin_bis'] ?? '?')) ?></td>
                    <td><?= (int)$o['zurueck_flexibel'] ? 'flexibel' : h(($o['zurueck_von'] ?? '?') . '–' . ($o['zurueck_bis'] ?? '?')) ?></td>
                    <td><?= h($o['breite_km']) ?> km</td>
                    <td><?= (int)$o['bid_count'] ?></td>
                    <td><?= (int)$o['aktiv'] ? '<span class="chip">aktiv</span>' : '<span class="chip">inaktiv</span>' ?></td>
                    <td class="muted"><?= h(substr((string)$o['created_at'], 0, 16)) ?></td>
                    <td>
                        <form method="post" action="fahrten.php" onsubmit="return confirm('Angebot #<?= (int)$o['id'] ?> wirklich löschen? Der gelbe Streifen verschwindet von der Karte.')">
                            <input type="hidden" name="action" value="delete_offer">
                            <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                            <button class="btn small danger" type="submit">🗑 Löschen</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<div class="card">
    <h2>🙋 Mitfahr-Gesuche (<?= count($requests) ?>)</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>#</th><th>Gesuchender</th><th>Wer sucht</th><th>Personen</th><th>Gebot</th><th>Status</th><th>Angelegt</th><th>Aktion</th></tr>
            <?php if (!$requests): ?>
                <tr><td colspan="8" class="muted">Keine Gesuche vorhanden.</td></tr>
            <?php endif; ?>
            <?php foreach ($requests as $r): ?>
                <?php
                $gruppen = [];
                if (!empty($r['gruppen'])) {
                    $decoded = json_decode((string)$r['gruppen'], true);
                    if (is_array($decoded)) {
                        foreach ($decoded as $g) {
                            if (isset($g['g'], $g['alter'])) {
                                $gruppen[] = $g['g'] . (int)$g['alter'];
                            }
                        }
                    }
                }
                $zusammensetzung = $r['geschlecht'] . age($r['geburtsdatum']) . ($gruppen ? ' + ' . implode(' + ', $gruppen) : '');
                ?>
                <tr>
                    <td><?= (int)$r['id'] ?></td>
                    <td><?= h($r['username']) ?> (<?= h($r['vorname']) ?>)</td>
                    <td><?= h($zusammensetzung) ?></td>
                    <td><?= (int)$r['personenzahl'] ?></td>
                    <td><?= money((float)$r['gebot']) ?></td>
                    <td><span class="chip"><?= h($r['status']) ?></span></td>
                    <td class="muted"><?= h(substr((string)$r['created_at'], 0, 16)) ?></td>
                    <td>
                        <form method="post" action="fahrten.php" onsubmit="return confirm('Gesuch #<?= (int)$r['id'] ?> wirklich löschen?')">
                            <input type="hidden" name="action" value="delete_request">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <button class="btn small danger" type="submit">🗑 Löschen</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
