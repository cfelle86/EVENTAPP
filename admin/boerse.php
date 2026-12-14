<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Börsencrash';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_drink') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            set_flash('Name fehlt.', 'error');
        } else {
            $basis = max(0.5, (float)($_POST['basispreis'] ?? 2.5));
            $minP = max(0.1, (float)($_POST['min_preis'] ?? 0.99));
            db()->prepare('INSERT INTO boerse_drinks (name, basispreis, kurs, min_preis, aktiv) VALUES (?, ?, ?, ?, 1)')
                ->execute([$name, $basis, $basis, $minP]);
            set_flash('Getränk hinzugefügt: ' . $name);
        }
    } elseif ($action === 'update_drink') {
        $id = (int)$_POST['id'];
        $basis = max(0.5, (float)($_POST['basispreis'] ?? 2.5));
        $minP = max(0.1, (float)($_POST['min_preis'] ?? 0.99));
        db()->prepare('UPDATE boerse_drinks SET name = ?, basispreis = ?, min_preis = ? WHERE id = ?')
            ->execute([trim($_POST['name'] ?? ''), $basis, $minP, $id]);
        set_flash('Getränk aktualisiert.');
    } elseif ($action === 'toggle_drink') {
        db()->prepare('UPDATE boerse_drinks SET aktiv = 1 - aktiv WHERE id = ?')->execute([(int)$_POST['id']]);
    } elseif ($action === 'delete_drink') {
        db()->prepare('DELETE FROM boerse_drinks WHERE id = ?')->execute([(int)$_POST['id']]);
        set_flash('Getränk gelöscht.');
    } elseif ($action === 'save_settings') {
        set_setting('boerse_intervall', (string)max(10, min(600, (int)($_POST['intervall'] ?? 60))));
        set_setting('boerse_boost', (string)max(0, min(100, (float)($_POST['boost'] ?? 10))));
        set_setting('boerse_abkling', (string)max(0, min(100, (float)($_POST['abkling'] ?? 1))));
        set_setting('boerse_sigma', (string)max(0, min(100, (float)($_POST['sigma'] ?? 1.5))));
        set_setting('boerse_crash_schwelle', (string)max(1.05, min(5, (float)($_POST['crash_schwelle'] ?? 1.6))));
        set_setting('boerse_crash_faktor', (string)max(0.2, min(0.99, (float)($_POST['crash_faktor'] ?? 0.65))));
        set_setting('boerse_crash_chance', (string)max(1, min(100, (int)($_POST['crash_chance'] ?? 12))));
        set_setting('boerse_max_faktor', (string)max(1.2, min(10, (float)($_POST['max_faktor'] ?? 2.5))));
        set_flash('Börsen-Einstellungen gespeichert.');
    } elseif ($action === 'ereignis') {
        if (boerse_ereignis((int)$_POST['id'], (string)$_POST['art'])) {
            set_flash('Marktereignis ausgelöst.');
        } else {
            set_flash('Unbekanntes Ereignis.', 'error');
        }
    } elseif ($action === 'reset') {
        db()->query('UPDATE boerse_drinks SET kurs = basispreis');
        db()->query('DELETE FROM boerse_kurse');
        set_setting('boerse_letzter_tick', date('Y-m-d H:i:s'));
        set_flash('Kurse zurückgesetzt.');
    }
    header('Location: boerse.php');
    exit;
}

boerse_tick();

$drinks = db()->query('SELECT * FROM boerse_drinks ORDER BY name ASC')->fetchAll();
$S = boerse_settings();

include __DIR__ . '/../header.php';
?>

<h1>📈 Börsencrash – Getränke-Börse</h1>
<p class="muted">Nutzer-Seite: <a href="../boerse.php">boerse.php</a> · Kurse werden beim Seitenaufruf automatisch weitergerechnet (Intervall: <?= (int)$S['intervall'] ?> s).</p>

<div class="card">
    <h2>Getränke & aktuelle Kurse</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Name / Basis / Minimum (editierbar)</th><th>Kurs</th><th>Status</th><th>Marktereignisse</th><th></th></tr>
            <?php foreach ($drinks as $d): ?>
                <tr>
                    <td>
                        <form method="post" class="inline-edit">
                            <input type="hidden" name="action" value="update_drink">
                            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                            <input type="text" name="name" value="<?= h($d['name']) ?>" required maxlength="60" style="width:110px">
                            <input type="number" step="0.1" min="0.5" name="basispreis" value="<?= h((string)(float)$d['basispreis']) ?>" style="width:70px" title="Basispreis">
                            <input type="number" step="0.01" min="0.1" name="min_preis" value="<?= h((string)(float)$d['min_preis']) ?>" style="width:70px" title="Mindestpreis">
                            <button class="btn small" type="submit">Speichern</button>
                        </form>
                    </td>
                    <td><strong><?= money((float)$d['kurs']) ?></strong></td>
                    <td><?= (int)$d['aktiv'] ? 'aktiv' : 'inaktiv' ?></td>
                    <td>
                        <form method="post" style="display:inline"><input type="hidden" name="action" value="ereignis"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><input type="hidden" name="art" value="crash"><button class="btn small ghost" type="submit">💥 Crash</button></form>
                        <form method="post" style="display:inline"><input type="hidden" name="action" value="ereignis"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><input type="hidden" name="art" value="happyhour"><button class="btn small ghost" type="submit">🎉 Happy Hour</button></form>
                        <form method="post" style="display:inline"><input type="hidden" name="action" value="ereignis"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><input type="hidden" name="art" value="boom"><button class="btn small ghost" type="submit">🚀 Boom</button></form>
                    </td>
                    <td>
                        <form method="post" style="display:inline"><input type="hidden" name="action" value="toggle_drink"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="btn small ghost" type="submit"><?= (int)$d['aktiv'] ? 'Deaktivieren' : 'Aktivieren' ?></button></form>
                        <form method="post" style="display:inline"><input type="hidden" name="action" value="delete_drink"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="btn small ghost" type="submit">Löschen</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <form method="post" class="form-row">
        <input type="hidden" name="action" value="save_drink">
        <label>Name <input type="text" name="name" required maxlength="60"></label>
        <label>Basispreis (€) <input type="number" step="0.1" min="0.5" name="basispreis" value="2.5"></label>
        <label>Mindestpreis (€) <input type="number" step="0.01" min="0.1" name="min_preis" value="0.99"></label>
        <button class="btn" type="submit">+ Getränk hinzufügen</button>
    </form>
</div>

<div class="card">
    <h2>Börsen-Mechanik</h2>
    <form method="post">
        <input type="hidden" name="action" value="save_settings">
        <div class="form-row">
            <label>Intervall (Sekunden) <input type="number" min="10" max="600" name="intervall" value="<?= (int)$S['intervall'] ?>"></label>
            <label>Kauf-Boost % <input type="number" step="0.5" min="0" max="100" name="boost" value="<?= h((string)($S['boost'] * 100)) ?>"></label>
            <label>Abkling % <input type="number" step="0.1" min="0" max="100" name="abkling" value="<?= h((string)($S['abkling'] * 100)) ?>"></label>
            <label>Volatilität / Sigma % <input type="number" step="0.1" min="0" max="100" name="sigma" value="<?= h((string)($S['sigma'] * 100)) ?>"></label>
            <label>Crash-Schwelle (Faktor über Basis) <input type="number" step="0.05" min="1.05" max="5" name="crash_schwelle" value="<?= h((string)$S['crash_schwelle']) ?>"></label>
            <label>Crash-Chance % pro Intervall <input type="number" min="1" max="100" name="crash_chance" value="<?= (int)$S['crash_chance'] ?>"></label>
            <label>Crash-Faktor (0.65 = −35 %) <input type="number" step="0.05" min="0.2" max="0.99" name="crash_faktor" value="<?= h((string)$S['crash_faktor']) ?>"></label>
            <label>Maximal-Faktor über Basis <input type="number" step="0.1" min="1.2" max="10" name="max_faktor" value="<?= h((string)$S['max_faktor']) ?>"></label>
        </div>
        <button class="btn" type="submit">Speichern</button>
    </form>
</div>

<div class="card">
    <h2>Wartung</h2>
    <form method="post">
        <input type="hidden" name="action" value="reset">
        <button class="btn ghost" type="submit">♻️ Alle Kurse auf Basispreis zurücksetzen (Historie löschen)</button>
    </form>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
