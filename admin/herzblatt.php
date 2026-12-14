<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Herzblatt';
$base = '../';
$u = require_admin();

$S = herz_settings();
herz_seed_vorschlaege();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_settings') {
        set_setting('hb_aktiv', isset($_POST['aktiv']) ? '1' : '0');
        set_setting('hb_num_min', (string)max(100, min(9999, (int)($_POST['num_min'] ?? 200))));
        set_setting('hb_num_max', (string)max(100, min(9999, (int)($_POST['num_max'] ?? 500))));
        set_setting('hb_preis', (string)max(0, (float)($_POST['preis'] ?? 0.5)));
        set_setting('hb_dynamisch', isset($_POST['dynamisch']) ? '1' : '0');
        set_setting('hb_max_preis', (string)max(0, (float)($_POST['max_preis'] ?? 2)));
        set_setting('hb_text_max', (string)max(40, min(500, (int)($_POST['text_max'] ?? 160))));
        set_setting('hb_beamer_sek', (string)max(4, min(60, (int)($_POST['beamer_sek'] ?? 8))));
        set_setting('hb_moderation', isset($_POST['moderation']) ? '1' : '0');
        set_setting('hb_preis_fenster_min', (string)max(3, min(60, (int)($_POST['preis_fenster_min'] ?? 10))));
        set_flash('Herzblatt-Einstellungen gespeichert.');
    } elseif ($action === 'freigeben') {
        db()->prepare("UPDATE herz_nachrichten SET status = 'freigegeben' WHERE id = ? AND status = 'wartet'")->execute([(int)($_POST['id'] ?? 0)]);
        set_flash('Nachricht freigegeben – sie erscheint auf dem Beamer.');
    } elseif ($action === 'ablehnen') {
        db()->prepare("UPDATE herz_nachrichten SET status = 'abgelehnt' WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        set_flash('Nachricht abgelehnt.');
    } elseif ($action === 'loeschen') {
        db()->prepare('DELETE FROM herz_nachrichten WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
        set_flash('Nachricht gelöscht.');
    } elseif ($action === 'neue_runde') {
        db()->prepare('DELETE FROM herz_nachrichten')->execute();
        db()->prepare('UPDATE users SET herz_nummer = NULL')->execute();
        db()->prepare('DELETE FROM herz_vorschlag_genutzt')->execute();
        set_flash('Neue Runde gestartet: alle Nachrichten gelöscht, Herz-Nummern neu verteilt, Vorschläge zurückgesetzt.');
    }
    header('Location: herzblatt.php');
    exit;
}

$stats = herz_stats();
$stWartend = db()->query("SELECT n.*, u.username, u.vorname, u.geschlecht, u.geburtsdatum FROM herz_nachrichten n JOIN users u ON u.id = n.user_id WHERE n.status = 'wartet' ORDER BY n.id ASC");
$wartend = $stWartend->fetchAll();
$stNeueste = db()->query('SELECT n.*, u.username, u.vorname FROM herz_nachrichten n JOIN users u ON u.id = n.user_id ORDER BY n.id DESC LIMIT 25');
$neueste = $stNeueste->fetchAll();
$topSchreiber = db()->query('SELECT u.username, u.vorname, COUNT(*) AS n, SUM(n.preis) AS summe FROM herz_nachrichten n JOIN users u ON u.id = n.user_id GROUP BY n.user_id, u.username, u.vorname ORDER BY n DESC LIMIT 10')->fetchAll();
include __DIR__ . '/../header.php';
?>

<h1>💘 Herzblatt / Single-Party</h1>
<p class="muted">Beamer-Ansicht für den Saal: <a href="../beamer.php" target="_blank">beamer.php</a> · Nutzerseite: <a href="../herzblatt.php">herzblatt.php</a></p>

<div class="card">
    <h2>⚙️ Einstellungen</h2>
    <form method="post" action="herzblatt.php">
        <input type="hidden" name="action" value="save_settings">
        <div class="fldrow">
            <div><label class="fld"><input type="checkbox" name="aktiv" <?= $S['aktiv'] ? 'checked' : '' ?>> Herzblatt aktiv</label></div>
            <div><label class="fld"><input type="checkbox" name="moderation" <?= $S['moderation'] ? 'checked' : '' ?>> Nachrichten erst nach Freigabe zeigen</label></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Herz-Nummern von</label><input type="number" name="num_min" min="100" max="9999" value="<?= (int)$S['num_min'] ?>"></div>
            <div><label class="fld">bis</label><input type="number" name="num_max" min="100" max="9999" value="<?= (int)$S['num_max'] ?>"></div>
            <div><label class="fld">Max. Textlänge (Zeichen)</label><input type="number" name="text_max" min="40" max="500" value="<?= (int)$S['text_max'] ?>"></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Grundpreis pro Nachricht (€)</label><input type="number" name="preis" min="0" step="0.10" value="<?= (float)$S['preis'] ?>"></div>
            <div><label class="fld"><input type="checkbox" name="dynamisch" <?= $S['dynamisch'] ? 'checked' : '' ?>> Dynamischer Preis</label></div>
            <div><label class="fld">Maximalpreis (€)</label><input type="number" name="max_preis" min="0" step="0.10" value="<?= (float)$S['max_preis'] ?>"></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Preis-Fenster (Minuten, 0 Nachr. = Preis 0)</label><input type="number" name="preis_fenster_min" min="3" max="60" value="<?= (int)$S['preis_fenster_min'] ?>"></div>
            <div><label class="fld">Beamer: Sekunden pro Nachricht</label><input type="number" name="beamer_sek" min="4" max="60" value="<?= (int)$S['beamer_sek'] ?>"></div>
        </div>
        <p class="muted">Dynamik: keine Nachricht im Zeitfenster = Preis <?= money(0) ?>. Jede weitere Nachricht im Fenster erhöht den Preis (Grundpreis × 1,5 pro Nachricht), gedeckelt beim Maximalpreis.</p>
        <button class="btn" type="submit">💾 Speichern</button>
    </form>
</div>

<div class="card">
    <h2>📊 Statistik</h2>
    <p>Nachrichten insgesamt: <strong><?= $stats['gesamt'] ?></strong> · Umsatz: <strong><?= money($stats['umsatz']) ?></strong> · warten auf Freigabe: <strong><?= $stats['wartend'] ?></strong></p>
    <?php if ($topSchreiber): ?>
        <div class="table-wrap">
            <table class="list">
                <tr><th>Nutzer</th><th>Nachrichten</th><th>Ausgegeben</th></tr>
                <?php foreach ($topSchreiber as $t): ?>
                    <tr><td><?= h($t['vorname']) ?> (<?= h($t['username']) ?>)</td><td><?= (int)$t['n'] ?></td><td><?= money((float)$t['summe']) ?></td></tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>
    <form method="post" action="herzblatt.php" onsubmit="return confirm('Wirklich neue Runde starten? Alle Nachrichten und Herz-Nummern werden gelöscht.');">
        <input type="hidden" name="action" value="neue_runde">
        <button class="btn ghost" type="submit">🔄 Neue Runde starten (alles zurücksetzen)</button>
    </form>
</div>

<?php if ($wartend): ?>
<div class="card">
    <h2>⏳ Warten auf Freigabe (<?= count($wartend) ?>)</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Von</th><th>An</th><th>Art</th><th>Text</th><th></th></tr>
            <?php foreach ($wartend as $w): ?>
                <tr>
                    <td><?= h($w['vorname']) ?> (<?= h(gender_age($w)) ?>)</td>
                    <td>❤️#<?= (int)$w['ziel_nummer'] ?></td>
                    <td><?= $w['art'] === 'suche' ? '🔍' : ($w['art'] === 'biete' ? '🌟' : '💬') ?></td>
                    <td><?= h((string)$w['text']) ?></td>
                    <td>
                        <form method="post" action="herzblatt.php" style="display:inline"><input type="hidden" name="action" value="freigeben"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button class="btn small ok" type="submit">✅ Freigeben</button></form>
                        <form method="post" action="herzblatt.php" style="display:inline"><input type="hidden" name="action" value="ablehnen"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button class="btn small ghost" type="submit">🚫 Ablehnen</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <h2>📜 Letzte Nachrichten</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Von</th><th>An</th><th>Text</th><th>Kosten</th><th>Status</th><th></th></tr>
            <?php foreach ($neueste as $n): ?>
                <tr>
                    <td><?= h($n['vorname']) ?> (<?= h($n['username']) ?>)</td>
                    <td>❤️#<?= (int)$n['ziel_nummer'] ?></td>
                    <td><?= h((string)$n['text']) ?></td>
                    <td><?= money((float)$n['preis']) ?></td>
                    <td><?= $n['status'] === 'wartet' ? '⏳' : ($n['status'] === 'freigegeben' ? '📡' : ($n['status'] === 'gezeigt' ? '✅' : '🚫')) ?></td>
                    <td>
                        <form method="post" action="herzblatt.php"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button class="btn small ghost" type="submit">🗑️</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$neueste): ?><tr><td colspan="6" class="muted">Noch keine Nachrichten.</td></tr><?php endif; ?>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
