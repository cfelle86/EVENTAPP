<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Getränkekarte';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'neu') {
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name !== '') {
            db()->prepare('INSERT INTO getraenke (name, kategorie, groesse, preis, emoji, aktiv, boerse) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([
                    mb_substr($name, 0, 64),
                    mb_substr(trim((string)($_POST['kategorie'] ?? 'sonstiges')), 0, 32),
                    mb_substr(trim((string)($_POST['groesse'] ?? '')), 0, 16),
                    max(0, (float)($_POST['preis'] ?? 0)),
                    mb_substr(trim((string)($_POST['emoji'] ?? '')), 0, 16),
                    isset($_POST['aktiv']) ? 1 : 0,
                    isset($_POST['boerse']) ? 1 : 0,
                ]);
            if (isset($_POST['boerse'])) {
                $preis = max(0, (float)($_POST['preis'] ?? 0));
                $chk = db()->prepare('SELECT COUNT(*) AS c FROM boerse_drinks WHERE name = ?');
                $chk->execute([mb_substr($name, 0, 64)]);
                if ((int)$chk->fetch()['c'] === 0) {
                    db()->prepare('INSERT INTO boerse_drinks (name, basispreis, kurs, min_preis, aktiv) VALUES (?, ?, ?, ?, 1)')
                        ->execute([mb_substr($name, 0, 64), $preis, $preis, max(0.99, $preis * 0.5)]);
                }
            }
            set_flash('Getränk angelegt.');
        } else {
            set_flash('Name fehlt.', 'error');
        }
        header('Location: getraenke.php');
        exit;
    }
    if ($action === 'bearbeiten') {
        $id = (int)$_POST['id'];
        db()->prepare('UPDATE getraenke SET name = ?, kategorie = ?, groesse = ?, preis = ?, emoji = ?, aktiv = ?, boerse = ? WHERE id = ?')
            ->execute([
                mb_substr(trim((string)($_POST['name'] ?? '')), 0, 64),
                mb_substr(trim((string)($_POST['kategorie'] ?? 'sonstiges')), 0, 32),
                mb_substr(trim((string)($_POST['groesse'] ?? '')), 0, 16),
                max(0, (float)($_POST['preis'] ?? 0)),
                mb_substr(trim((string)($_POST['emoji'] ?? '')), 0, 16),
                isset($_POST['aktiv']) ? 1 : 0,
                isset($_POST['boerse']) ? 1 : 0,
                $id,
            ]);
        if (isset($_POST['boerse'])) {
            $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 64);
            $preis = max(0, (float)($_POST['preis'] ?? 0));
            $chk = db()->prepare('SELECT COUNT(*) AS c FROM boerse_drinks WHERE name = ?');
            $chk->execute([$name]);
            if ((int)$chk->fetch()['c'] === 0) {
                db()->prepare('INSERT INTO boerse_drinks (name, basispreis, kurs, min_preis, aktiv) VALUES (?, ?, ?, ?, 1)')
                    ->execute([$name, $preis, $preis, max(0.99, $preis * 0.5)]);
            }
        }
        set_flash('Getränk gespeichert.');
        header('Location: getraenke.php');
        exit;
    }
    if ($action === 'loeschen') {
        db()->prepare('DELETE FROM getraenke WHERE id = ?')->execute([(int)$_POST['id']]);
        set_flash('Getränk gelöscht.');
        header('Location: getraenke.php');
        exit;
    }
    if ($action === 'masse') {
        $kategorie = trim((string)($_POST['kategorie'] ?? ''));
        $richtung = ($_POST['richtung'] ?? 'hoch') === 'runter' ? -1 : 1;
        $schritte = max(1, min(50, (int)($_POST['schritte'] ?? 1)));
        $delta = round($richtung * 0.10 * $schritte, 2);
        $clamp = DB_DRIVER === 'mysql' ? 'GREATEST(0.5, preis + ?)' : 'MAX(0.5, preis + ?)';
        if ($kategorie !== '') {
            db()->prepare('UPDATE getraenke SET preis = ' . $clamp . ' WHERE kategorie = ?')->execute([$delta, $kategorie]);
        } else {
            db()->prepare('UPDATE getraenke SET preis = ' . $clamp)->execute([$delta]);
        }
        set_flash('Massen-Preisänderung durchgeführt (' . ($delta > 0 ? '+' : '') . number_format($delta, 2, ',', '.') . ' €).');
        header('Location: getraenke.php');
        exit;
    }
    if ($action === 'boerse_basis') {
        $drinks = db()->query('SELECT * FROM getraenke WHERE boerse = 1 AND aktiv = 1')->fetchAll();
        $st = db()->prepare('SELECT COUNT(*) AS c FROM boerse_drinks WHERE name = ?');
        $ins = db()->prepare('INSERT INTO boerse_drinks (name, basispreis, kurs, min_preis, aktiv) VALUES (?, ?, ?, ?, 1)');
        $upd = db()->prepare('UPDATE boerse_drinks SET basispreis = ?, kurs = ? WHERE name = ?');
        foreach ($drinks as $d) {
            $st->execute([$d['name']]);
            if ((int)$st->fetch()['c'] > 0) {
                $upd->execute([(float)$d['preis'], (float)$d['preis'], $d['name']]);
            } else {
                $ins->execute([$d['name'], (float)$d['preis'], (float)$d['preis'], max(0.99, (float)$d['preis'] * 0.5)]);
            }
        }
        set_flash('Börsen-Basis übernommen: ' . count($drinks) . ' Getränke.');
        header('Location: getraenke.php');
        exit;
    }
}

getraenke_seed();
$alle = db()->query('SELECT * FROM getraenke ORDER BY kategorie, preis, name')->fetchAll();
$umsatzHeute = 0.0;
$st = db()->prepare("SELECT COALESCE(SUM(summe), 0) AS s FROM bestellungen WHERE status IN ('bezahlt','abgerechnet')");
$st->execute();
$umsatz = (float)$st->fetch()['s'];
$kategorien = ['softdrinks', 'bier', 'wasser', 'cocktails', 'energy', 'sekt', 'sonstiges'];
include __DIR__ . '/header.php';
?>
<div class="page-head">
    <h1>🍹 Getränkekarte (Backend)</h1>
    <p class="muted">Getränke verwalten, Preise ändern, Basis für Börsencrash setzen. Getränke-Umsatz gesamt: <strong><?= money($umsatz) ?></strong></p>
</div>

<div class="card">
    <h3>💰 Massen-Preisänderung (0,10-€-Schritte)</h3>
    <form method="post" class="form-zeile">
        <input type="hidden" name="action" value="masse">
        <select name="kategorie">
            <option value="">Alle Kategorien</option>
            <?php foreach ($kategorien as $k): ?>
            <option value="<?= h($k) ?>"><?= h(ucfirst($k)) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="richtung">
            <option value="hoch">anheben</option>
            <option value="runter">senken</option>
        </select>
        <select name="schritte">
            <?php for ($i = 1; $i <= 10; $i++): ?>
            <option value="<?= $i ?>"><?= $i ?> × 0,10 € (<?= number_format($i * 0.1, 2, ',', '.') ?> €)</option>
            <?php endfor; ?>
        </select>
        <button class="btn" type="submit">Anwenden</button>
    </form>
</div>

<div class="card">
    <h3>📈 Börsencrash-Basis</h3>
    <form method="post" class="form-zeile">
        <input type="hidden" name="action" value="boerse_basis">
        <button class="btn" type="submit">Als Börsen-Basis übernehmen</button>
    </form>
    <p class="muted">Alle Getränke mit Häkchen „Börse" werden als Börsen-Getränke mit aktuellem Preis als Startkurs übernommen.</p>
</div>

<div class="card">
    <h3>➕ Neues Getränk</h3>
    <form method="post" class="grid-form">
        <input type="hidden" name="action" value="neu">
        <input name="name" placeholder="Name" required>
        <select name="kategorie">
            <?php foreach ($kategorien as $k): ?>
            <option value="<?= h($k) ?>"><?= h(ucfirst($k)) ?></option>
            <?php endforeach; ?>
        </select>
        <input name="groesse" placeholder="0,33 L">
        <input name="preis" type="number" step="0.10" min="0" placeholder="4.50" required>
        <input name="emoji" placeholder="🥤">
        <label class="check"><input type="checkbox" name="aktiv" checked> aktiv</label>
        <label class="check"><input type="checkbox" name="boerse"> Börse</label>
        <button class="btn" type="submit">Anlegen</button>
    </form>
</div>

<div class="card">
    <h3>📋 Getränke (<?= count($alle) ?>)</h3>
    <?php foreach ($alle as $g): ?>
    <div class="getraenk-row">
        <form method="post" class="getraenk-form">
            <input type="hidden" name="action" value="bearbeiten">
            <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
            <input name="emoji" value="<?= h($g['emoji']) ?>" size="3" title="Emoji">
            <input name="name" value="<?= h($g['name']) ?>" size="16" title="Name">
            <select name="kategorie">
                <?php foreach ($kategorien as $k): ?>
                <option value="<?= h($k) ?>"<?= $g['kategorie'] === $k ? ' selected' : '' ?>><?= h(ucfirst($k)) ?></option>
                <?php endforeach; ?>
            </select>
            <input name="groesse" value="<?= h($g['groesse']) ?>" size="7" title="Größe">
            <input name="preis" type="number" step="0.10" min="0" value="<?= number_format((float)$g['preis'], 2, '.', '') ?>" size="6" title="Preis">
            <label class="check"><input type="checkbox" name="aktiv"<?= (int)$g['aktiv'] === 1 ? ' checked' : '' ?>> aktiv</label>
            <label class="check"><input type="checkbox" name="boerse"<?= (int)$g['boerse'] === 1 ? ' checked' : '' ?>> Börse</label>
            <button class="btn small" type="submit">💾</button>
        </form>
        <form method="post" onsubmit="return confirm('Wirklich löschen?');">
            <input type="hidden" name="action" value="loeschen">
            <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
            <button class="btn small warn" type="submit">🗑</button>
        </form>
    </div>
    <?php endforeach; ?>
</div>
<?php include __DIR__ . '/../footer.php'; ?>
