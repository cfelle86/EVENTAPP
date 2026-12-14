<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'DJ-Chart-Game';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_song') {
        $titel = trim($_POST['titel'] ?? '');
        $kuenstler = trim($_POST['kuenstler'] ?? '');
        if ($titel === '') {
            set_flash('Titel fehlt.', 'error');
        } else {
            db()->prepare('INSERT INTO charts_songs (titel, kuenstler, aktiv) VALUES (?, ?, 1)')->execute([$titel, $kuenstler]);
            set_flash('Song hinzugefügt.');
        }
    } elseif ($action === 'toggle_song') {
        db()->prepare('UPDATE charts_songs SET aktiv = 1 - aktiv WHERE id = ?')->execute([(int)$_POST['id']]);
    } elseif ($action === 'delete_song') {
        db()->prepare('DELETE FROM charts_songs WHERE id = ?')->execute([(int)$_POST['id']]);
        set_flash('Song gelöscht.');
    } elseif ($action === 'save_settings') {
        set_setting('charts_einsatz', (string)max(0, min(20, (float)($_POST['einsatz'] ?? 1))));
        set_setting('charts_gewinn', (string)max(0, min(100, (float)($_POST['gewinn'] ?? 2))));
        set_setting('charts_gueltig_minuten', (string)max(5, min(1440, (int)($_POST['gueltig_minuten'] ?? 240))));
        set_flash('Chart-Einstellungen gespeichert.');
    } elseif ($action === 'start_runde') {
        $ids = array_map('intval', $_POST['songs'] ?? []);
        $ids = array_values(array_filter($ids, fn($i) => $i > 0));
        if (count($ids) < 2) {
            set_flash('Mindestens 2 Songs auswählen.', 'error');
        } else {
            $offene = db()->query("SELECT id FROM charts_runden WHERE status = 'offen'")->fetchAll();
            foreach ($offene as $o) {
                db()->prepare("UPDATE charts_runden SET status = 'beendet', ended_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), (int)$o['id']]);
            }
            db()->prepare('INSERT INTO charts_runden (songs, status, started_at) VALUES (?, ?, ?)')
                ->execute([implode(',', $ids), 'offen', date('Y-m-d H:i:s')]);
            set_flash('Chart-Runde gestartet mit ' . count($ids) . ' Songs.');
        }
    } elseif ($action === 'close_runde') {
        $rid = (int)($_POST['runde_id'] ?? 0);
        $songId = (int)($_POST['gewinner_song_id'] ?? 0);
        $st = db()->prepare("SELECT * FROM charts_runden WHERE id = ? AND status = 'offen'");
        $st->execute([$rid]);
        $r = $st->fetch();
        if (!$r) {
            set_flash('Runde nicht gefunden oder bereits beendet.', 'error');
        } else {
            db()->prepare("UPDATE charts_runden SET status = 'beendet', gewinner_song_id = ?, ended_at = ? WHERE id = ?")
                ->execute([$songId > 0 ? $songId : null, date('Y-m-d H:i:s'), $rid]);
            if ($songId > 0) {
                $gewinner = charts_payout(['id' => $rid, 'gewinner_song_id' => $songId]);
                set_flash('Runde beendet. Gewinner-Song gesetzt, ' . $gewinner . ' Gewinner ausgezahlt.');
            } else {
                set_flash('Runde ohne Gewinner beendet (keine Auszahlung).');
            }
        }
    }
    header('Location: charts.php');
    exit;
}

$songs = db()->query('SELECT * FROM charts_songs ORDER BY id DESC')->fetchAll();
$runde = charts_offene_runde();
$stimmen = [];
if ($runde) {
    $st = db()->prepare('SELECT song_id, COUNT(*) AS c FROM charts_votes WHERE runde_id = ? GROUP BY song_id');
    $st->execute([(int)$runde['id']]);
    foreach ($st->fetchAll() as $row) $stimmen[(int)$row['song_id']] = (int)$row['c'];
}
$einsatz = (float)boerse_setting('charts_einsatz', 1);
$gewinn = (float)boerse_setting('charts_gewinn', 2);
$gueltig = (int)boerse_setting('charts_gueltig_minuten', 240);

include __DIR__ . '/../header.php';
?>

<h1>🎵 DJ-Chart-Game</h1>
<p class="muted">Nutzer tippen auf <a href="../charts.php">charts.php</a>, welcher Song als Nächstes läuft. Richtige Tipps gewinnen, falsche verlieren ihren Einsatz.</p>

<?php if ($runde): ?>
<div class="card">
    <h2>Aktive Runde #<?= (int)$runde['id'] ?></h2>
    <p class="muted">Gestartet: <?= h(date('d.m.Y H:i', strtotime((string)$runde['started_at']))) ?> · Live-Stimmen (Seite neu laden zum Aktualisieren)</p>
    <form method="post">
        <input type="hidden" name="action" value="close_runde">
        <input type="hidden" name="runde_id" value="<?= (int)$runde['id'] ?>">
        <div class="table-wrap">
            <table class="list">
                <tr><th></th><th>Song</th><th>Künstler</th><th>Stimmen</th></tr>
                <?php foreach ($runde['songs_list'] as $s): if (!$s) continue; $sid = (int)$s['id']; ?>
                    <tr>
                        <td><input type="radio" name="gewinner_song_id" value="<?= $sid ?>"></td>
                        <td><?= h($s['titel']) ?></td>
                        <td class="muted"><?= h($s['kuenstler']) ?></td>
                        <td><strong><?= $stimmen[$sid] ?? 0 ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
        <p class="muted">Gewinner-Song oben auswählen und Runde beenden – alle richtigen Tipps bekommen automatisch <strong><?= money($gewinn) ?></strong> gutgeschrieben.</p>
        <button class="btn" type="submit">🏁 Runde beenden & auszahlen</button>
    </form>
</div>
<?php else: ?>
<div class="card">
    <h2>Neue Runde starten</h2>
    <form method="post">
        <input type="hidden" name="action" value="start_runde">
        <?php if (!$songs): ?>
            <p class="muted">Erst Songs anlegen.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="list">
                    <tr><th>Auswahl</th><th>Song</th><th>Künstler</th><th>Status</th></tr>
                    <?php foreach ($songs as $s): ?>
                        <tr>
                            <td><input type="checkbox" name="songs[]" value="<?= (int)$s['id'] ?>" <?= (int)$s['aktiv'] ? 'checked' : '' ?>></td>
                            <td><?= h($s['titel']) ?></td>
                            <td class="muted"><?= h($s['kuenstler']) ?></td>
                            <td><?= (int)$s['aktiv'] ? '<span class="ok">aktiv</span>' : '<span class="muted">inaktiv</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <button class="btn" type="submit">▶️ Runde starten (bis zu 5 Songs)</button>
        <?php endif; ?>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h2>Einstellungen</h2>
    <form method="post">
        <input type="hidden" name="action" value="save_settings">
        <div class="form-row">
            <label>Einsatz pro Tipp (€) <input type="number" step="0.5" min="0" max="20" name="einsatz" value="<?= h((string)$einsatz) ?>"></label>
            <label>Gewinn bei richtigem Tipp (€) <input type="number" step="0.5" min="0" max="100" name="gewinn" value="<?= h((string)$gewinn) ?>"></label>
            <label>Gewinn gültig (Minuten) <input type="number" min="5" max="1440" name="gueltig_minuten" value="<?= (int)$gueltig ?>"></label>
        </div>
        <button class="btn" type="submit">Speichern</button>
    </form>
</div>

<div class="card">
    <h2>Song-Pool</h2>
    <form method="post" class="form-row">
        <input type="hidden" name="action" value="save_song">
        <label>Titel <input type="text" name="titel" required maxlength="120"></label>
        <label>Künstler <input type="text" name="kuenstler" maxlength="120"></label>
        <button class="btn" type="submit">+ Song hinzufügen</button>
    </form>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Song</th><th>Künstler</th><th>Status</th><th></th></tr>
            <?php foreach ($songs as $s): ?>
                <tr>
                    <td><?= h($s['titel']) ?></td>
                    <td class="muted"><?= h($s['kuenstler']) ?></td>
                    <td><?= (int)$s['aktiv'] ? 'aktiv' : 'inaktiv' ?></td>
                    <td>
                        <form method="post" style="display:inline">
                            <input type="hidden" name="action" value="toggle_song"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <button class="btn small ghost" type="submit"><?= (int)$s['aktiv'] ? 'Deaktivieren' : 'Aktivieren' ?></button>
                        </form>
                        <form method="post" style="display:inline">
                            <input type="hidden" name="action" value="delete_song"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <button class="btn small ghost" type="submit">Löschen</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
