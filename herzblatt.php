<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Herzblatt';
$activePage = '';
$u = current_user();
if (!$u) {
    header('Location: login.php');
    exit;
}
$S = herz_settings();
if (!$S['aktiv']) {
    include __DIR__ . '/header.php';
    echo '<h1>💘 Herzblatt</h1><div class="card"><p class="muted">Herzblatt ist gerade nicht aktiv – schau später wieder vorbei!</p></div>';
    include __DIR__ . '/footer.php';
    exit;
}
herz_seed_vorschlaege();

$meldung = null;
$meldungTyp = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'senden') {
    $res = herz_nachricht_senden(
        $u,
        (int)($_POST['ziel_nummer'] ?? 0),
        (string)($_POST['art'] ?? 'gruss'),
        (string)($_POST['text'] ?? ''),
        isset($_POST['eigene_nummer']),
        (float)($_POST['preis_bestaetigt'] ?? -1),
        $S
    );
    $meldung = $res['msg'];
    $meldungTyp = $res['ok'] ? 'ok' : 'error';
    $u = fetch_user((int)$u['id']);
}

$meineNummer = herz_nummer($u, $S);
$preis = herz_aktueller_preis($S);
$stMeine = db()->prepare('SELECT * FROM herz_nachrichten WHERE user_id = ? ORDER BY id DESC LIMIT 10');
$stMeine->execute([(int)$u['id']]);
$meine = $stMeine->fetchAll();
include __DIR__ . '/header.php';
?>

<h1>💘 Herzblatt-Live</h1>
<p class="muted">Du hast die Herz-Nummer <strong>❤️ #<?= $meineNummer ?></strong> (steht auf deinem Sticker). Schreib eine Nachricht an eine andere Nummer – sie erscheint an der Leinwand im Saal.</p>

<?php if ($meldung): ?>
    <div class="card" style="border-left:4px solid <?= $meldungTyp === 'ok' ? 'var(--ok)' : 'var(--warn)' ?>">
        <?= h($meldung) ?>
    </div>
<?php endif; ?>

<div class="card">
    <h2>💌 Nachricht schreiben</h2>
    <form method="post" action="herzblatt.php" id="herz-form">
        <input type="hidden" name="action" value="senden">
        <input type="hidden" name="preis_bestaetigt" id="preis-bestaetigt" value="<?= h(number_format($preis, 2, '.', '')) ?>">
        <div class="fldrow">
            <div>
                <label class="fld">Nachrichtenart</label>
                <select name="art" id="herz-art">
                    <option value="suche">🔍 Ich suche …</option>
                    <option value="biete">🌟 Ich biete mich an …</option>
                    <option value="gruss">💬 Einfach ein Gruß …</option>
                </select>
            </div>
            <div>
                <label class="fld">An Herz-Nummer</label>
                <input type="number" name="ziel_nummer" min="<?= (int)$S['num_min'] ?>" max="<?= (int)$S['num_max'] ?>" placeholder="z. B. <?= (int)$S['num_min'] + 7 ?>" required>
            </div>
        </div>
        <label class="fld">Deine Nachricht <span class="muted">(max. <?= (int)$S['text_max'] ?> Zeichen)</span></label>
        <textarea name="text" id="herz-text" rows="3" maxlength="<?= (int)$S['text_max'] ?>" required placeholder="Schreib was Schönes, Freches oder Lustiges …"></textarea>
        <div class="muted" style="text-align:right"><span id="zeichen-count">0</span>/<?= (int)$S['text_max'] ?></div>
        <label class="fld"><input type="checkbox" name="eigene_nummer" value="1"> Meine Herz-Nummer mit anzeigen (❤️#<?= $meineNummer ?>)</label>
        <div class="herz-preis-box">
            <span>Aktueller Preis: <strong id="herz-preis"><?= money($preis) ?></strong></span>
            <?php if ($S['dynamisch']): ?><span class="muted">Dynamisch: steigt bei vielen Nachrichten, fällt auf <?= money(0) ?>, wenn gerade niemand schreibt.</span><?php endif; ?>
        </div>
        <div class="fldrow">
            <button class="btn" type="button" id="herz-vorschlag">💡 Vorschlag einfügen</button>
            <button class="btn ok" type="submit" id="herz-absenden">💌 Verbindlich für <?= money($preis) ?> senden</button>
        </div>
        <p class="muted">Der Preis wird beim Senden geprüft – hat er sich geändert, fragen wir nochmal nach. Das Guthaben kann dadurch nicht unter 0 fallen.</p>
    </form>
</div>

<div class="card">
    <h2>📡 Beamer-Ansicht</h2>
    <p class="muted">Für die Leinwand im Saal: <a href="beamer.php" target="_blank">beamer.php öffnen</a> (Vollbild, aktualisiert sich automatisch).</p>
</div>

<div class="card">
    <h2>📜 Meine letzten Nachrichten</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>An</th><th>Art</th><th>Text</th><th>Kosten</th><th>Status</th></tr>
            <?php foreach ($meine as $m): ?>
                <tr>
                    <td>❤️#<?= (int)$m['ziel_nummer'] ?></td>
                    <td><?= $m['art'] === 'suche' ? '🔍 sucht' : ($m['art'] === 'biete' ? '🌟 bietet' : '💬 Gruß') ?></td>
                    <td><?= h(mb_substr((string)$m['text'], 0, 60)) ?><?= mb_strlen((string)$m['text']) > 60 ? '…' : '' ?></td>
                    <td><?= money((float)$m['preis']) ?></td>
                    <td><?= $m['status'] === 'wartet' ? '⏳ in Prüfung' : ($m['status'] === 'freigegeben' ? '📡 kommt gleich' : ($m['status'] === 'gezeigt' ? '✅ gezeigt' : '🚫 abgelehnt')) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$meine): ?><tr><td colspan="5" class="muted">Noch keine Nachrichten – trau dich!</td></tr><?php endif; ?>
        </table>
    </div>
</div>

<script src="<?= $base ?>herzblatt.js?v=<?= filemtime(__DIR__ . '/herzblatt.js') ?>"></script>
<?php include __DIR__ . '/footer.php'; ?>
