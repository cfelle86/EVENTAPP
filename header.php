<?php
require_once __DIR__ . '/lib.php';

$base = $base ?? '';
$u = current_user();
$unread = 0;
if ($u) {
    $unread = unread_notification_count((int)$u['id']);
}
$flash = take_flash();
$activePage = $activePage ?? '';
$navItems = [
    'index' => ['index.php', '🏠 Start'],
    'radar' => ['radar.php', '🗺️ Mitfahr-Radar'],
    'qr' => ['qr.php', '💳 Bezahlen'],
    'guthaben' => ['guthaben.php', '💰 Guthaben'],
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(APP_NAME) ?><?= isset($pageTitle) ? ' – ' . h($pageTitle) : '' ?></title>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="<?= $base ?>style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
</head>
<body>
<header class="topbar">
    <a class="logo" href="<?= $base ?>index.php">🎉 <?= h(APP_NAME) ?></a>
    <div class="loginbox">
        <?php if ($u): ?>
            <span class="whoami" title="<?= h($u['username']) ?>"><?= h(gender_age($u)) ?> · <?= h($u['vorname']) ?> · <strong><?= money((float)$u['guthaben']) ?></strong></span>
            <?php if ((int)$u['is_admin']): ?>
                <a class="btn small ghost" href="<?= $base ?>admin/index.php">⚙️ Admin</a>
            <?php endif; ?>
            <a class="btn small ghost" href="<?= $base ?>logout.php">Logout</a>
        <?php else: ?>
            <form method="post" action="<?= $base ?>login.php" class="inline-login">
                <input type="text" name="username" placeholder="Benutzername" required>
                <input type="password" name="passwort" placeholder="Passwort" required>
                <button class="btn small" type="submit">Login</button>
            </form>
        <?php endif; ?>
    </div>
</header>
<?php if ($flash): ?>
    <div class="flash <?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div>
<?php endif; ?>
<main class="page">
