<?php $base = $base ?? ''; ?>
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
</body>
</html>
