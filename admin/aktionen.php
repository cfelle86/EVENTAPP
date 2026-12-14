<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Aktionen & Spiele';
$base = '../';
$u = require_admin();
quiz_fragen_seed_300();

$typen = ['quiz' => '🧠 Schnellquiz', 'rad' => '🎡 Glücksrad', 'rubbellos' => '🎟️ Rubbellos'];
$schwierigkeiten = ['leicht' => 'Leicht', 'mittel' => 'Mittel', 'schwer' => 'Schwer'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_aktion') {
        $id = (int)($_POST['id'] ?? 0);
        $f = [
            'titel' => trim($_POST['titel'] ?? ''),
            'typ' => in_array($_POST['typ'] ?? '', array_keys($typen), true) ? $_POST['typ'] : 'quiz',
            'beschreibung' => trim($_POST['beschreibung'] ?? ''),
            'ziel_geschlecht' => in_array($_POST['ziel_geschlecht'] ?? '', ['alle', 'W', 'M', 'D'], true) ? $_POST['ziel_geschlecht'] : 'alle',
            'ziel_alter_min' => max(14, min(99, (int)($_POST['ziel_alter_min'] ?? 18))),
            'ziel_alter_max' => max(14, min(99, (int)($_POST['ziel_alter_max'] ?? 99))),
            'preis' => max(0, min(500, (float)($_POST['preis'] ?? 5))),
            'freikarte_quote' => max(0, min(100, (int)($_POST['freikarte_quote'] ?? 30))),
            'fragen_anzahl' => max(1, min(20, (int)($_POST['fragen_anzahl'] ?? 5))),
            'versuche' => max(1, min(10, (int)($_POST['versuche'] ?? 1))),
            'thema' => trim($_POST['thema'] ?? 'gemischt') ?: 'gemischt',
            'schwierigkeit' => in_array($_POST['schwierigkeit'] ?? '', array_keys($schwierigkeiten), true) ? $_POST['schwierigkeit'] : 'mittel',
            'limit_pro_tag' => max(1, min(50, (int)($_POST['limit_pro_tag'] ?? 1))),
            'ausspiel_prozent' => max(1, min(100, (int)($_POST['ausspiel_prozent'] ?? 100))),
            'wiederholungen' => max(0, min(200, (int)($_POST['wiederholungen'] ?? 20))),
            'ausspiel_von' => $_POST['ausspiel_von'] ?: null,
            'ausspiel_bis' => $_POST['ausspiel_bis'] ?: null,
            'einloesbar_bis' => $_POST['einloesbar_bis'] ?: null,
            'gueltig_minuten' => ($_POST['gueltig_minuten'] ?? '') !== '' ? max(5, min(1440, (int)$_POST['gueltig_minuten'])) : null,
            'event_id' => ($_POST['event_id'] ?? '') !== '' ? (int)$_POST['event_id'] : null,
            'aktiv' => isset($_POST['aktiv']) ? 1 : 0,
        ];
        if ($f['titel'] === '') {
            set_flash('Titel fehlt.', 'error');
        } elseif ($id > 0) {
            $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($f)));
            db()->prepare("UPDATE aktionen SET $set WHERE id = ?")->execute([...array_values($f), $id]);
            set_flash('Aktion aktualisiert: ' . $f['titel']);
        } else {
            $cols = implode(', ', array_keys($f));
            $marks = implode(', ', array_fill(0, count($f), '?'));
            db()->prepare("INSERT INTO aktionen ($cols) VALUES ($marks)")->execute(array_values($f));
            set_flash('Aktion angelegt: ' . $f['titel']);
        }
    } elseif ($action === 'toggle_aktion') {
        db()->prepare('UPDATE aktionen SET aktiv = 1 - aktiv WHERE id = ?')->execute([(int)$_POST['id']]);
    } elseif ($action === 'delete_aktion') {
        db()->prepare('DELETE FROM aktionen WHERE id = ?')->execute([(int)$_POST['id']]);
        set_flash('Aktion gelöscht.');
    } elseif ($action === 'save_frage') {
        $f2 = [
            'aktion_id' => ($_POST['f_aktion_id'] ?? '') !== '' ? (int)$_POST['f_aktion_id'] : null,
            'thema' => trim($_POST['f_thema'] ?? 'gemischt') ?: 'gemischt',
            'schwierigkeit' => in_array($_POST['f_schwierigkeit'] ?? '', array_keys($schwierigkeiten), true) ? $_POST['f_schwierigkeit'] : 'mittel',
            'frage' => trim($_POST['f_frage'] ?? ''),
            'antwort_a' => trim($_POST['f_a'] ?? ''),
            'antwort_b' => trim($_POST['f_b'] ?? ''),
            'antwort_c' => trim($_POST['f_c'] ?? ''),
            'antwort_d' => trim($_POST['f_d'] ?? ''),
            'richtig' => in_array($_POST['f_richtig'] ?? '', ['a', 'b', 'c', 'd'], true) ? $_POST['f_richtig'] : 'a',
        ];
        if ($f2['frage'] === '' || $f2['antwort_a'] === '' || $f2['antwort_b'] === '') {
            set_flash('Frage und mindestens 2 Antworten ausfüllen.', 'error');
        } else {
            if (empty($f2['antwort_c'])) $f2['antwort_c'] = '–';
            if (empty($f2['antwort_d'])) $f2['antwort_d'] = '–';
            $cols = implode(', ', array_keys($f2));
            $marks = implode(', ', array_fill(0, count($f2), '?'));
            db()->prepare("INSERT INTO quiz_fragen ($cols) VALUES ($marks)")->execute(array_values($f2));
            set_flash('Frage hinzugefügt.');
        }
    } elseif ($action === 'delete_frage') {
        db()->prepare('DELETE FROM quiz_fragen WHERE id = ?')->execute([(int)$_POST['id']]);
        set_flash('Frage gelöscht.');
    }
    header('Location: aktionen.php');
    exit;
}

$aktionen = db()->query('SELECT a.*, e.titel AS event_titel FROM aktionen a LEFT JOIN events e ON e.id = a.event_id ORDER BY a.id DESC')->fetchAll();
$fragen = db()->query('SELECT q.*, a.titel AS aktion_titel FROM quiz_fragen q LEFT JOIN aktionen a ON a.id = q.aktion_id ORDER BY q.id DESC LIMIT 60')->fetchAll();
$events = db()->query('SELECT * FROM events ORDER BY datum ASC')->fetchAll();
$edit = null;
if (($_GET['edit'] ?? 0) > 0) {
    $st = db()->prepare('SELECT * FROM aktionen WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}

include __DIR__ . '/../header.php';
?>

<h1>🎯 Aktionen & Gewinnspiele</h1>
<p class="muted">Aktionen für Zielgruppen definieren (z. B. nur W18–22). Sie erscheinen auf der Hauptseite, wenn Geschlecht, Alter, Zeitfenster und Tageslimit passen.</p>

<div class="card">
    <h2><?= $edit ? '✏️ Aktion bearbeiten: ' . h($edit['titel']) : '➕ Neue Aktion' ?></h2>
    <form method="post" action="aktionen.php">
        <input type="hidden" name="action" value="save_aktion">
        <input type="hidden" name="id" value="<?= $edit ? (int)$edit['id'] : 0 ?>">
        <div class="fldrow3">
            <div><label class="fld">Titel</label><input type="text" name="titel" value="<?= h($edit['titel'] ?? 'Schnellquiz um Getränkeguthaben') ?>" required></div>
            <div><label class="fld">Spieltyp</label>
                <select name="typ">
                    <?php foreach ($typen as $k => $label): ?><option value="<?= $k ?>" <?= ($edit['typ'] ?? 'quiz') === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="fld">Aktiv</label>
                <label style="display:block;margin-top:8px"><input type="checkbox" name="aktiv" value="1" <?= ($edit['aktiv'] ?? 1) ? 'checked' : '' ?> style="width:auto"> Ausspielen</label>
            </div>
        </div>
        <label class="fld">Beschreibung (auf der Kachel)</label>
        <input type="text" name="beschreibung" value="<?= h($edit['beschreibung'] ?? '') ?>" placeholder="z. B. Beantworte 5 Fragen und sichere dir dein Getränkeguthaben für heute Abend!">
        <div class="fldrow3" style="margin-top:10px">
            <div><label class="fld">Zielgruppe Geschlecht</label>
                <select name="ziel_geschlecht">
                    <?php foreach (['alle' => 'Alle', 'W' => 'Nur Frauen (W)', 'M' => 'Nur Männer (M)', 'D' => 'Nur Divers'] as $k => $label): ?>
                        <option value="<?= $k ?>" <?= ($edit['ziel_geschlecht'] ?? 'alle') === $k ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label class="fld">Alter von</label><input type="number" name="ziel_alter_min" min="14" max="99" value="<?= (int)($edit['ziel_alter_min'] ?? 18) ?>"></div>
            <div><label class="fld">Alter bis</label><input type="number" name="ziel_alter_max" min="14" max="99" value="<?= (int)($edit['ziel_alter_max'] ?? 99) ?>"></div>
        </div>
        <div class="fldrow3" style="margin-top:10px">
            <div><label class="fld">Gewinn € (Guthaben)</label><input type="number" name="preis" min="0" max="500" step="0.5" value="<?= (float)($edit['preis'] ?? 5) ?>"></div>
            <div><label class="fld">Quote Freikarten % (0–100)</label><input type="number" name="freikarte_quote" min="0" max="100" step="5" value="<?= (int)($edit['freikarte_quote'] ?? 30) ?>"></div>
            <div><label class="fld">Teilnahmen pro User/Tag</label><input type="number" name="limit_pro_tag" min="1" max="50" value="<?= (int)($edit['limit_pro_tag'] ?? 1) ?>"></div>
            <div><label class="fld">Ausspiel an % der Zielgruppe (Zufall, 1–100)</label><input type="number" name="ausspiel_prozent" min="1" max="100" value="<?= (int)($edit['ausspiel_prozent'] ?? 100) ?>"></div>
            <div><label class="fld">Max. Anzeigen pro Tag (Ignoriert-Erinnerungen)</label><input type="number" name="wiederholungen" min="0" max="200" value="<?= (int)($edit['wiederholungen'] ?? 20) ?>"></div>
        </div>
        <div class="fldrow3" style="margin-top:10px">
            <div><label class="fld">Quiz: Anzahl Fragen (Y)</label><input type="number" name="fragen_anzahl" min="1" max="20" value="<?= (int)($edit['fragen_anzahl'] ?? 5) ?>"></div>
            <div><label class="fld">Quiz: Neustart-Versuche (T)</label><input type="number" name="versuche" min="1" max="10" value="<?= (int)($edit['versuche'] ?? 1) ?>"></div>
            <div><label class="fld">Quiz: Thema (leer = gemischt)</label><input type="text" name="thema" value="<?= h($edit['thema'] ?? 'gemischt') ?>"></div>
        </div>
        <div class="fldrow3" style="margin-top:10px">
            <div><label class="fld">Quiz: Schwierigkeit</label>
                <select name="schwierigkeit">
                    <?php foreach ($schwierigkeiten as $k => $label): ?><option value="<?= $k ?>" <?= ($edit['schwierigkeit'] ?? 'mittel') === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="fld">Event (optional, leer = immer)</label>
                <select name="event_id">
                    <option value="">– keiner –</option>
                    <?php foreach ($events as $e): ?><option value="<?= (int)$e['id'] ?>" <?= (int)($edit['event_id'] ?? 0) === (int)$e['id'] ? 'selected' : '' ?>><?= h($e['titel']) ?> (<?= h(date('d.m.Y', strtotime($e['datum']))) ?>)</option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="fld">Aktiv nur an Tag des Events</label><p class="muted" style="margin-top:8px">Mit Event-Wahl erscheint die Aktion dauerhaft – filtere über Zeitfenster.</p></div>
        </div>
        <div class="fldrow3" style="margin-top:10px">
            <div><label class="fld">Ausspielen von (HH:MM)</label><input type="time" name="ausspiel_von" value="<?= h($edit['ausspiel_von'] ?? '') ?>"></div>
            <div><label class="fld">Ausspielen bis (z. B. 20:00)</label><input type="time" name="ausspiel_bis" value="<?= h($edit['ausspiel_bis'] ?? '') ?>"></div>
            <div><label class="fld">Gewinn einlösbar bis (21/22/23/24 Uhr)</label>
                <select name="einloesbar_bis">
                    <option value="">– unbegrenzt –</option>
                    <?php foreach (time_options() as $t): ?><option value="<?= $t ?>" <?= ($edit['einloesbar_bis'] ?? '') === $t ? 'selected' : '' ?>><?= $t ?> Uhr</option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="fldrow" style="margin-top:10px">
            <div><label class="fld">Gewinn gültig für X Minuten (leer = siehe einlösbar bis)</label><input type="number" name="gueltig_minuten" min="5" max="1440" value="<?= h($edit['gueltig_minuten'] ?? '') ?>" placeholder="z. B. 30"></div>
        </div>
        <div style="height:10px"></div>
        <button class="btn" type="submit"><?= $edit ? 'Änderungen speichern' : 'Aktion anlegen' ?></button>
        <?php if ($edit): ?><a class="btn ghost" href="aktionen.php">Abbrechen</a><?php endif; ?>
    </form>
</div>

<div class="card">
    <h2>📋 Alle Aktionen (<?= count($aktionen) ?>)</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>ID</th><th>Titel</th><th>Typ</th><th>Zielgruppe</th><th>Gewinn</th><th>Zeit</th><th>Ausspiel</th><th>Status</th><th></th></tr>
            <?php if (!$aktionen): ?><tr><td colspan="8" class="muted">Noch keine Aktionen.</td></tr><?php endif; ?>
            <?php foreach ($aktionen as $a): ?>
                <tr>
                    <td><?= (int)$a['id'] ?></td>
                    <td><strong><?= h($a['titel']) ?></strong></td>
                    <td><?= $typen[$a['typ']] ?? h($a['typ']) ?></td>
                    <td><?= h($a['ziel_geschlecht']) ?> <?= (int)$a['ziel_alter_min'] ?>–<?= (int)$a['ziel_alter_max'] ?></td>
                    <td><?= money((float)$a['preis']) ?> / <?= (int)$a['freikarte_quote'] ?> % FK</td>
                    <td class="muted"><?= h($a['ausspiel_von'] ?: '–') ?>–<?= h($a['ausspiel_bis'] ?: '–') ?></td>
                    <td class="muted"><?= (int)($a['ausspiel_prozent'] ?? 100) ?> %<?= (int)($a['wiederholungen'] ?? 20) < 20 ? ' · ' . (int)$a['wiederholungen'] . 'x' : '' ?></td>
                    <td><?= (int)$a['aktiv'] ? '<span class="chip">aktiv</span>' : '<span class="muted">aus</span>' ?></td>
                    <td style="white-space:nowrap">
                        <a class="btn small ghost" href="aktionen.php?edit=<?= (int)$a['id'] ?>">✏️</a>
                        <form method="post" style="display:inline"><input type="hidden" name="action" value="toggle_aktion"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn small" type="submit"><?= (int)$a['aktiv'] ? 'Aus' : 'An' ?></button></form>
                        <form method="post" style="display:inline" onsubmit="return confirm('Aktion wirklich löschen?')"><input type="hidden" name="action" value="delete_aktion"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn small danger" type="submit">🗑</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<div class="card">
    <h2>❓ Fragen-Pool fürs Quiz (<?= count($fragen) ?>)</h2>
    <p class="muted">Fragen ohne Aktions-Zuordnung ("Alle") stehen jeder Quiz-Aktion zur Verfügung. Antwort C oder D darf leer bleiben, dann nur 3 Optionen.</p>
    <form method="post" action="aktionen.php">
        <input type="hidden" name="action" value="save_frage">
        <div class="fldrow3">
            <div><label class="fld">Für Aktion</label>
                <select name="f_aktion_id">
                    <option value="">– Alle (global) –</option>
                    <?php foreach ($aktionen as $a): ?><option value="<?= (int)$a['id'] ?>"><?= h($a['titel']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="fld">Thema</label><input type="text" name="f_thema" value="gemischt"></div>
            <div><label class="fld">Schwierigkeit</label>
                <select name="f_schwierigkeit"><?php foreach ($schwierigkeiten as $k => $label): ?><option value="<?= $k ?>"><?= $label ?></option><?php endforeach; ?></select>
            </div>
        </div>
        <label class="fld">Frage</label>
        <input type="text" name="f_frage" required placeholder="Wie heißt der beliebteste Partydrink?">
        <div class="fldrow3" style="margin-top:8px">
            <div><label class="fld">Antwort A (richtig markieren)</label><input type="text" name="f_a" required></div>
            <div><label class="fld">Antwort B</label><input type="text" name="f_b" required></div>
            <div><label class="fld">Antwort C</label><input type="text" name="f_c"></div>
        </div>
        <div class="fldrow3">
            <div><label class="fld">Antwort D</label><input type="text" name="f_d"></div>
            <div><label class="fld">Richtige Antwort</label>
                <select name="f_richtig"><option value="a">A</option><option value="b">B</option><option value="c">C</option><option value="d">D</option></select>
            </div>
            <div><button class="btn" type="submit" style="margin-top:22px">Frage hinzufügen</button></div>
        </div>
    </form>
    <div class="table-wrap" style="margin-top:12px">
        <table class="list">
            <tr><th>ID</th><th>Aktion</th><th>Frage</th><th>Richtig</th><th></th></tr>
            <?php foreach ($fragen as $q): ?>
                <tr>
                    <td><?= (int)$q['id'] ?></td>
                    <td class="muted"><?= h($q['aktion_titel'] ?: 'Alle') ?></td>
                    <td><?= h(mb_substr($q['frage'], 0, 60)) ?></td>
                    <td><strong><?= h(strtoupper($q['richtig'])) ?></strong></td>
                    <td><form method="post" onsubmit="return confirm('Frage löschen?')"><input type="hidden" name="action" value="delete_frage"><input type="hidden" name="id" value="<?= (int)$q['id'] ?>"><button class="btn small danger">🗑</button></form></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
