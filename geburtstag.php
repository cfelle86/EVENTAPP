<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Geburtstags-Paket';
$activePage = 'index';
$u = require_login();
$S = geburtstag_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'buchen') {
        if (!hat_geburtstag_heute($u)) {
            set_flash('Das Paket kann nur vom Geburtstagskind am Geburtstag gebucht werden.', 'error');
        } else {
            $res = geburtstag_paket_buchen($u, (int)($_POST['event_id'] ?? 0));
            set_flash($res['ok'] ? '🎂 Paket gebucht! Jetzt Freunde einladen.' : ($res['error'] ?? 'Fehler.'), $res['ok'] ? 'ok' : 'error');
        }
    } elseif ($action === 'gast_hinzu') {
        $paket = geburtstag_paket_offen((int)$u['id']);
        if (!$paket) {
            set_flash('Kein aktives Paket.', 'error');
        } else {
            $gefunden = geburtstag_suche((string)($_POST['suche'] ?? ''));
            $istArray = is_array($gefunden) && isset($gefunden[0]);
            if (!$gefunden || ($istArray && count($gefunden) !== 1)) {
                set_flash('Kein eindeutiger Treffer. Suche mit VORNAMETTMMJJJJ (z. B. Anna210603).', 'error');
            } else {
                $ziel = $istArray ? $gefunden[0] : $gefunden;
                if ((int)$ziel['id'] === (int)$u['id']) {
                    set_flash('Das bist du selbst. 😄', 'error');
                } else {
                    $gaeste = geburtstag_gaeste((int)$paket['id']);
                    $schon = false;
                    foreach ($gaeste as $g) { if ((int)$g['user_id'] === (int)$ziel['id']) { $schon = true; break; } }
                    if ($schon) {
                        set_flash('Diese Person ist schon im Paket.', 'error');
                    } elseif (count($gaeste) >= $S['personen']) {
                        set_flash('Paket ist voll (maximal ' . $S['personen'] . ' Freunde).', 'error');
                    } else {
                        db()->prepare("INSERT INTO geburtstag_gaeste (paket_id, user_id, status, created_at) VALUES (?, ?, 'eingeladen', ?)")
                            ->execute([(int)$paket['id'], (int)$ziel['id'], date('Y-m-d H:i:s')]);
                        notify((int)$ziel['id'], 'geburtstag', '🎂 ' . $u['vorname'] . ' hat dich zum Geburtstags-Paket eingeladen! Öffne das 🎂-Ticket unten links und nimm an.', 'geburtstag.php');
                        set_flash('🎉 ' . $ziel['vorname'] . ' (' . $ziel['username'] . ') eingeladen. Die Person muss innerhalb von ' . $S['annahme_tage'] . ' Tagen annehmen.');
                    }
                }
            }
        }
    } elseif ($action === 'gast_entfernen') {
        $paket = geburtstag_paket_offen((int)$u['id']);
        if ($paket) {
            db()->prepare("DELETE FROM geburtstag_gaeste WHERE id = ? AND paket_id = ? AND status = 'eingeladen'")
                ->execute([(int)$_POST['gast_id'], (int)$paket['id']]);
            set_flash('Einladung zurückgenommen.');
        }
    } elseif ($action === 'antworten') {
        $ja = ($_POST['antwort'] ?? '') === 'ja';
        $st = db()->prepare("SELECT g.*, p.user_id AS kind_id FROM geburtstag_gaeste g JOIN geburtstag_pakete p ON p.id = g.paket_id WHERE g.id = ? AND g.user_id = ? AND g.status = 'eingeladen'");
        $st->execute([(int)$_POST['gast_id'], (int)$u['id']]);
        $g = $st->fetch();
        if ($g) {
            db()->prepare("UPDATE geburtstag_gaeste SET status = ?, geantwortet_am = ? WHERE id = ?")
                ->execute([$ja ? 'angenommen' : 'abgelehnt', date('Y-m-d H:i:s'), (int)$g['id']]);
            notify((int)$g['kind_id'], 'geburtstag', $ja ? '🎉 ' . $u['vorname'] . ' nimmt beim Geburtstags-Paket teil!' : '😕 ' . $u['vorname'] . ' hat abgesagt.');
            set_flash($ja ? '✅ Zusage gespeichert – dein 🎂-Ticket liegt unten links in der Ecke.' : 'Absage gespeichert.');
        }
    }
    header('Location: geburtstag.php');
    exit;
}

$paket = geburtstag_paket_offen((int)$u['id']);
$gaeste = $paket ? geburtstag_gaeste((int)$paket['id']) : [];
$angenommen = count(array_filter($gaeste, fn($g) => $g['status'] === 'angenommen'));
$events = db()->query('SELECT * FROM events ORDER BY datum ASC LIMIT 8')->fetchAll();
$meineEinladung = null;
$stE = db()->prepare("SELECT p.*, u.vorname AS kind_vorname, g.id AS gast_id FROM geburtstag_pakete p JOIN users u ON u.id = p.user_id JOIN geburtstag_gaeste g ON g.paket_id = p.id AND g.user_id = ? WHERE g.status = 'eingeladen' AND p.status IN ('offen','bestaetigt') ORDER BY p.id DESC LIMIT 1");
$stE->execute([(int)$u['id']]);
$meineEinladung = $stE->fetch();

include __DIR__ . '/header.php';
?>

<?php if ($meineEinladung && !$paket): ?>
    <div class="card center" style="max-width:560px;margin:0 auto;border-color:#ffd166">
        <h2>🎂 Einladung zum Geburtstags-Paket</h2>
        <p><strong><?= h($meineEinladung['kind_vorname']) ?></strong> lädt dich zum Event
            <?php if ($meineEinladung['event_titel']): ?>„<?= h($meineEinladung['event_titel']) ?>"<?php endif; ?> ein – du bekommst ein <strong>gratis Ticket</strong>!</p>
        <form method="post">
            <input type="hidden" name="action" value="antworten">
            <input type="hidden" name="gast_id" value="<?= (int)$meineEinladung['gast_id'] ?>">
            <button class="btn" name="antwort" value="ja" type="submit">✅ Annehmen</button>
            <button class="btn ghost" name="antwort" value="nein" type="submit">Ablehnen</button>
        </form>
    </div>
<?php endif; ?>

<?php if (!$paket): ?>
    <div class="card center" style="max-width:560px;margin:16px auto 0">
        <h2>🎂 Geburtstags-Paket</h2>
        <?php if (hat_geburtstag_heute($u)): ?>
            <p>🎉 <strong>Alles Gute zum Geburtstag!</strong> Du hast ein Gratis-Paket für <strong><?= (int)$S['personen'] ?> Freunde</strong> gewonnen.</p>
            <p class="muted">Gültig bis <?= h(date('d.m.Y', strtotime(geburtstag_gueltig_bis($S)))) ?> · Mindestens <?= (int)$S['einladen_min'] ?> Freunde einladen, davon müssen <?= (int)$S['checkin_min'] ?> zusammen mit dir einchecken<?= $S['geschenk_aktiv'] ? ' · Geschenk: ' . h($S['geschenk']) : '' ?>.</p>
            <form method="post" style="margin-top:12px">
                <input type="hidden" name="action" value="buchen">
                <label class="fld">Event vorab buchen</label>
                <select name="event_id" required>
                    <?php foreach ($events as $e): ?>
                        <option value="<?= (int)$e['id'] ?>"><?= h($e['titel']) ?> (<?= h(date('d.m.Y', strtotime((string)$e['datum']))) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <div style="height:10px"></div>
                <button class="btn" type="submit">🎟️ Jetzt kostenlos buchen</button>
            </form>
        <?php else: ?>
            <p class="muted">Das Geburtstags-Paket wird am eigenen Geburtstag freigeschaltet: gratis Eintritt + <?= (int)$S['personen'] ?> Freunde, die du über die Suchfunktion (VORNAMETTMMJJJJ) einlädst. Ihr checkt zusammen ein – und wenn genug von euch da sind, gibt's<?= $S['geschenk_aktiv'] ? ' sogar ein Geschenk (' . h($S['geschenk']) . ')' : ' das Paket komplett kostenlos' ?>. 🎉</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="card" style="max-width:640px;margin:0 auto">
        <h2>🎂 Mein Geburtstags-Paket</h2>
        <p class="muted">Event: <strong><?= h($paket['event_titel'] ?? '–') ?></strong> · Gültig bis <strong><?= h(date('d.m.Y', strtotime((string)$paket['gueltig_bis']))) ?></strong></p>
        <p>Zusagen: <strong><?= $angenommen ?></strong> von <?= count($gaeste) ?> Eingeladenen
            <?php if ($angenommen < $S['checkin_min']): ?>
                <span class="warn">⚠️ Mindestens <?= (int)$S['checkin_min'] ?> Freunde müssen zusammen mit dir einchecken, sonst gilt: <?= $S['nicht_erfuellt'] === 'zahlen' ? 'alle zahlen, nur du bist frei' : 'Tickets bleiben gültig, aber kein Geschenk' ?>.</span>
            <?php else: ?>
                ✅ Mindestzahl erreicht!
            <?php endif; ?>
        </p>

        <h3>Freunde einladen</h3>
        <form method="post" class="form-row">
            <input type="hidden" name="action" value="gast_hinzu">
            <label>Suche (VORNAMETTMMJJJJ, z. B. Anna210603) <input type="text" name="suche" required maxlength="40"></label>
            <button class="btn" type="submit">+ Hinzufügen</button>
        </form>
        <p class="muted">So findest du Freunde mit App-Konto: Vorname + Geburtsdatum (TTMMJJJJ) = App-Name.</p>

        <div class="table-wrap">
            <table class="list">
                <tr><th>Person</th><th>App-Name</th><th>Status</th><th></th></tr>
                <?php foreach ($gaeste as $g): ?>
                    <tr>
                        <td><?= h($g['vorname']) ?> (<?= h(gender_age($g)) ?>)</td>
                        <td class="muted"><?= h($g['username']) ?></td>
                        <td><?= $g['status'] === 'angenommen' ? '✅ Zusage' : ($g['status'] === 'abgelehnt' ? '❌ Abgesagt' : '⏳ lädt … noch ' . geburtstag_annahme_rest($g, $S) . ' Tage Zeit') ?></td>
                        <td>
                            <?php if ($g['status'] === 'eingeladen'): ?>
                                <form method="post"><input type="hidden" name="action" value="gast_entfernen"><input type="hidden" name="gast_id" value="<?= (int)$g['id'] ?>"><button class="btn small ghost" type="submit">Zurücknehmen</button></form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$gaeste): ?><tr><td colspan="4" class="muted">Noch niemand eingeladen.</td></tr><?php endif; ?>
            </table>
        </div>
        <p class="muted">Einladungen müssen innerhalb von <?= (int)$S['annahme_tage'] ?> Tagen angenommen werden. Am Partytag checkt ihr <strong>zusammen</strong> ein – zeig dazu deinen 🎂-Button unten links an der Kasse.</p>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
