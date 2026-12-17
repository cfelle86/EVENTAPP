<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Gästeliste-Glücksrad';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        set_setting('rad_aktiv', isset($_POST['aktiv']) ? '1' : '0');
        set_setting('rad_widerstand', (string)max(0.2, min(3.0, (float)($_POST['widerstand'] ?? 1))));
        set_setting('rad_laufzeit', (string)max(0.5, min(3.0, (float)($_POST['laufzeit'] ?? 1))));
        set_setting('rad_empfindlichkeit', (string)max(0, min(2, (float)($_POST['empfindlichkeit'] ?? 1))));
        set_setting('rad_halt', (string)max(-100, min(100, (float)($_POST['halt'] ?? 0))));
        set_setting('rad_ball_groesse', (string)max(1, min(2, (float)($_POST['ball_groesse'] ?? 1.8))));
        set_setting('rad_grav', (string)max(1, min(20, (float)($_POST['grav'] ?? 4.2))));
        set_setting('rad_start_widerstand', (string)max(0.2, min(5, (float)($_POST['start_widerstand'] ?? 1))));
        set_setting('rad_auslauf_widerstand', (string)max(0.05, min(3.0, (float)($_POST['auslauf_widerstand'] ?? 0.05))));
        set_setting('rad_radius', (string)max(0, min(20, (float)($_POST['radius'] ?? 0))));
        set_setting('rad_inner_kreis', (string)max(10, min(40, (float)($_POST['inner_kreis'] ?? 40))));
        set_setting('rad_innen_spitze', (string)max(0, min(10, (float)($_POST['innen_spitze'] ?? 0))));
        set_setting('rad_innen_speiche', (string)max(0, min(10, (float)($_POST['innen_speiche'] ?? 0))));
        set_setting('rad_kranz', (string)max(0, min(100, (float)($_POST['kranz'] ?? 100))));
        set_setting('rad_rand_spitze', (string)max(0, min(10, (float)($_POST['rand_spitze'] ?? 0))));
        set_setting('rad_elast', (string)max(0.2, min(2.0, (float)($_POST['elast'] ?? 0.55))));
        set_setting('rad_elast_fein', (string)max(-0.1, min(0.1, (float)($_POST['elast_fein'] ?? 0))));
        set_setting('rad_modus', ($_POST['modus'] ?? 'natuerlich') === 'automatik' ? 'automatik' : 'natuerlich');
        set_setting('rad_auto_x', (string)max(2, (int)($_POST['auto_x'] ?? 25)));
        set_setting('rad_auto_y', (string)max(2, (int)($_POST['auto_y'] ?? 8)));
        set_setting('rad_ziel_geschlecht', in_array($_POST['ziel_geschlecht'] ?? 'alle', ['alle', 'm', 'w', 'd'], true) ? $_POST['ziel_geschlecht'] : 'alle');
        set_setting('rad_ziel_alter_min', (string)max(14, (int)($_POST['ziel_alter_min'] ?? 16)));
        set_setting('rad_ziel_alter_max', (string)min(99, (int)($_POST['ziel_alter_max'] ?? 30)));
        set_setting('rad_limit_pro_tag', (string)max(1, (int)($_POST['limit_pro_tag'] ?? 3)));
        set_setting('rad_sperre_minuten', (string)max(5, (int)($_POST['sperre_minuten'] ?? 60)));
        set_setting('rad_joker_max', (string)max(1, (int)($_POST['joker_max'] ?? 3)));
        set_setting('rad_event_id', (string)max(0, (int)($_POST['event_id'] ?? 0)));
        set_setting('rad_gueltigkeit_tage', (string)max(1, (int)($_POST['gueltigkeit_tage'] ?? 30)));
        set_setting('loot_anim', isset($_POST['loot_anim']) ? '1' : '0');
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true]);
            exit;
        }
        set_flash('Glücksrad-Einstellungen gespeichert.');
        header('Location: gaesteliste.php');
        exit;
    }
    if ($action === 'rad_gewinne') {
        $grund = (string)($_POST['grundfarbe'] ?? '#888888');
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $grund)) $grund = '#888888';
        $arten = [];
        foreach ((array)($_POST['gewinnarten'] ?? []) as $a) {
            $a = trim((string)$a);
            if ($a !== '') $arten[] = mb_substr($a, 0, 40);
        }
        $neu = trim((string)($_POST['neue_art'] ?? ''));
        if ($neu !== '') $arten[] = mb_substr($neu, 0, 40);
        $arten = array_values(array_unique($arten));
        if (count($arten) > 12) $arten = array_slice($arten, 0, 12);
        $seg = [];
        for ($i = 0; $i < 37; $i++) {
            $t = isset($_POST['seg_t'][$i]) ? trim((string)$_POST['seg_t'][$i]) : '';
            $c = isset($_POST['seg_c'][$i]) ? (string)$_POST['seg_c'][$i] : '';
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $c)) $c = '';
            if ($c !== '' && strtolower($c) === strtolower($grund)) $c = '';
            $s = isset($_POST['seg_s'][$i]) ? max(0, min(28, (float)$_POST['seg_s'][$i])) : 0;
            $y = (string)($_POST['seg_y'][$i] ?? 'niete');
            if ($y !== 'niete' && $y !== 'gaesteliste' && $y !== 'joker') {
                $y = (preg_match('/^c\d+$/', $y) && (int)substr($y, 1) < count($arten)) ? $y : 'niete';
            }
            $seg[] = ['t' => mb_substr($t, 0, 24), 'c' => $c, 's' => $s, 'y' => $y];
        }
        set_setting('rad_grundfarbe', $grund);
        set_setting('rad_segmante', json_encode($seg, JSON_UNESCAPED_UNICODE));
        set_setting('rad_gewinnarten', json_encode($arten, JSON_UNESCAPED_UNICODE));
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true]);
            exit;
        }
        set_flash('Gewinn- und Farbverwaltung gespeichert.');
        header('Location: gaesteliste.php');
        exit;
    }
    if ($action === 'reset_zaehler') {
        set_setting('rad_spin_zaehler', '0');
        set_flash('Automatik-Zähler zurückgesetzt.');
        header('Location: gaesteliste.php');
        exit;
    }
}

$S = rad_settings();
$K = rad_konfig();
$stat = rad_statistik();
$events = db()->query('SELECT id, titel FROM events ORDER BY id DESC LIMIT 20')->fetchAll();
$letzte = db()->query('SELECT r.*, u.username FROM rad_drehungen r LEFT JOIN users u ON u.id = r.user_id ORDER BY r.id DESC LIMIT 25')->fetchAll();
include __DIR__ . '/header.php';
?>
<div class="page-head">
    <h1>🎟️ Gästeliste-Glücksrad (Backend)</h1>
    <p class="muted">Felder, Farben, Beschriftungen und Gewinnarten stellst du unten in der Gewinn- & Farbverwaltung ein. 1. Niete = Übungsrunde, 2. Niete = Sperre.</p>
</div>

<div class="card">
    <h3>📊 Statistik</h3>
    <ul class="stat-liste">
        <li>Drehungen gesamt: <strong><?= $stat['drehungen'] ?></strong> (heute: <?= $stat['heute'] ?>)</li>
        <li>Gästeliste-Gewinne: <strong><?= $stat['gewinne'] ?></strong></li>
        <li>Joker: <strong><?= $stat['joker'] ?></strong></li>
        <li>Automatik-Zähler: <strong><?= (int)boerse_setting('rad_spin_zaehler', '0') ?></strong>
            <form method="post" class="form-zeile" style="display:inline">
                <input type="hidden" name="action" value="reset_zaehler">
                <button class="btn small ghost" type="submit">Zurücksetzen</button>
            </form>
        </li>
    </ul>
</div>

<div class="card">
    <h3>⚙️ Einstellungen</h3>
    <form method="post" class="grid-form" id="rad-einstellungen">
        <input type="hidden" name="action" value="save">
        <label class="check"><input type="checkbox" name="aktiv"<?= $S['aktiv'] ? ' checked' : '' ?>> Glücksrad aktiv (Kachel sichtbar)</label>
        <label class="check"><input type="checkbox" name="loot_anim"<?= loot_anim_aktiv() ? ' checked' : '' ?>> Gewinn-Animation (Schein/Ticket schwebt & leuchtet bis zum Antippen)</label>
        <label>Kugellager-Widerstand (0,2–3,0 – höher = Rad steht schneller still): <input name="widerstand" type="number" step="0.05" min="0.2" max="3" value="<?= $S['widerstand'] ?>"></label>
        <label>Standard Laufzeit-Faktor (0,5–3,0): <input name="laufzeit" type="number" step="0.1" min="0.5" max="3" value="<?= $S['laufzeit'] ?>"></label>
        <label>Standard Zug-Intensität (0–2): <input name="empfindlichkeit" type="number" step="0.1" min="0" max="2" value="<?= $S['empfindlichkeit'] ?>"></label>
        <label>Mulden-Halt (−100 = fällt sofort aus … 0 = Standard … +100 = trägt über 12 Uhr): <input name="halt" type="number" step="5" min="-100" max="100" value="<?= $S['halt'] ?>"></label>
        <label>Ballgröße (1–2 Bogenlängen, 1,8 = Standard): <input name="ball_groesse" type="number" step="0.1" min="1" max="2" value="<?= $S['ball_groesse'] ?>"></label>
        <label>Schwerkraft (1,0 = leicht … 4,2 = normal … 20,0 = sehr stark): <input name="grav" type="number" step="0.1" min="1" max="20" value="<?= $S['grav'] ?>"></label>
        <label>Anfangs-Widerstand (0,2 = explosiv … 5,0 = zahm): <input name="start_widerstand" type="number" step="0.05" min="0.2" max="5" value="<?= $S['start_widerstand'] ?>"></label>
        <label>Auslauf-Widerstand (0,05 = sehr lang ausrollen … 1,0 = normal … 3,0 = zügig stoppen): <input name="auslauf_widerstand" type="number" step="0.01" min="0.05" max="3" value="<?= $S['auslauf_widerstand'] ?>"></label>
        <label>Rad-Vergrößerung (0–20 %): <input name="radius" type="number" step="1" min="0" max="20" value="<?= $S['radius'] ?>"></label>
        <label>Innerer Kreis (% vom Radius, 10 = klein … 40 = Standard): <input name="inner_kreis" type="number" step="1" min="10" max="40" value="<?= $S['inner_kreis'] ?>"></label>
        <label>Innen-Spitzen Länge (0 = aus … 10 % vom Radius): <input name="innen_spitze" type="number" step="0.5" min="0" max="10" value="<?= $S['innen_spitze'] ?>"></label>
        <label>Innen-Speichen Länge (0 = aus … 10 % vom Radius): <input name="innen_speiche" type="number" step="0.5" min="0" max="10" value="<?= $S['innen_speiche'] ?>"></label>
        <label>Steg-Kranz Größe (0 = deaktiviert … 100 %): <input name="kranz" type="number" step="5" min="0" max="100" value="<?= $S['kranz'] ?>"></label>
        <label>Rand-Spitzen Länge (0 = aus … 10 % vom Radius): <input name="rand_spitze" type="number" step="0.5" min="0" max="10" value="<?= $S['rand_spitze'] ?>"></label>
        <label>Elastizität grob (0,2 = hart … 1,0 = elastisch … 2,0 = superspringend): <input name="elast" type="number" step="0.05" min="0.2" max="2" value="<?= $S['elast'] ?>"></label>
        <label>Elastizität Feinzustellung (−0,10 bis +0,10): <input name="elast_fein" type="number" step="0.01" min="-0.1" max="0.1" value="<?= $S['elast_fein'] ?>"></label>
        <label>Modus:
            <select name="modus">
                <option value="natuerlich"<?= $S['modus'] === 'natuerlich' ? ' selected' : '' ?>>Natürlich (Ergebnis nach Ballphysik)</option>
                <option value="automatik"<?= $S['modus'] === 'automatik' ? ' selected' : '' ?>>Automatik (x./y. Person gewinnt)</option>
            </select>
        </label>
        <label>Automatik: jede <strong>x.</strong> Drehung gewinnt Gästeliste (x): <input name="auto_x" type="number" min="2" value="<?= $S['auto_x'] ?>"></label>
        <label>Automatik: jede <strong>y.</strong> Drehung gewinnt Joker (y): <input name="auto_y" type="number" min="2" value="<?= $S['auto_y'] ?>"></label>
        <label>Zielgruppe Geschlecht:
            <select name="ziel_geschlecht">
                <?php foreach (['alle' => 'Alle', 'm' => 'Nur Männer', 'w' => 'Nur Frauen', 'd' => 'Nur Divers'] as $k => $l): ?>
                <option value="<?= $k ?>"<?= $S['ziel_geschlecht'] === $k ? ' selected' : '' ?>><?= $l ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Zielgruppe Alter von: <input name="ziel_alter_min" type="number" min="14" max="99" value="<?= $S['ziel_alter_min'] ?>"></label>
        <label>Zielgruppe Alter bis: <input name="ziel_alter_max" type="number" min="14" max="99" value="<?= $S['ziel_alter_max'] ?>"></label>
        <label>Drehungen pro Tag (ohne Joker): <input name="limit_pro_tag" type="number" min="1" value="<?= $S['limit_pro_tag'] ?>"></label>
        <label>Sperre nach 2 Nieten (Minuten): <input name="sperre_minuten" type="number" min="5" value="<?= $S['sperre_minuten'] ?>"></label>
        <label>Max. Joker-Drehungen pro Tag: <input name="joker_max" type="number" min="1" value="<?= $S['joker_max'] ?>"></label>
        <label>Freitritt gilt für Event (leer/0 = nächstes Event):
            <select name="event_id">
                <option value="0">– nächstes Event –</option>
                <?php foreach ($events as $ev): ?>
                <option value="<?= (int)$ev['id'] ?>"<?= $S['event_id'] === (int)$ev['id'] ? ' selected' : '' ?>><?= h($ev['titel']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Freitritt-QR gültig (Tage): <input name="gueltigkeit_tage" type="number" min="1" value="<?= $S['gueltigkeit_tage'] ?>"></label>
        <button class="btn" type="submit">Speichern</button>
    </form>
</div>

<div class="card">
    <h3>🎨 Rad Gewinn- & Farbverwaltung</h3>
    <form method="post">
        <input type="hidden" name="action" value="rad_gewinne">
        <label>Grundfarbe für das gesamte Rad: <input type="color" name="grundfarbe" value="<?= h($K['grundfarbe']) ?>"></label>
        <h4>Weitere Gewinnarten</h4>
        <?php if (!$K['gewinnarten']): ?>
        <p class="muted">Noch keine eigenen Gewinnarten definiert.</p>
        <?php endif; ?>
        <?php foreach ($K['gewinnarten'] as $ai => $art): ?>
        <label>Gewinnart <?= $ai + 1 ?> (Segment-Typ c<?= $ai ?>): <input name="gewinnarten[]" value="<?= h($art) ?>" maxlength="40" style="max-width:280px"></label>
        <?php endforeach; ?>
        <label>Neue Gewinnart: <input name="neue_art" maxlength="40" placeholder="z. B. Mystery Gewinn" style="max-width:280px"></label>
        <p class="muted">Art löschen = Feld leeren und speichern. Felder, die diese Art noch zugewiesen haben, fallen auf „Niete“ zurück. „Mystery Gewinn“ &amp; Co. erscheinen danach in den Segment-Dropdowns.</p>
        <div style="max-height:420px;overflow:auto;border:1px solid #2a3140;border-radius:10px;padding:8px;">
            <table class="tabelle">
                <tr><th>#</th><th>Beschriftung</th><th>Gewinnart</th><th>Farbe</th><th>Schriftgröße (0 = Standard)</th></tr>
                <?php for ($i = 0; $i < 37; $i++): $e = $K['segmente'][$i]; $ys = $e['y'];
                    if (preg_match('/^c\d+$/', $ys) && (int)substr($ys, 1) >= count($K['gewinnarten'])) $ys = 'niete'; ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><input name="seg_t[<?= $i ?>]" value="<?= h($e['t']) ?>" maxlength="24" style="width:120px"></td>
                    <td><select name="seg_y[<?= $i ?>]">
                        <option value="niete"<?= $ys === 'niete' ? ' selected' : '' ?>>Niete</option>
                        <option value="gaesteliste"<?= $ys === 'gaesteliste' ? ' selected' : '' ?>>Gästeliste (Gewinn)</option>
                        <option value="joker"<?= $ys === 'joker' ? ' selected' : '' ?>>Joker (nochmal drehen)</option>
                        <?php foreach ($K['gewinnarten'] as $ai => $art): ?>
                        <option value="c<?= $ai ?>"<?= $ys === 'c' . $ai ? ' selected' : '' ?>><?= h($art) ?></option>
                        <?php endforeach; ?>
                    </select></td>
                    <td><input type="color" name="seg_c[<?= $i ?>]" value="<?= h($e['c'] !== '' ? $e['c'] : $K['grundfarbe']) ?>" style="width:44px;padding:0"></td>
                    <td><input name="seg_s[<?= $i ?>]" type="number" min="0" max="28" step="0.5" value="<?= h((string)$e['s']) ?>" style="width:70px"></td>
                </tr>
                <?php endfor; ?>
            </table>
        </div>
        <p class="muted">Farbe = Grundfarbe bedeutet: Segment folgt der Grundfarbe oben. Schriftgröße ist px bei Standard-Radgröße und skaliert mit „Rad-Vergrößerung“.</p>
        <button class="btn" type="submit">Speichern</button>
    </form>
</div>

<div class="card">
    <h3>🧪 Live-Test (keine Buchungen, keine Sperren)</h3>
    <p class="muted">Zieh am Rad wie im Frontend. Widerstand und Ballgröße wirken sofort während des Drehens – Werte gefallen? Oben eintragen und speichern.</p>
    <div class="rad-bereich">
        <canvas id="rad-canvas" width="560" height="560"></canvas>
        <div class="rad-spannung" id="rad-spannung" hidden>
            <div class="rad-spannung-fuellung" id="rad-spannung-fuellung"></div>
            <span class="rad-spannung-label">↘ Spannung</span>
        </div>
    </div>
    <style>
    .rad-regler { display:grid; grid-template-columns:repeat(3,1fr); grid-template-rows:repeat(6,auto); grid-auto-flow:column; gap:14px 24px; align-items:end; }
    .rad-regler .regler { display:flex; flex-direction:column; gap:4px; min-width:0; }
    .rad-regler .regler label { font-size:12px; margin:0; color:#9aa3b2; }
    .rad-regler .regler input[type=range] { width:100%; }
    </style>
    <div class="rad-regler">
        <div class="regler"><label>Rad-Vergrößerung (%): <strong id="rad-radius-wert"><?= $S['radius'] ?></strong></label>
        <input type="range" id="rad-radius" min="0" max="20" step="1" value="<?= $S['radius'] ?>"></div>
        <div class="regler"><label>Innerer Kreis (%): <strong id="rad-inner-wert"><?= $S['inner_kreis'] ?></strong></label>
        <input type="range" id="rad-inner" min="10" max="40" step="1" value="<?= $S['inner_kreis'] ?>"></div>
        <div class="regler"><label>Steg-Kranz (%): <strong id="rad-kranz-wert"><?= $S['kranz'] ?></strong></label>
        <input type="range" id="rad-kranz" min="0" max="100" step="5" value="<?= $S['kranz'] ?>"></div>
        <div class="regler"><label>Rand-Spitzen (%): <strong id="rad-rasp-wert"><?= $S['rand_spitze'] ?></strong></label>
        <input type="range" id="rad-rasp" min="0" max="10" step="0.5" value="<?= $S['rand_spitze'] ?>"></div>
        <div class="regler"><label>Innen-Spitzen (%): <strong id="rad-innsp-wert"><?= $S['innen_spitze'] ?></strong></label>
        <input type="range" id="rad-innsp" min="0" max="10" step="0.5" value="<?= $S['innen_spitze'] ?>"></div>
        <div class="regler"><label>Innen-Speichen (%): <strong id="rad-innspk-wert"><?= $S['innen_speiche'] ?></strong></label>
        <input type="range" id="rad-innspk" min="0" max="10" step="0.5" value="<?= $S['innen_speiche'] ?>"></div>
        <div class="regler"><label>Zug-Intensität: <strong id="rad-sens-wert"><?= $S['empfindlichkeit'] ?></strong>×</label>
        <input type="range" id="rad-sens" min="0" max="2" step="0.1" value="<?= $S['empfindlichkeit'] ?>"></div>
        <div class="regler"><label>Anfangs-Widerstand: <strong id="rad-startw-wert"><?= $S['start_widerstand'] ?></strong></label>
        <input type="range" id="rad-startw" min="0.2" max="5" step="0.05" value="<?= $S['start_widerstand'] ?>"></div>
        <div class="regler"><label>Laufzeit: <strong id="rad-laufzeit-wert"><?= $S['laufzeit'] ?></strong>×</label>
        <input type="range" id="rad-laufzeit" min="0.5" max="3" step="0.1" value="<?= $S['laufzeit'] ?>"></div>
        <div class="regler"><label>Kugellager-Widerstand: <strong id="rad-widerstand-wert"><?= $S['widerstand'] ?></strong></label>
        <input type="range" id="rad-widerstand" min="0.2" max="3" step="0.05" value="<?= $S['widerstand'] ?>"></div>
        <div class="regler"><label>Auslauf-Widerstand: <strong id="rad-auslauf-wert"><?= $S['auslauf_widerstand'] ?></strong></label>
        <input type="range" id="rad-auslauf" min="0.05" max="3" step="0.01" value="<?= $S['auslauf_widerstand'] ?>"></div>
        <div class="regler"><label>Mulden-Halt (−100 … +100): <strong id="rad-halt-wert"><?= $S['halt'] ?></strong></label>
        <input type="range" id="rad-halt" min="-100" max="100" step="5" value="<?= $S['halt'] ?>"></div>
        <div class="regler"><label>Ballgröße (Bogenlängen): <strong id="rad-ball-wert"><?= $S['ball_groesse'] ?></strong></label>
        <input type="range" id="rad-ball" min="1" max="2" step="0.1" value="<?= $S['ball_groesse'] ?>"></div>
        <div class="regler"><label>Elastizität grob: <strong id="rad-elast-wert"><?= $S['elast'] ?></strong></label>
        <input type="range" id="rad-elast" min="0.2" max="2" step="0.05" value="<?= $S['elast'] ?>"></div>
        <div class="regler"><label>Elastizität fein: <strong id="rad-elastfein-wert"><?= $S['elast_fein'] ?></strong></label>
        <input type="range" id="rad-elastfein" min="-0.1" max="0.1" step="0.01" value="<?= $S['elast_fein'] ?>"></div>
        <div class="regler"><label>Schwerkraft: <strong id="rad-grav-wert"><?= $S['grav'] ?></strong></label>
        <input type="range" id="rad-grav" min="1" max="20" step="0.1" value="<?= $S['grav'] ?>"></div>
        <div class="regler"><label>&nbsp;</label><button class="btn small ghost" id="rad-sound-btn" type="button">🔊 Sound an</button></div>
        <div class="regler"><label>&nbsp;</label><button class="btn small" id="rad-save-btn" type="button">💾 Werte speichern</button> <span id="rad-save-status" class="muted"></span></div>
    </div>
    <div class="rad-ergebnis" id="rad-ergebnis" hidden></div>
</div>
<script>
window.RAD_TEST = true;
window.RAD_DARF = true;
window.RAD_WIDERSTAND = <?= (float)$S['widerstand'] ?>;
window.RAD_AUSLAUF_W = <?= (float)$S['auslauf_widerstand'] ?>;
window.RAD_RADIUS = <?= (float)$S['radius'] ?>;
window.RAD_INNER = <?= (float)$S['inner_kreis'] ?>;
window.RAD_INNER_SPITZE = <?= (float)$S['innen_spitze'] ?>;
window.RAD_INNER_SPEICHE = <?= (float)$S['innen_speiche'] ?>;
window.RAD_KRANZ = <?= (float)$S['kranz'] ?>;
window.RAD_RAND_SPITZE = <?= (float)$S['rand_spitze'] ?>;
window.RAD_HALT = <?= (float)$S['halt'] ?>;
window.RAD_BALL = <?= (float)$S['ball_groesse'] ?>;
window.RAD_GRAV = <?= (float)$S['grav'] ?>;
window.RAD_START_W = <?= (float)$S['start_widerstand'] ?>;
window.RAD_ELAST = <?= (float)$S['elast'] ?>;
window.RAD_ELAST_FEIN = <?= (float)$S['elast_fein'] ?>;
window.RAD_GRUNDFARBE = '<?= h($K['grundfarbe']) ?>';
window.RAD_SEGMENTE = <?= json_encode($K['segmente'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
window.RAD_GESCHLECHT = 'm';
(function () {
    function bind(id, liveVar, wertId) {
        var el = document.getElementById(id);
        if (!el) return;
        el.addEventListener('input', function () {
            window[liveVar] = el.value;
            var x = document.getElementById(wertId);
            if (x) x.textContent = el.value;
        });
    }
    bind('rad-widerstand', 'RAD_WIDERSTAND', 'rad-widerstand-wert');
    bind('rad-auslauf', 'RAD_AUSLAUF_W_LIVE', 'rad-auslauf-wert');
    bind('rad-radius', 'RAD_RADIUS_LIVE', 'rad-radius-wert');
    bind('rad-inner', 'RAD_INNER_LIVE', 'rad-inner-wert');
    bind('rad-innsp', 'RAD_INNER_SPITZE_LIVE', 'rad-innsp-wert');
    bind('rad-innspk', 'RAD_INNER_SPEICHE_LIVE', 'rad-innspk-wert');
    bind('rad-kranz', 'RAD_KRANZ_LIVE', 'rad-kranz-wert');
    bind('rad-rasp', 'RAD_RAND_SPITZE_LIVE', 'rad-rasp-wert');
    bind('rad-halt', 'RAD_HALT_LIVE', 'rad-halt-wert');
    bind('rad-startw', 'RAD_START_W_LIVE', 'rad-startw-wert');
    bind('rad-grav', 'RAD_GRAV_LIVE', 'rad-grav-wert');
    bind('rad-ball', 'RAD_BALL_LIVE', 'rad-ball-wert');
    bind('rad-elast', 'RAD_ELAST_LIVE', 'rad-elast-wert');
    bind('rad-elastfein', 'RAD_ELAST_FEIN_LIVE', 'rad-elastfein-wert');
    var saveBtn = document.getElementById('rad-save-btn');
    if (saveBtn) {
        saveBtn.addEventListener('click', function () {
            var form = document.getElementById('rad-einstellungen');
            var fd = new FormData(form);
            fd.append('action', 'save');
            fd.append('ajax', '1');
            var map = {
                'rad-widerstand': 'widerstand', 'rad-auslauf': 'auslauf_widerstand',
                'rad-startw': 'start_widerstand', 'rad-grav': 'grav',
                'rad-ball': 'ball_groesse', 'rad-elast': 'elast',
                'rad-elastfein': 'elast_fein', 'rad-laufzeit': 'laufzeit',
                'rad-sens': 'empfindlichkeit', 'rad-radius': 'radius',
                'rad-inner': 'inner_kreis', 'rad-innsp': 'innen_spitze',
                'rad-innspk': 'innen_speiche', 'rad-kranz': 'kranz',
                'rad-rasp': 'rand_spitze', 'rad-halt': 'halt'
            };
            for (var id in map) {
                var el = document.getElementById(id);
                if (el) fd.set(map[id], el.value);
            }
            fetch('gaesteliste.php', { method: 'POST', body: fd })
                .then(function (r) { return r.ok; })
                .then(function (ok) {
                    var s = document.getElementById('rad-save-status');
                    if (s) {
                        s.textContent = ok ? '✅ Gespeichert' : '❌ Fehler beim Speichern';
                        setTimeout(function () { s.textContent = ''; }, 4000);
                    }
                })
                .catch(function () {
                    var s = document.getElementById('rad-save-status');
                    if (s) s.textContent = '❌ Fehler beim Speichern';
                });
        });
    }
})();
</script>
<script src="../gaesteliste.js?v=<?= filemtime(__DIR__ . '/../gaesteliste.js') ?>"></script>

<div class="card">
    <h3>🕘 Letzte Drehungen</h3>
    <?php if (!$letzte): ?>
        <p class="muted">Noch keine Drehungen.</p>
    <?php else: ?>
        <table class="tabelle">
            <tr><th>Nutzer</th><th>Ergebnis</th><th>Modus</th><th>Segment</th><th>Zeit</th></tr>
            <?php foreach ($letzte as $r): ?>
            <tr>
                <td><?= h((string)$r['username']) ?></td>
                <td><?= $r['ergebnis'] === 'gaesteliste' ? '🎟️ Gästeliste' : ($r['ergebnis'] === 'joker' ? '🔴 Joker' : ($r['ergebnis'] === 'sonstig' ? '🎁 Sondergewinn' : '⬜ Niete')) ?></td>
                <td><?= h($r['modus']) ?></td>
                <td>#<?= ((int)$r['segment']) + 1 ?></td>
                <td><?= h(date('d.m. H:i', strtotime((string)$r['erstellt_am']))) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/../footer.php'; ?>
