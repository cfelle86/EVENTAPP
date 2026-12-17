<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Umfragen';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_frage') {
        $frage = trim($_POST['frage'] ?? '');
        if ($frage !== '') {
            $typ = ($_POST['typ'] ?? 'text') === 'auswahl' ? 'auswahl' : 'text';
            $optionen = $typ === 'auswahl'
                ? implode("\n", array_filter(array_map('trim', explode("\n", (string)$_POST['optionen']))))
                : '';
            db()->prepare('INSERT INTO umfrage_fragen (frage, typ, optionen, aktiv) VALUES (?, ?, ?, 1)')
                ->execute([$frage, $typ, $optionen]);
            set_flash('Frage hinzugefügt.');
        } else {
            set_flash('Fragetext fehlt.', 'error');
        }
    } elseif ($action === 'toggle_frage') {
        db()->prepare('UPDATE umfrage_fragen SET aktiv = 1 - aktiv WHERE id = ?')->execute([(int)$_POST['id']]);
    } elseif ($action === 'delete_frage') {
        db()->prepare('DELETE FROM umfrage_antworten WHERE frage_id = ?')->execute([(int)$_POST['id']]);
        db()->prepare('DELETE FROM umfrage_fragen WHERE id = ?')->execute([(int)$_POST['id']]);
        set_flash('Frage und Antworten gelöscht.');
    } elseif ($action === 'save_settings') {
        set_setting('umfrage_anzahl', (string)max(1, min(5, (int)($_POST['anzahl'] ?? 2))));
        set_setting('umfrage_intervall', (string)max(1, min(50, (int)($_POST['intervall'] ?? 1))));
        set_flash('Umfrage-Einstellungen gespeichert.');
    }
    header('Location: umfragen.php');
    exit;
}

$fragen = db()->query('SELECT * FROM umfrage_fragen ORDER BY id ASC')->fetchAll();
$anzahl = umfrage_anzahl();
$intervall = umfrage_intervall();

include __DIR__ . '/../header.php';
?>

<h1>⚡ Trend-Umfragen</h1>
<p class="muted">Einmalige Fragen für Gäste – z. B. Lieblingsgetränk oder DJ-Wunsch. Antworten landen in der <a href="umsatz.php">Umsatz-Analyse</a>.</p>

<div class="card">
    <h2>Fragen verwalten</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>#</th><th>Frage</th><th>Typ</th><th>Antworten</th><th>Status</th><th></th></tr>
            <?php foreach ($fragen as $f):
                $st = db()->prepare('SELECT COUNT(*) AS c FROM umfrage_antworten WHERE frage_id = ?');
                $st->execute([(int)$f['id']]);
                $cnt = (int)$st->fetch()['c'];
            ?>
            <tr>
                <td><?= (int)$f['id'] ?></td>
                <td><?= h($f['frage']) ?><?= $f['optionen'] !== '' ? '<br><small class="muted">Optionen: ' . h(str_replace("\n", ' · ', $f['optionen'])) . '</small>' : '' ?></td>
                <td><?= $f['typ'] === 'auswahl' ? 'Auswahl' : 'Freitext' ?></td>
                <td><?= $cnt ?></td>
                <td><?= (int)$f['aktiv'] ? '✅ aktiv' : '⏸ inaktiv' ?></td>
                <td>
                    <form method="post" style="display:inline"><input type="hidden" name="action" value="toggle_frage"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn small ghost" type="submit"><?= (int)$f['aktiv'] ? 'Deaktivieren' : 'Aktivieren' ?></button></form>
                    <form method="post" style="display:inline" onsubmit="return confirm('Frage und alle Antworten löschen?')"><input type="hidden" name="action" value="delete_frage"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn small ghost" type="submit">Löschen</button></form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <form method="post" class="form-row" style="margin-top:12px">
        <input type="hidden" name="action" value="add_frage">
        <label>Frage <input type="text" name="frage" required maxlength="200" style="width:280px"></label>
        <label>Typ <select name="typ">
            <option value="text">Freitext</option>
            <option value="auswahl">Auswahl</option>
        </select></label>
        <label>Optionen (eine pro Zeile, nur bei Auswahl) <textarea name="optionen" rows="2" style="width:200px"></textarea></label>
        <button class="btn" type="submit">+ Frage hinzufügen</button>
    </form>
</div>

<div class="card">
    <h2>Ausspielung</h2>
    <form method="post">
        <input type="hidden" name="action" value="save_settings">
        <div class="form-row">
            <label>Fragen pro Runde (1–5) <input type="number" min="1" max="5" name="anzahl" value="<?= $anzahl ?>"></label>
            <label>Popup bei jeder … App-Öffnung <select name="intervall">
                <option value="1"<?= $intervall === 1 ? ' selected' : '' ?>>jede Öffnung</option>
                <option value="2"<?= $intervall === 2 ? ' selected' : '' ?>>jede 2. Öffnung</option>
                <option value="3"<?= $intervall === 3 ? ' selected' : '' ?>>jede 3. Öffnung</option>
                <option value="5"<?= $intervall === 5 ? ' selected' : '' ?>>jede 5. Öffnung</option>
                <option value="10"<?= $intervall === 10 ? ' selected' : '' ?>>jede 10. Öffnung</option>
            </select></label>
        </div>
        <p class="muted">Jede Frage wird pro Gast nur einmal gestellt. Gäste, die alles beantwortet haben, sehen kein Popup mehr.</p>
        <button class="btn" type="submit">Speichern</button>
    </form>
</div>

<div class="card">
    <h2>📈 Auswertung</h2>
    <?php if (!$fragen): ?>
        <p class="muted">Noch keine Fragen angelegt.</p>
    <?php endif; ?>
    <?php foreach ($fragen as $f):
        $st = db()->prepare('SELECT antwort, COUNT(*) AS c FROM umfrage_antworten WHERE frage_id = ? GROUP BY antwort ORDER BY c DESC LIMIT 12');
        $st->execute([(int)$f['id']]);
        $top = $st->fetchAll();
        $ges = 0;
        foreach ($top as $t) $ges += (int)$t['c'];
        $stG = db()->prepare('SELECT COUNT(*) AS c FROM umfrage_antworten WHERE frage_id = ?');
        $stG->execute([(int)$f['id']]);
        $gesamt = (int)$stG->fetch()['c'];
    ?>
        <h3 style="margin:14px 0 4px"><?= h($f['frage']) ?> <?= (int)$f['aktiv'] ? '' : '⏸' ?></h3>
        <p class="muted"><?= $gesamt ?> Antwort<?= $gesamt === 1 ? '' : 'en' ?></p>
        <?php if ($top): ?>
        <div class="table-wrap">
            <table class="list">
                <?php foreach ($top as $t): ?>
                <tr>
                    <td style="width:60%"><?= h($t['antwort']) ?></td>
                    <td><?= (int)$t['c'] ?>× (<?= $gesamt ? round((int)$t['c'] / $gesamt * 100) : 0 ?> %)</td>
                    <td><div style="background:#1f6feb;height:10px;border-radius:5px;width:<?= $gesamt ? max(2, round((int)$t['c'] / $gesamt * 100)) : 0 ?>%"></div></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>
        <?php else: ?>
        <p class="muted">Noch keine Antworten.</p>
        <?php endif; ?>
    <?php endforeach; ?>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
