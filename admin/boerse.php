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
            $raster = (float)($_POST['raster'] ?? 0.5);
            if (!in_array($raster, [0.01, 0.05, 0.1, 0.5], true)) $raster = 0.5;
            db()->prepare('INSERT INTO boerse_drinks (name, basispreis, kurs, min_preis, raster, aktiv) VALUES (?, ?, ?, ?, ?, 1)')
                ->execute([$name, $basis, $basis, $minP, $raster]);
            set_flash('Getränk hinzugefügt: ' . $name);
        }
    } elseif ($action === 'update_drink') {
        $id = (int)$_POST['id'];
        $basis = max(0.5, (float)($_POST['basispreis'] ?? 2.5));
        $minP = max(0.1, (float)($_POST['min_preis'] ?? 0.99));
        $raster = (float)($_POST['raster'] ?? 0.5);
        if (!in_array($raster, [0.01, 0.05, 0.1, 0.5], true)) $raster = 0.5;
        db()->prepare('UPDATE boerse_drinks SET name = ?, basispreis = ?, min_preis = ?, raster = ? WHERE id = ?')
            ->execute([trim($_POST['name'] ?? ''), $basis, $minP, $raster, $id]);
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
        set_setting('boerse_erholung_ab', (string)max(0, min(90, (int)($_POST['erholung_ab'] ?? 15))));
        set_setting('boerse_modus', ($_POST['modus'] ?? 'klassisch') === 'abendzyklus' ? 'abendzyklus' : 'klassisch');
        set_setting('boerse_zyklus_start', preg_match('/^\d{1,2}:\d{2}$/', trim((string)($_POST['zyklus_start'] ?? '20:00'))) ? trim((string)$_POST['zyklus_start']) : '20:00');
        set_setting('boerse_anstieg', (string)max(0, min(50, (float)($_POST['anstieg'] ?? 8))));
        set_setting('boerse_kauf_impact', (string)max(0, min(10, (float)($_POST['kauf_impact'] ?? 2))));
        set_setting('boerse_crash_min', (string)max(10, min(240, (int)($_POST['crash_min'] ?? 60))));
        set_setting('boerse_versatz', (string)max(0, min(60, (int)($_POST['versatz'] ?? 10))));
        set_setting('boerse_tief_staffel', (string)max(0, min(20, (float)($_POST['tief_staffel'] ?? 2))));
        set_setting('boerse_ueberhitz', (string)max(1.05, min(3, (float)($_POST['ueberhitz'] ?? 1.25))));
        set_setting('boerse_ueberhitz_chance', (string)max(1, min(100, (int)($_POST['ueberhitz_chance'] ?? 25))));
        set_flash('Börsen-Einstellungen gespeichert.');
    } elseif ($action === 'save_beamer') {
        $zt = trim((string)($_POST['titel'] ?? ''));
        set_setting('boerse_beamer_titel', $zt !== '' ? $zt : '📈 Börsencrash – Live');
        $zf = (int)($_POST['zeitfenster'] ?? 30);
        set_setting('boerse_beamer_zeitfenster', (string)(in_array($zf, [15, 30, 45, 60], true) ? $zf : 30));
        set_setting('boerse_beamer_prozent', isset($_POST['prozent']) ? '1' : '0');
        set_setting('boerse_beamer_badge_alpha', (string)max(0, min(100, (int)($_POST['badge_alpha'] ?? 100))));
        set_setting('boerse_beamer_chart_typ', ($_POST['chart_typ'] ?? 'linie') === 'kerzen' ? 'kerzen' : 'linie');
        set_setting('boerse_beamer_kerzen', (string)max(8, min(40, (int)($_POST['kerzen'] ?? 15))));
        set_setting('boerse_beamer_badge', isset($_POST['badge']) ? '1' : '0');
        foreach (['boerse_beamer_textfarbe' => '#FFFFFF', 'boerse_beamer_achsenfarbe' => '#9aa3b2'] as $fk => $fdef) {
            $fv = (string)($_POST[$fk] ?? $fdef);
            set_setting($fk, preg_match('/^#[0-9a-fA-F]{6}$/', $fv) ? $fv : $fdef);
        }
        set_setting('boerse_beamer_flash', (string)max(0, min(30, (int)($_POST['flash'] ?? 5))));
        set_setting('boerse_beamer_abstrahl', (string)max(0, min(200, (int)($_POST['abstrahl'] ?? 60))));
        $bl = (string)($_POST['label'] ?? 'auto');
        set_setting('boerse_beamer_label', in_array($bl, ['auto', '1', '5', '15'], true) ? $bl : 'auto');
        foreach ([
            'boerse_beamer_px_x' => [8, 40, 14],
            'boerse_beamer_px_y' => [8, 40, 14],
            'boerse_beamer_px_badge' => [10, 48, 20],
            'boerse_beamer_px_titel' => [12, 64, 28],
            'boerse_beamer_px_preis' => [12, 56, 22],
            'boerse_beamer_px_delta' => [10, 48, 18],
            'boerse_beamer_px_prozent' => [10, 48, 18],
        ] as $pk => $pb) {
            set_setting($pk, (string)max($pb[0], min($pb[1], (int)($_POST[$pk] ?? $pb[2]))));
        }
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true]);
            exit;
        }
        set_flash('Beamer-Ansicht gespeichert.');
    } elseif ($action === 'ereignis') {
        if (boerse_ereignis((int)$_POST['id'], (string)$_POST['art'])) {
            set_flash('Marktereignis ausgelöst.');
        } else {
            set_flash('Unbekanntes Ereignis.', 'error');
        }
    } elseif ($action === 'reset') {
        db()->query('UPDATE boerse_drinks SET kurs = basispreis, anim_kurs = basispreis, crash_start = NULL, crash_start_kurs = NULL, crash_ziel = NULL');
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
$D = boerse_beamer_design();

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
                            <select name="raster" title="Preisraster">
                                <option value="0.01"<?= (float)$d['raster'] === 0.01 ? ' selected' : '' ?>>1-Cent-Schritte</option>
                                <option value="0.05"<?= (float)$d['raster'] === 0.05 ? ' selected' : '' ?>>5-Cent-Schritte</option>
                                <option value="0.1"<?= (float)$d['raster'] === 0.1 ? ' selected' : '' ?>>10-Cent-Schritte</option>
                                <option value="0.5"<?= (float)$d['raster'] === 0.5 ? ' selected' : '' ?>>50-Cent-Schritte</option>
                            </select>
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
        <label>Preisraster <select name="raster">
            <option value="0.01">1-Cent-Schritte</option>
            <option value="0.05">5-Cent-Schritte</option>
            <option value="0.1">10-Cent-Schritte</option>
            <option value="0.5" selected>50-Cent-Schritte</option>
        </select></label>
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
            <label>Erholung ab (% unter Basis) <input type="number" step="1" min="0" max="90" name="erholung_ab" value="<?= (int)boerse_setting('boerse_erholung_ab', 15) ?>"></label>
            <label>Modus <select name="modus">
                <option value="klassisch"<?= $S['modus'] === 'klassisch' ? ' selected' : '' ?>>Klassisch (Zufalls-Crashs)</option>
                <option value="abendzyklus"<?= $S['modus'] === 'abendzyklus' ? ' selected' : '' ?>>Abendzyklus (steigend, planmäßige Crashs)</option>
            </select></label>
            <label>Event-Start (HH:MM) <input type="text" name="zyklus_start" value="<?= h($S['zyklus_start']) ?>" maxlength="5" style="width:70px"></label>
            <label>Abend-Anstieg (%/h) <input type="number" step="0.5" min="0" max="50" name="anstieg" value="<?= h((string)$S['anstieg']) ?>"></label>
            <label>Kauf-Impact (% pro Kauf) <input type="number" step="0.1" min="0" max="10" name="kauf_impact" value="<?= h((string)$S['kauf_impact']) ?>"></label>
            <label>Crash-Abstand (Min.) <input type="number" min="10" max="240" name="crash_min" value="<?= (int)$S['crash_min'] ?>"></label>
            <label>Versatz je Getränk (Min.) <input type="number" min="0" max="60" name="versatz" value="<?= (int)$S['versatz'] ?>"></label>
            <label>Tief-Staffelung (% pro Crash) <input type="number" step="0.5" min="0" max="20" name="tief_staffel" value="<?= h((string)$S['tief_staffel']) ?>"></label>
            <label>Überhitzt ab (Faktor über Linie) <input type="number" step="0.05" min="1.05" max="3" name="ueberhitz" value="<?= h((string)$S['ueberhitz']) ?>"></label>
            <label>Überhitz-Crash-Chance % <input type="number" min="1" max="100" name="ueberhitz_chance" value="<?= (int)$S['ueberhitz_chance'] ?>"></label>
        </div>
        <button class="btn" type="submit">Speichern</button>
    </form>
</div>

<div class="card">
    <h2>🖥️ Beamer-Ansicht</h2>
    <p class="muted">Beamer-Fenster: <a href="../boerse_beamer.php" target="_blank">boerse_beamer.php</a> (öffentlich, ohne Login · Layout 1/2/4/8, Slideshow, Drag &amp; Drop direkt im Fenster). Schriftgrößen gelten für Full-HD im 4er-Raster und skalieren automatisch mit der Kachelgröße.</p>
    <form method="post" id="beamer-form">
        <input type="hidden" name="action" value="save_beamer">
        <div class="form-row">
            <label>Überschrift <input type="text" name="titel" value="<?= h($D['titel']) ?>" maxlength="80" style="width:220px"></label>
            <label>Zeitfenster X-Achse <select name="zeitfenster">
                <option value="15"<?= (int)$D['zeitfenster'] === 15 ? ' selected' : '' ?>>15 Minuten</option>
                <option value="30"<?= (int)$D['zeitfenster'] === 30 ? ' selected' : '' ?>>30 Minuten</option>
                <option value="45"<?= (int)$D['zeitfenster'] === 45 ? ' selected' : '' ?>>45 Minuten</option>
                <option value="60"<?= (int)$D['zeitfenster'] === 60 ? ' selected' : '' ?>>60 Minuten</option>
            </select></label>
            <label class="check"><input type="checkbox" name="prozent"<?= $D['prozent'] ? ' checked' : '' ?>> Prozentuale Änderung anzeigen</label>
            <label>Chart-Typ
                <select name="chart_typ">
                    <option value="linie"<?= $D['chart_typ'] === 'linie' ? ' selected' : '' ?>>Linienchart</option>
                    <option value="kerzen"<?= $D['chart_typ'] === 'kerzen' ? ' selected' : '' ?>>Kerzen (grün/rot)</option>
                </select>
            </label>
            <label class="check"><input type="checkbox" name="badge"<?= $D['badge'] ? ' checked' : '' ?>> Preis-Badge an der Linienspitze</label>
            <label>Badge-Deckkraft (%) <input type="number" min="0" max="100" name="badge_alpha" value="<?= (int)$D['badge_alpha'] ?>"></label>
            <label>Beschriftungsfarbe <input type="color" name="boerse_beamer_textfarbe" value="<?= h($D['textfarbe']) ?>" style="width:50px;padding:0"></label>
            <label>Achsenfarbe <input type="color" name="boerse_beamer_achsenfarbe" value="<?= h($D['achsenfarbe']) ?>" style="width:50px;padding:0"></label>
            <label>Zeit-Labels <select name="label">
                <option value="auto"<?= $D['label_min'] === 'auto' ? ' selected' : '' ?>>Auto</option>
                <option value="1"<?= $D['label_min'] === '1' ? ' selected' : '' ?>>jede Minute</option>
                <option value="5"<?= $D['label_min'] === '5' ? ' selected' : '' ?>>alle 5 Min</option>
                <option value="15"<?= $D['label_min'] === '15' ? ' selected' : '' ?>>alle 15 Min</option>
            </select></label>
        </div>
        <div class="form-row">
            <label>Flash-Dauer Preisänderung (Sek., 0 = aus) <input type="number" min="0" max="30" name="flash" value="<?= (int)$D['flash_sek'] ?>"></label>
            <label>Crash-Abstrahlung (px, 0 = nur Rand) <input type="number" min="0" max="200" name="abstrahl" value="<?= (int)$D['abstrahl_px'] ?>"></label>
            <label>Schrift X-Achse (px) <input type="number" min="8" max="40" name="boerse_beamer_px_x" value="<?= (int)$D['px_x'] ?>"></label>
            <label>Schrift Y-Achse (px) <input type="number" min="8" max="40" name="boerse_beamer_px_y" value="<?= (int)$D['px_y'] ?>"></label>
            <label>Schrift Preis-Badge (px) <input type="number" min="10" max="48" name="boerse_beamer_px_badge" value="<?= (int)$D['px_badge'] ?>"></label>
        </div>
        <div class="form-row">
            <label>Schrift Überschrift (px) <input type="number" min="12" max="64" name="boerse_beamer_px_titel" value="<?= (int)$D['px_titel'] ?>"></label>
            <label>Schrift Preis (px) <input type="number" min="12" max="56" name="boerse_beamer_px_preis" value="<?= (int)$D['px_preis'] ?>"></label>
            <label>Schrift Delta ▲ (px) <input type="number" min="10" max="48" name="boerse_beamer_px_delta" value="<?= (int)$D['px_delta'] ?>"></label>
            <label>Schrift Prozent (px) <input type="number" min="10" max="48" name="boerse_beamer_px_prozent" value="<?= (int)$D['px_prozent'] ?>"></label>
        </div>
        <span id="beamer-status" class="muted" style="margin-left:10px"></span>
        <button class="btn" type="submit">Speichern</button>
    </form>
    <p class="muted">Änderungen an diesem Formular wirken nach ca. 1 Sekunde automatisch (live) — auch während der Beamer läuft (er übernimmt alle 10 s).</p>
    <script>
    (function () {
        var form = document.getElementById('beamer-form');
        var status = document.getElementById('beamer-status');
        if (!form || !status) return;
        var timer = null;
        function speichern() {
            var fd = new FormData(form);
            fd.set('action', 'save_beamer');
            fd.set('ajax', '1');
            status.textContent = '⏳ speichere …';
            fetch(location.pathname, { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (j) { status.textContent = (j && j.ok) ? '✅ live gespeichert' : '❌ Fehler beim Speichern'; })
                .catch(function () { status.textContent = '❌ Fehler beim Speichern'; });
        }
        form.addEventListener('input', function () {
            clearTimeout(timer);
            status.textContent = '…';
            timer = setTimeout(speichern, 600);
        });
        form.addEventListener('change', function () {
            clearTimeout(timer);
            timer = setTimeout(speichern, 200);
        });
    })();
    </script>
</div>

<div class="card">
    <h2>Wartung</h2>
    <form method="post">
        <input type="hidden" name="action" value="reset">
        <button class="btn ghost" type="submit">♻️ Alle Kurse auf Basispreis zurücksetzen (Historie löschen)</button>
    </form>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
