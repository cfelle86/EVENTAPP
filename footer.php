<?php
$base = $base ?? '';
$uVerfall = current_user();
if ($uVerfall) {
    gewinne_settle((int)$uVerfall['id']);
    $verfallListe = [];
    foreach (gewinne_offen((int)$uVerfall['id']) as $g) {
        $verfallListe[] = [
            'id' => (int)$g['id'],
            'art' => $g['art'],
            'betrag' => (float)$g['betrag'],
            'verfaellt' => $g['verfaellt_am'],
            'erstellt' => $g['created_at'],
        ];
    }
}
?>
<nav class="bottomnav">
    <?php
    $uNav = current_user();
    $badge = $uNav ? unread_notification_count((int)$uNav['id']) : 0;
    foreach ($navItems ?? [] as $key => $item): ?>
        <a class="navbtn <?= $activePage === $key ? 'active' : '' ?>" href="<?= $base . $item[0] ?>">
            <?= $item[1] ?>
            <?php if ($key === 'index' && $badge > 0): ?>
                <span class="badge"><?= $badge ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>
<?php if (!empty($uVerfall) && !empty($verfallListe)): ?>
<script>window.MFR_GEWINNE=<?= json_encode(array_values($verfallListe)) ?>;window.MFR_JETZT=<?= json_encode(date('Y-m-d H:i:s')) ?>;window.MFR_BASE=<?= json_encode($base) ?>;</script>
<script src="<?= $base ?>verfall.js?v=<?= filemtime(__DIR__ . '/verfall.js') ?>"></script>
<?php endif; ?>
</body>
</html>
