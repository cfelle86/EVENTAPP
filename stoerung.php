<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Störung melden';
$activePage = 'stoerung';
$u = require_login();

$zonen = schranke_zonen();
$meldung = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $zone = trim($_POST['zone'] ?? '');
    $meldung = stoerung_melden($zone);
    set_flash($meldung['msg'], $meldung['ok'] ? 'ok' : 'error');
    header('Location: stoerung.php');
    exit;
}

include __DIR__ . '/header.php';
?>

<h1>🚨 Störung melden</h1>
<p class="muted">Deine Meldung ist <strong>völlig anonym</strong> – es wird nur die Zone und die Uhrzeit gespeichert, kein Name. Security sieht im Backend, wo gerade mehrere Meldungen zusammenkommen.</p>

<div class="card" style="max-width:520px">
    <h3>Wo passiert es gerade?</h3>
    <?php if (!$zonen): ?>
        <p class="warn">Aktuell sind keine Zonen definiert. Bitte den Admin, Zonen einzurichten.</p>
    <?php else: ?>
        <form method="post" action="stoerung.php">
            <?php foreach ($zonen as $zone): ?>
                <button class="btn" type="submit" name="zone" value="<?= h($zone) ?>" style="margin:6px 6px 0 0">📍 <?= h($zone) ?></button>
            <?php endforeach; ?>
        </form>
        <p class="muted small" style="margin-top:14px">Pro Person ist maximal eine Meldung alle 2 Minuten möglich – so bleibt die Auswertung sauber.</p>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/footer.php'; ?>
