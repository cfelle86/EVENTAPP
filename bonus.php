<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Bonus-Club';
$activePage = 'bonus';
$u = current_user();
if (!$u) {
    header('Location: login.php');
    exit;
}
$S = bonus_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'oeffnen') {
    $r = bonus_geschenk_oeffnen((int)$u['id']);
    set_flash($r['ok'] ? '🎉 Geschenk geöffnet!' : $r['msg'], $r['ok'] ? '' : 'error');
    header('Location: bonus.php');
    exit;
}

$uid = (int)$u['id'];
$punkte = bonus_stand($uid, $S);
$platz = $S['aktiv'] ? bonus_platz($uid) : 0;
$grenze = bonus_verfall_grenze($S);
$zaehler = bonus_zaehler($uid, $grenze);
$geschenkOffen = $S['aktiv'] ? bonus_geschenk_offen($uid) : null;
$geschenke = bonus_geschenke_fuer($uid);
$stHist = db()->prepare('SELECT * FROM bonus_punkte WHERE user_id = ? ORDER BY id DESC LIMIT 30');
$stHist->execute([$uid]);
$historie = $stHist->fetchAll();
$top = $S['aktiv'] ? bonus_rangliste(10) : [];
$code = bonus_invite_code($u);
$goldTage = gold_tage_rest($u);
$schwelle = $S['geschenk_schwelle'];
include __DIR__ . '/header.php';
?>

<h1>⭐ Bonus-Club</h1>

<div class="card center <?= gold_aktiv($u) ? 'gold-card' : '' ?>">
    <?php if (gold_aktiv($u)): ?>
        <div class="gold-krone">👑</div>
        <h2>Gold-Mitglied</h2>
        <p>Du kommst <strong><?= (int)$S['gold_tage'] > 0 ? '' : '' ?>noch <?= $goldTage ?> Tage</strong> kostenlos auf alle Events – zeig an der Kasse einfach deine <a href="qr.php">Gold-QR</a>.</p>
    <?php endif; ?>
    <div class="punkte-riesig"><?= $punkte ?></div>
    <p class="muted">Punkte<?= $platz > 0 ? ' · <strong>Platz ' . $platz . '</strong> im Club' : '' ?>
        <?= $grenze ? ' · Sammlung der letzten ' . (int)$S['verfall_monate'] . ' Monate' : '' ?></p>
    <?php if ($schwelle > 0): ?>
        <?php $fortschritt = min(100, (int)round($punkte / $schwelle * 100)); ?>
        <div class="bonus-fortschritt"><div class="bonus-fortschritt-fuellung" style="width:<?= $fortschritt ?>%"></div></div>
        <p class="muted"><?= $punkte >= $schwelle ? '🎁 Geschenk-Stufe erreicht!' : 'Noch ' . ($schwelle - $punkte) . ' Punkte bis zu deinem Geschenk.' ?></p>
    <?php endif; ?>
</div>

<?php if ($geschenkOffen): ?>
    <div class="card center geschenk-karte-box">
        <div class="geschenk-emoji">🎁</div>
        <h2><?= h($geschenkOffen['titel']) ?></h2>
        <p class="muted">Klicke auf die Kiste und öffne dein Geschenk!</p>
        <form method="post" action="bonus.php">
            <input type="hidden" name="action" value="oeffnen">
            <button class="btn geschenk-btn" type="submit">🎁 Öffnen</button>
        </form>
    </div>
<?php endif; ?>

<div class="card">
    <h2>💌 Freunde einladen</h2>
    <p class="muted">Schick deinen Einladungscode an Freunde. Registrieren sie sich damit, bekommst du <strong><?= (int)$S['p_einladung'] ?> Punkte</strong> pro Freund<?= (int)$S['startbonus'] > 0 ? ' und dein Freund ' . (int)$S['startbonus'] . ' Startpunkte' : '' ?>.</p>
    <div class="invite-box">
        <code id="invite-code"><?= h($code) ?></code>
        <button class="btn small" type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('invite-code').textContent)">📋 Kopieren</button>
    </div>
    <?php $invitePfad = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\'); ?>
    <p class="muted">Link: <code><?= h((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'deine-domain') . $invitePfad . '/register.php?ref=' . $code) ?></code></p>
</div>

<?php if ($geschenke): ?>
<div class="card">
    <h2>🎁 Meine Geschenke</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Geschenk</th><th>Wert</th><th>Status</th><th>Datum</th></tr>
            <?php foreach ($geschenke as $g): ?>
                <tr>
                    <td><?= h($g['titel']) ?></td>
                    <td><?= $g['wert_typ'] === 'guthaben' ? money((float)$g['wert']) : 'Sachwert' ?></td>
                    <td><?= $g['status'] === 'bereit' ? '🎁 bereit zum Öffnen' : ($g['status'] === 'geoeffnet' ? '📬 geöffnet – an der Kasse per QR einlösen' : '✅ eingelöst') ?></td>
                    <td class="muted"><?= h(substr((string)$g['erstellt_am'], 5, 11)) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php if (in_array('geoeffnet', array_column($geschenke, 'status'), true)): ?>
        <p class="muted">Geöffnete Sachgeschenke löst du an der Theken-Kasse ein: QR-Code anzeigen lassen und scannen. <a class="btn small" href="qr.php">Zur QR-Seite</a></p>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
    <h2>📜 Deine Punkte-Historie</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Was</th><th>Punkte</th><th>Wann</th></tr>
            <?php foreach ($historie as $hRow): ?>
                <tr>
                    <td><?= h(bonus_info_text((string)$hRow['art'], $hRow['info'])) ?></td>
                    <td class="<?= (int)$hRow['punkte'] >= 0 ? 'punktuell-pos' : 'punktuell-neg' ?>"><?= (int)$hRow['punkte'] > 0 ? '+' : '' ?><?= (int)$hRow['punkte'] ?></td>
                    <td class="muted"><?= h(substr((string)$hRow['erstellt_am'], 5, 11)) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$historie): ?><tr><td colspan="3" class="muted">Noch keine Punkte gesammelt – komm zum nächsten Event!</td></tr><?php endif; ?>
        </table>
    </div>
</div>

<?php if ($top): ?>
<div class="card">
    <h2>🏆 Top 10 des Clubs</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>#</th><th>Wer</th><th>Punkte</th></tr>
            <?php foreach ($top as $i => $r): ?>
                <tr class="<?= (int)$r['id'] === $uid ? 'bonus-ich' : '' ?>">
                    <td><?= $i === 0 ? '🥇' : ($i === 1 ? '🥈' : ($i === 2 ? '🥉' : $i + 1)) ?></td>
                    <td><?= h(gender_age($r)) ?><?= gold_aktiv($r) ? ' 👑' : '' ?></td>
                    <td><strong><?= (int)$r['punkte'] ?></strong></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <p class="muted">Anonym: nur Geschlecht + Alter, genau wie beim Mitfahr-Radar.</p>
</div>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
