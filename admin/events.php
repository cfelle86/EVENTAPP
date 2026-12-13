<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Events';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $titel = trim($_POST['titel'] ?? '');
        $datum = $_POST['datum'] ?? '';
        if ($titel !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) {
            db()->prepare('INSERT INTO events (titel, datum, beschreibung) VALUES (?, ?, ?)')
                ->execute([$titel, $datum, trim($_POST['beschreibung'] ?? '')]);
            set_flash('Event angelegt.');
        }
    } elseif ($action === 'delete') {
        db()->prepare('DELETE FROM events WHERE id = ?')->execute([(int)$_POST['id']]);
        set_flash('Event gelöscht.', 'error');
    }
    header('Location: events.php');
    exit;
}

$events = db()->query('SELECT * FROM events ORDER BY datum')->fetchAll();

include __DIR__ . '/../header.php';
?>

<h1>🎉 Events verwalten</h1>

<div class="card">
    <h2>Neues Event</h2>
    <form method="post" action="events.php">
        <input type="hidden" name="action" value="add">
        <div class="fldrow">
            <div><label class="fld">Titel</label><input type="text" name="titel" required></div>
            <div><label class="fld">Datum</label><input type="date" name="datum" required></div>
        </div>
        <label class="fld">Beschreibung</label>
        <textarea name="beschreibung" rows="2"></textarea>
        <div style="height:10px"></div>
        <button class="btn" type="submit">Event speichern</button>
    </form>
</div>

<div class="card">
    <h2>Alle Events (<?= count($events) ?>)</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Datum</th><th>Titel</th><th>Beschreibung</th><th></th></tr>
            <?php foreach ($events as $e): ?>
                <tr>
                    <td><?= h(date('d.m.Y', strtotime($e['datum']))) ?></td>
                    <td><strong><?= h($e['titel']) ?></strong></td>
                    <td class="muted"><?= h($e['beschreibung']) ?></td>
                    <td>
                        <form method="post" action="events.php" onsubmit="return confirm('Event löschen?')">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                            <button class="btn small danger" type="submit">🗑</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
