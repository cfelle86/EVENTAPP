<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Bonus-System';
$base = '../';
$u = require_admin();

$S = bonus_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_settings') {
        set_setting('bonus_aktiv', isset($_POST['aktiv']) ? '1' : '0');
        set_setting('bonus_p_besuch', (string)max(0, min(1000, (int)($_POST['p_besuch'] ?? 10))));
        set_setting('bonus_p_euro', (string)max(0, min(100, (int)($_POST['p_euro'] ?? 1))));
        set_setting('bonus_p_taxi', (string)max(0, min(1000, (int)($_POST['p_taxi'] ?? 15))));
        set_setting('bonus_p_einladung', (string)max(0, min(1000, (int)($_POST['p_einladung'] ?? 25))));
        set_setting('bonus_p_aktion', (string)max(0, min(1000, (int)($_POST['p_aktion'] ?? 5))));
        set_setting('bonus_p_streak', (string)max(0, min(1000, (int)($_POST['p_streak'] ?? 20))));
        set_setting('bonus_streak_laenge', (string)max(2, min(20, (int)($_POST['streak_laenge'] ?? 3))));
        set_setting('bonus_startbonus', (string)max(0, min(1000, (int)($_POST['startbonus'] ?? 0))));
        set_setting('bonus_umsatz_limit', (string)max(0, min(10000, (int)($_POST['umsatz_limit'] ?? 0))));
        set_setting('bonus_verfall_monate', (string)max(0, min(60, (int)($_POST['verfall_monate'] ?? 12))));
        set_setting('bonus_geschenk_schwelle', (string)max(0, min(100000, (int)($_POST['geschenk_schwelle'] ?? 0))));
        set_setting('bonus_geschenk_titel', trim((string)($_POST['geschenk_titel'] ?? '')) !== '' ? trim((string)$_POST['geschenk_titel']) : 'Überraschungs-Geschenk');
        set_setting('bonus_geschenk_typ', ($_POST['geschenk_typ'] ?? 'guthaben') === 'sonstiges' ? 'sonstiges' : 'guthaben');
        set_setting('bonus_geschenk_wert', (string)max(0, (float)($_POST['geschenk_wert'] ?? 3)));
        set_setting('bonus_gold_tage', (string)max(1, min(365, (int)($_POST['gold_tage'] ?? 30))));
        set_flash('Bonus-Einstellungen gespeichert.');
    } elseif ($action === 'punkte') {
        $ziel = fetch_user((int)($_POST['user_id'] ?? 0));
        $punkte = (int)($_POST['punkte'] ?? 0);
        if (!$ziel) {
            set_flash('Nutzer nicht gefunden.', 'error');
        } elseif ($punkte === 0) {
            set_flash('Punkte 0 – nichts zu tun.', 'error');
        } else {
            db()->prepare('INSERT INTO bonus_punkte (user_id, punkte, art, info) VALUES (?, ?, ?, ?)')
                ->execute([(int)$ziel['id'], $punkte, 'manuell', trim((string)($_POST['grund'] ?? '')) !== '' ? trim((string)$_POST['grund']) : 'Manuelle Anpassung durch Admin']);
            if ($punkte > 0) bonus_geschenk_pruefen((int)$ziel['id']);
            set_flash(($punkte > 0 ? '+' : '') . $punkte . ' Punkte für ' . $ziel['username'] . ' verbucht.');
        }
    } elseif ($action === 'geschenk') {
        $ziel = fetch_user((int)($_POST['user_id'] ?? 0));
        if (!$ziel) {
            set_flash('Nutzer nicht gefunden.', 'error');
        } else {
            $typ = ($_POST['typ'] ?? 'guthaben') === 'sonstiges' ? 'sonstiges' : 'guthaben';
            bonus_geschenk_erstellen((int)$ziel['id'], trim((string)($_POST['titel'] ?? '')) !== '' ? trim((string)$_POST['titel']) : 'Geschenk vom Club', $typ, (float)($_POST['wert'] ?? 0), 'manuell');
            set_flash('🎁 Geschenk für ' . $ziel['username'] . ' bereitgestellt – es poppt beim nächsten App-Start auf.');
        }
    } elseif ($action === 'gold') {
        $ziel = fetch_user((int)($_POST['user_id'] ?? 0));
        $tage = max(1, min(365, (int)($_POST['tage'] ?? $S['gold_tage'])));
        if (!$ziel) {
            set_flash('Nutzer nicht gefunden.', 'error');
        } else {
            $basis = !empty($ziel['gold_bis']) && strtotime((string)$ziel['gold_bis']) > time() ? strtotime((string)$ziel['gold_bis']) : time();
            $bis = date('Y-m-d H:i:s', $basis + $tage * 86400);
            db()->prepare('UPDATE users SET gold_bis = ? WHERE id = ?')->execute([$bis, (int)$ziel['id']]);
            notify((int)$ziel['id'], 'bonus', '👑 Gold-Card verliehen! Du kommst jetzt ' . $tage . ' Tage lang gratis auf alle Events.', 'bonus.php');
            set_flash('👑 Gold-Card für ' . $ziel['username'] . ' verliehen bis ' . date('d.m.Y', strtotime($bis)) . '.');
        }
    } elseif ($action === 'gold_weg') {
        $ziel = fetch_user((int)($_POST['user_id'] ?? 0));
        if ($ziel) {
            db()->prepare('UPDATE users SET gold_bis = NULL WHERE id = ?')->execute([(int)$ziel['id']]);
            set_flash('Gold-Status von ' . $ziel['username'] . ' entzogen.');
        }
    }
    header('Location: bonus.php');
    exit;
}

$suche = trim((string)($_GET['q'] ?? ''));
$rangliste = bonus_rangliste(0, $suche);
$grenze = bonus_verfall_grenze($S);
$nutzer = db()->query('SELECT id, username, vorname, nachname FROM users WHERE is_admin = 0 ORDER BY vorname ASC')->fetchAll();
$goldListe = db()->query('SELECT id, username, vorname, gold_bis FROM users WHERE gold_bis IS NOT NULL AND is_admin = 0 ORDER BY gold_bis ASC')->fetchAll();
$stGifts = db()->query('SELECT g.*, u.username, u.vorname FROM bonus_geschenke g JOIN users u ON u.id = g.user_id ORDER BY g.id DESC LIMIT 25')->fetchAll();
include __DIR__ . '/../header.php';
?>

<h1>⭐ Bonus-System</h1>
<p class="muted">Punkte-Regeln, Rangliste, Geschenke & Gold-Card. Punkte zählen <?= $grenze ? 'rolling: nur die letzten <strong>' . (int)$S['verfall_monate'] . ' Monate</strong>' : 'ohne Verfall' ?>.</p>

<div class="card">
    <h2>⚙️ Punkte-Regeln</h2>
    <form method="post" action="bonus.php">
        <input type="hidden" name="action" value="save_settings">
        <div class="fldrow">
            <div><label class="fld"><input type="checkbox" name="aktiv" <?= $S['aktiv'] ? 'checked' : '' ?>> Bonus-System aktiv</label></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Event-Besuch (Check-in)</label><input type="number" name="p_besuch" min="0" max="1000" value="<?= (int)$S['p_besuch'] ?>"></div>
            <div><label class="fld">Pro 1 € Bar-Umsatz</label><input type="number" name="p_euro" min="0" max="100" value="<?= (int)$S['p_euro'] ?>"></div>
            <div><label class="fld">Taxi-Tour mitgefahren</label><input type="number" name="p_taxi" min="0" max="1000" value="<?= (int)$S['p_taxi'] ?>"></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Freund eingeladen</label><input type="number" name="p_einladung" min="0" max="1000" value="<?= (int)$S['p_einladung'] ?>"></div>
            <div><label class="fld">Gewinnspiel durchgespielt</label><input type="number" name="p_aktion" min="0" max="1000" value="<?= (int)$S['p_aktion'] ?>"></div>
            <div><label class="fld">Streak-Bonus</label><input type="number" name="p_streak" min="0" max="1000" value="<?= (int)$S['p_streak'] ?>"></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Streak: alle X Events in Folge</label><input type="number" name="streak_laenge" min="2" max="20" value="<?= (int)$S['streak_laenge'] ?>"></div>
            <div><label class="fld">Startbonus (Neuregistrierung)</label><input type="number" name="startbonus" min="0" max="1000" value="<?= (int)$S['startbonus'] ?>"></div>
            <div><label class="fld">Umsatz-Punkte-Limit pro Monat (0 = unbegrenzt)</label><input type="number" name="umsatz_limit" min="0" max="10000" value="<?= (int)$S['umsatz_limit'] ?>"></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Punkte-Verfall nach X Monaten (0 = nie)</label><input type="number" name="verfall_monate" min="0" max="60" value="<?= (int)$S['verfall_monate'] ?>"></div>
            <div><label class="fld">Gold-Card: Standard-Dauer (Tage)</label><input type="number" name="gold_tage" min="1" max="365" value="<?= (int)$S['gold_tage'] ?>"></div>
        </div>
        <h3>🎁 Auto-Geschenk ab Punkte-Schwelle</h3>
        <div class="fldrow">
            <div><label class="fld">Schwelle (0 = aus)</label><input type="number" name="geschenk_schwelle" min="0" max="100000" value="<?= (int)$S['geschenk_schwelle'] ?>"></div>
            <div><label class="fld">Titel</label><input type="text" name="geschenk_titel" value="<?= h($S['geschenk_titel']) ?>"></div>
        </div>
        <div class="fldrow">
            <div><label class="fld">Art</label>
                <select name="geschenk_typ">
                    <option value="guthaben" <?= $S['geschenk_typ'] === 'guthaben' ? 'selected' : '' ?>>Guthaben (wird beim Öffnen gutgeschrieben)</option>
                    <option value="sonstiges" <?= $S['geschenk_typ'] === 'sonstiges' ? 'selected' : '' ?>>Sachwert/Prämie (QR an der Kasse)</option>
                </select></div>
            <div><label class="fld">Guthaben-Wert (€)</label><input type="number" name="geschenk_wert" min="0" step="0.50" value="<?= (float)$S['geschenk_wert'] ?>"></div>
        </div>
        <p class="muted">Jeder Nutzer erhält das Auto-Geschenk einmalig, sobald er die Schwelle erreicht. Zusätzlich kannst du jederzeit manuell Geschenke verleihen.</p>
        <button class="btn" type="submit">💾 Speichern</button>
    </form>
</div>

<div class="card">
    <h2>👑 Gold-Card verleihen (manuell)</h2>
    <form method="post" action="bonus.php" class="fldrow">
        <input type="hidden" name="action" value="gold">
        <div><label class="fld">Nutzer</label>
            <select name="user_id" required>
                <?php foreach ($nutzer as $n): ?><option value="<?= (int)$n['id'] ?>"><?= h($n['vorname'] . ' ' . $n['nachname']) ?> (<?= h($n['username']) ?>)</option><?php endforeach; ?>
            </select></div>
        <div><label class="fld">Tage</label><input type="number" name="tage" min="1" max="365" value="<?= (int)$S['gold_tage'] ?>"></div>
        <div style="align-self:end"><button class="btn" type="submit">👑 Verleihen</button></div>
    </form>
    <p class="muted">Der Gold-Look (goldene App, 👑, Countdown) aktiviert sich sofort. Verlängern addiert auf die Restdauer.</p>
    <?php if ($goldListe): ?>
        <div class="table-wrap">
            <table class="list">
                <tr><th>Nutzer</th><th>Gültig bis</th><th>Rest</th><th></th></tr>
                <?php foreach ($goldListe as $g): ?>
                    <tr>
                        <td><?= h($g['vorname']) ?> (<?= h($g['username']) ?>)</td>
                        <td><?= h(date('d.m.Y H:i', strtotime((string)$g['gold_bis']))) ?></td>
                        <td><?= max(0, gold_tage_rest($g)) ?> Tage</td>
                        <td>
                            <form method="post" action="bonus.php">
                                <input type="hidden" name="action" value="gold_weg">
                                <input type="hidden" name="user_id" value="<?= (int)$g['id'] ?>">
                                <button class="btn small ghost" type="submit">Entziehen</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php else: ?>
        <p class="muted">Noch niemand hat die Gold-Card.</p>
    <?php endif; ?>
</div>

<div class="card">
    <h2>🎁 Geschenk verleihen & Punkte anpassen</h2>
    <div class="fldrow">
        <form method="post" action="bonus.php" style="flex:1;display:contents">
            <input type="hidden" name="action" value="geschenk">
            <div><label class="fld">Geschenk für</label>
                <select name="user_id" required>
                    <?php foreach ($nutzer as $n): ?><option value="<?= (int)$n['id'] ?>"><?= h($n['vorname'] . ' ' . $n['nachname']) ?> (<?= h($n['username']) ?>)</option><?php endforeach; ?>
                </select></div>
            <div><label class="fld">Titel</label><input type="text" name="titel" placeholder="z. B. Gratis-Getränk"></div>
            <div><label class="fld">Art</label>
                <select name="typ">
                    <option value="guthaben">Guthaben</option>
                    <option value="sonstiges">Sachwert (QR an Kasse)</option>
                </select></div>
            <div><label class="fld">Wert (€)</label><input type="number" name="wert" min="0" step="0.50" value="3"></div>
            <div style="align-self:end"><button class="btn" type="submit">🎁 Verleihen</button></div>
        </form>
    </div>
    <div class="fldrow" style="margin-top:14px">
        <form method="post" action="bonus.php" style="flex:1;display:contents">
            <input type="hidden" name="action" value="punkte">
            <div><label class="fld">Punkte anpassen für</label>
                <select name="user_id" required>
                    <?php foreach ($nutzer as $n): ?><option value="<?= (int)$n['id'] ?>"><?= h($n['vorname'] . ' ' . $n['nachname']) ?> (<?= h($n['username']) ?>)</option><?php endforeach; ?>
                </select></div>
            <div><label class="fld">Punkte (+/-)</label><input type="number" name="punkte" value="10" required></div>
            <div><label class="fld">Grund</label><input type="text" name="grund" placeholder="z. B. Hilfe beim Aufbau"></div>
            <div style="align-self:end"><button class="btn" type="submit">⭐ Verbuchen</button></div>
        </form>
    </div>
    <?php if ($stGifts): ?>
        <div class="table-wrap" style="margin-top:14px">
            <table class="list">
                <tr><th>Nutzer</th><th>Geschenk</th><th>Wert</th><th>Status</th><th>Datum</th></tr>
                <?php foreach ($stGifts as $g): ?>
                    <tr>
                        <td><?= h($g['vorname']) ?> (<?= h($g['username']) ?>)</td>
                        <td><?= h($g['titel']) ?><?= $g['info'] === 'auto' ? ' <span class="muted">(auto)</span>' : '' ?></td>
                        <td><?= $g['wert_typ'] === 'guthaben' ? money((float)$g['wert']) : 'Sachwert' ?></td>
                        <td><?= $g['status'] === 'bereit' ? '🎁 bereit' : ($g['status'] === 'geoeffnet' ? '📬 geöffnet' : '✅ eingelöst') ?></td>
                        <td class="muted"><?= h(substr((string)$g['erstellt_am'], 5, 11)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <h2>🏆 Rangliste</h2>
    <form method="get" action="bonus.php" class="fldrow">
        <div><label class="fld">Suche (Name/Username)</label><input type="text" name="q" value="<?= h($suche) ?>"></div>
        <div style="align-self:end"><button class="btn small" type="submit">Suchen</button></div>
    </form>
    <div class="table-wrap">
        <table class="list">
            <tr><th>#</th><th>Name</th><th>App-Name</th><th>Wer</th><th>Punkte</th><th>Besuche</th><th>Einladungen</th><th>Gold</th></tr>
            <?php foreach ($rangliste as $i => $r):
                $z = bonus_zaehler((int)$r['id'], $grenze);
            ?>
                <tr>
                    <td><?= $i === 0 ? '🥇' : ($i === 1 ? '🥈' : ($i === 2 ? '🥉' : $i + 1)) ?></td>
                    <td><?= h($r['vorname'] . ' ' . $r['nachname']) ?></td>
                    <td class="muted"><?= h($r['username']) ?></td>
                    <td><?= h(gender_age($r)) ?></td>
                    <td><strong><?= (int)$r['punkte'] ?></strong></td>
                    <td><?= (int)($z['besuch']['n'] ?? 0) ?></td>
                    <td><?= (int)($z['einladung']['n'] ?? 0) ?></td>
                    <td><?= gold_aktiv($r) ? '👑 ' . gold_tage_rest($r) . ' T' : '–' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rangliste): ?><tr><td colspan="8" class="muted">Noch keine Punkte vergeben.</td></tr><?php endif; ?>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
