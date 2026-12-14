<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Playroom';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        set_setting('play_aktiv', isset($_POST['aktiv']) ? '1' : '0');
        set_setting('play_prize_wert', (string)max(0.5, (float)($_POST['prize_wert'] ?? 3)));
        set_setting('play_prize_minuten', (string)max(5, (int)($_POST['prize_minuten'] ?? 180)));
        set_setting('play_popup_sek', (string)max(5, (int)($_POST['popup_sek'] ?? 45)));
        set_setting('play_match_timeout', (string)max(10, (int)($_POST['match_timeout'] ?? 25)));
        set_setting('play_bot_siegquote_erst', (string)min(100, max(0, (int)($_POST['sieg_erst'] ?? 20))));
        set_setting('play_bot_siegquote_gutschein', (string)min(100, max(0, (int)($_POST['sieg_gutschein'] ?? 5))));
        set_setting('play_chat_dauer', (string)max(1, (int)($_POST['chat_dauer'] ?? 4)));
        foreach (['quiz', 'beatdrop', 'whack', 'flip', 'ballon'] as $spiel) {
            set_setting('play_spiel_' . $spiel, isset($_POST['spiel_' . $spiel]) ? '1' : '0');
        }
        set_setting('play_fahrer_gutschein', (string)max(0, (float)($_POST['fahrer_wert'] ?? 2.5)));
        set_setting('play_fahrer_gutschein_minuten', (string)max(30, (int)($_POST['fahrer_minuten'] ?? 10080)));
        set_flash('Playroom-Einstellungen gespeichert.');
        header('Location: playroom.php');
        exit;
    }
    if ($action === 'save_texte') {
        set_setting('play_bot_saetze', trim((string)($_POST['bot_saetze'] ?? '')));
        set_setting('play_startfragen', trim((string)($_POST['startfragen'] ?? '')));
        set_setting('play_nachfragen', trim((string)($_POST['nachfragen'] ?? '')));
        set_setting('play_bot_fragen', trim((string)($_POST['bot_fragen'] ?? '')));
        set_setting('play_bot_schimpfwoerter', trim((string)($_POST['schimpfwoerter'] ?? '')));
        set_flash('Bot-Texte gespeichert.');
        header('Location: playroom.php');
        exit;
    }
    if ($action === 'save_ki') {
        set_setting('play_ki_key', trim((string)($_POST['ki_key'] ?? '')));
        set_setting('play_ki_modell', trim((string)($_POST['ki_modell'] ?? 'mistral-small-latest')));
        set_setting('play_ki_url', trim((string)($_POST['ki_url'] ?? 'https://api.mistral.ai/v1/chat/completions')));
        set_setting('play_ki_person', trim((string)($_POST['ki_person'] ?? '')));
        set_flash('KI-Einstellungen gespeichert. Ohne API-Key antwortet der Bot automatisch simuliert.');
        header('Location: playroom.php');
        exit;
    }
    if ($action === 'ban') {
        $mid = (int)($_POST['meldung_id'] ?? 0);
        $st = db()->prepare('SELECT * FROM chat_meldungen WHERE id = ?');
        $st->execute([$mid]);
        $m = $st->fetch();
        if ($m) {
            $tage = max(1, min(365, (int)($_POST['tage'] ?? 3)));
            $grund = trim((string)($_POST['grund'] ?? 'Chat-Meldung'));
            db()->prepare('UPDATE users SET sperre_bis = ?, sperre_grund = ? WHERE id = ?')
                ->execute([date('Y-m-d H:i:s', time() + $tage * 86400), $grund, (int)$m['gegen_user']]);
            set_flash('Nutzer #' . (int)$m['gegen_user'] . ' für ' . $tage . ' Tage gesperrt.');
        }
        header('Location: playroom.php');
        exit;
    }
    if ($action === 'meldung_ok') {
        db()->prepare('DELETE FROM chat_meldungen WHERE id = ?')->execute([(int)($_POST['meldung_id'] ?? 0)]);
        set_flash('Meldung verworfen.');
        header('Location: playroom.php');
        exit;
    }
}

$S = play_settings();
$stats = [
    'spiele' => (int)db()->query("SELECT COUNT(*) AS c FROM playroom_spiele WHERE status = 'fertig'")->fetch()['c'],
    'bot' => (int)db()->query("SELECT COUNT(*) AS c FROM playroom_spiele WHERE status = 'fertig' AND bot_modus = 1")->fetch()['c'],
    'siege' => (int)db()->query('SELECT COUNT(*) AS c FROM playroom_spiele WHERE gewinner_id IS NOT NULL')->fetch()['c'],
    'gutscheine' => (float)db()->query("SELECT COALESCE(SUM(wert), 0) AS s FROM gutscheine WHERE quelle = 'playroom'")->fetch()['s'],
    'fahrer' => (float)db()->query("SELECT COALESCE(SUM(wert), 0) AS s FROM gutscheine WHERE quelle = 'fahrer'")->fetch()['s'],
];
$meldungen = db()->query('SELECT m.*, u1.username AS von_name, u2.username AS gegen_name FROM chat_meldungen m LEFT JOIN users u1 ON u1.id = m.von_user LEFT JOIN users u2 ON u2.id = m.gegen_user ORDER BY m.id DESC LIMIT 50')->fetchAll();
$gutscheine = db()->query('SELECT g.*, u.username FROM gutscheine g LEFT JOIN users u ON u.id = g.user_id ORDER BY g.id DESC LIMIT 30')->fetchAll();
include __DIR__ . '/header.php';
?>
<div class="page-head">
    <h1>🎮 Playroom (Backend)</h1>
    <p class="muted">Spiele steuern, Gewinnhöhe, Bot-Verhalten, Chat und Meldungen.</p>
</div>

<div class="card">
    <h3>📊 Statistik</h3>
    <ul class="stat-liste">
        <li>Fertige Spiele: <strong><?= $stats['spiele'] ?></strong> (davon gegen Bot: <?= $stats['bot'] ?>)</li>
        <li>Siege von echten Nutzern: <strong><?= $stats['siege'] ?></strong></li>
        <li>Ausgegebene Playroom-Gutscheine: <strong><?= money($stats['gutscheine']) ?></strong></li>
        <li>Fahrer-Gutscheine (QR-Verifizierung): <strong><?= money($stats['fahrer']) ?></strong></li>
    </ul>
</div>

<div class="card">
    <h3>⚙️ Einstellungen</h3>
    <form method="post" class="grid-form">
        <input type="hidden" name="action" value="save">
        <label class="check"><input type="checkbox" name="aktiv"<?= $S['aktiv'] ? ' checked' : '' ?>> Playroom aktiv</label>
        <label>Gewinn-Wert (€): <input name="prize_wert" type="number" step="0.5" min="0.5" value="<?= $S['wert'] ?>"></label>
        <label>Gewinn gültig (Minuten): <input name="prize_minuten" type="number" min="5" value="<?= $S['minuten'] ?>"></label>
        <label>Popup nach X Sekunden: <input name="popup_sek" type="number" min="5" value="<?= $S['popup_sek'] ?>"></label>
        <label>Bot-Timeout (Sekunden warten): <input name="match_timeout" type="number" min="10" value="<?= $S['match_timeout'] ?>"></label>
        <label>Siegquote Mensch (1. Spiel, %): <input name="sieg_erst" type="number" min="0" max="100" value="<?= $S['sieg_erst'] ?>"></label>
        <label>Siegquote Mensch (schon Gutschein erhalten, %): <input name="sieg_gutschein" type="number" min="0" max="100" value="<?= $S['sieg_gutschein'] ?>"></label>
        <label>Auto-Chat schließen nach (Minuten): <input name="chat_dauer" type="number" min="1" value="<?= $S['chat_dauer'] ?>"></label>
        <label>Fahrer-Gutschein (€, bei QR-Verifizierung): <input name="fahrer_wert" type="number" step="0.5" min="0" value="<?= $S['fahrer_wert'] ?>"></label>
        <label>Fahrer-Gutschein gültig (Minuten): <input name="fahrer_minuten" type="number" min="30" value="<?= $S['fahrer_minuten'] ?>"></label>
        <fieldset class="spiel-toggles">
            <legend>Spiele sichtbar/aktiv</legend>
            <label class="check"><input type="checkbox" name="spiel_quiz"<?= $S['spiele']['quiz'] ? ' checked' : '' ?>> 🧠 Quizduell</label>
            <label class="check"><input type="checkbox" name="spiel_beatdrop"<?= $S['spiele']['beatdrop'] ? ' checked' : '' ?>> 🎧 Beat-Drop</label>
            <label class="check"><input type="checkbox" name="spiel_whack"<?= $S['spiele']['whack'] ? ' checked' : '' ?>> 🥁 Whack the Beat</label>
            <label class="check"><input type="checkbox" name="spiel_flip"<?= $S['spiele']['flip'] ? ' checked' : '' ?>> 🍺 Bierdeckel-Flip</label>
            <label class="check"><input type="checkbox" name="spiel_ballon"<?= $S['spiele']['ballon'] ? ' checked' : '' ?>> 🎈 Ballon-Duell</label>
        </fieldset>
        <button class="btn" type="submit">Speichern</button>
    </form>
    <p class="muted">Neue Spiele: später einfach als weiteres Spiel registrieren (Architektur: spiel-Typ in playroom_spiele + Modul in playroom.js).</p>
</div>

<div class="card">
    <h3>💬 Bot- & Chat-Texte</h3>
    <form method="post">
        <input type="hidden" name="action" value="save_texte">
        <label>Bot-Sätze nach dem Spiel (einer pro Zeile, gerne bayerisch / mit Tippfehlern):</label>
        <textarea name="bot_saetze" rows="8"><?= h(implode("\n", $S['bot_saetze'])) ?></textarea>
        <label>System-Startfragen (eine pro Zeile):</label>
        <textarea name="startfragen" rows="3"><?= h(implode("\n", $S['startfragen'])) ?></textarea>
        <label>System-Nachfragen bei Funkstille (eine pro Zeile, max. Anzahl = Zeilen):</label>
        <textarea name="nachfragen" rows="3"><?= h(implode("\n", $S['nachfragen'])) ?></textarea>
        <label>Bot-Eigenfragen im Chat (einer pro Zeile):</label>
        <textarea name="bot_fragen" rows="4"><?= h(implode("\n", $S['bot_fragen'])) ?></textarea>
        <label>Schimpf-Wörter für Eskalation (eine pro Zeile, kleingeschrieben – ab 3 Treffen verlässt der Bot den Chat):</label>
        <textarea name="schimpfwoerter" rows="4"><?= h(implode("\n", $S['schimpf'])) ?></textarea>
        <button class="btn" type="submit">Texte speichern</button>
    </form>
</div>

<div class="card">
    <h3>🤖 KI-Chatbot (optional)</h3>
    <p class="muted">Standard: simulierter Bot (Regel-Engine). Trägst du hier einen API-Key ein, antwortet der Bot im Chat mit echter KI – bei Fehler oder blockiertem cURL greift automatisch die Simulation.</p>
    <form method="post">
        <input type="hidden" name="action" value="save_ki">
        <label>API-Key (z. B. von Mistral AI, leer = nur Simulation):</label>
        <input type="password" name="ki_key" value="<?= h($S['ki_key']) ?>" autocomplete="new-password">
        <label>Modell:</label>
        <input type="text" name="ki_modell" value="<?= h($S['ki_modell']) ?>">
        <label>API-URL:</label>
        <input type="text" name="ki_url" value="<?= h($S['ki_url']) ?>">
        <label>Persönlichkeit / System-Prompt (leer = Standard-Party-Persona):</label>
        <textarea name="ki_person" rows="3"><?= h($S['ki_person']) ?></textarea>
        <button class="btn" type="submit">KI-Einstellungen speichern</button>
    </form>
</div>

<div class="card">
    <h3>🚩 Meldungen (<?= count($meldungen) ?>)</h3>
    <?php if (!$meldungen): ?>
        <p class="muted">Keine offenen Meldungen.</p>
    <?php else: ?>
        <table class="tabelle">
            <tr><th>Von</th><th>Gegen</th><th>Grund</th><th>Chat</th><th>Datum</th><th>Aktion</th></tr>
            <?php foreach ($meldungen as $m): ?>
            <tr>
                <td><?= h((string)$m['von_name']) ?></td>
                <td><?= h((string)$m['gegen_name']) ?></td>
                <td><?= h((string)$m['grund']) ?></td>
                <td>#<?= (int)$m['chat_id'] ?></td>
                <td><?= h(date('d.m. H:i', strtotime((string)$m['erstellt_am']))) ?></td>
                <td>
                    <form method="post" class="form-zeile">
                        <input type="hidden" name="action" value="ban">
                        <input type="hidden" name="meldung_id" value="<?= (int)$m['id'] ?>">
                        <input type="hidden" name="grund" value="Playroom-Meldung: <?= h(mb_substr((string)$m['grund'], 0, 80)) ?>">
                        <input name="tage" type="number" min="1" max="365" value="3" size="2"> Tage
                        <button class="btn small warn" type="submit">🔒 Sperren</button>
                    </form>
                    <form method="post">
                        <input type="hidden" name="action" value="meldung_ok">
                        <input type="hidden" name="meldung_id" value="<?= (int)$m['id'] ?>">
                        <button class="btn small ghost" type="submit">OK</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</div>

<div class="card">
    <h3>🎟️ Letzte Gutscheine</h3>
    <table class="tabelle">
        <tr><th>Nutzer</th><th>Titel</th><th>Wert</th><th>Quelle</th><th>Status</th><th>Läuft ab</th></tr>
        <?php foreach ($gutscheine as $g): ?>
        <tr>
            <td><?= h((string)$g['username']) ?></td>
            <td><?= h($g['titel']) ?></td>
            <td><?= money((float)$g['wert']) ?></td>
            <td><?= h($g['quelle']) ?></td>
            <td><?= h($g['status']) ?></td>
            <td><?= h(date('d.m. H:i', strtotime((string)$g['laeuft_ab']))) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>
<?php include __DIR__ . '/../footer.php'; ?>
