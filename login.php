<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Login';
$activePage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $passwort = $_POST['passwort'] ?? '';
    $st = db()->prepare('SELECT * FROM users WHERE username = ?');
    $st->execute([$username]);
    $user = $st->fetch();
    if ($user && $user['passwort_hash'] !== null && password_verify($passwort, $user['passwort_hash'])) {
        $_SESSION['user_id'] = (int)$user['id'];
        session_regenerate_id(true);
        set_flash('Willkommen zurück, ' . $user['vorname'] . '!');
        header('Location: index.php');
        exit;
    }
    set_flash('Login fehlgeschlagen. Benutzername oder Passwort falsch.', 'error');
}

if (DEMO_MODE && isset($_GET['switch'])) {
    $st = db()->prepare('SELECT * FROM users WHERE id = ? AND is_test = 1');
    $st->execute([(int)$_GET['switch']]);
    $user = $st->fetch();
    if ($user) {
        $_SESSION['user_id'] = (int)$user['id'];
        session_regenerate_id(true);
        set_flash('Demo-Login als ' . $user['vorname'] . ' (' . $user['username'] . ').');
        header('Location: index.php');
        exit;
    }
}

if (DEMO_MODE && isset($_GET['admin'])) {
    $st = db()->prepare('SELECT * FROM users WHERE is_admin = 1 LIMIT 1');
    $st->execute();
    $user = $st->fetch();
    if ($user) {
        $_SESSION['user_id'] = (int)$user['id'];
        session_regenerate_id(true);
        set_flash('Demo-Login als Admin.');
        header('Location: admin/index.php');
        exit;
    }
}

$testUsers = [];
if (DEMO_MODE) {
    $testUsers = db()->query('SELECT * FROM users WHERE is_test = 1 ORDER BY id')->fetchAll();
}

include __DIR__ . '/header.php';
?>

<div class="card" style="max-width:520px;margin:0 auto">
    <h2>Login</h2>
    <form method="post" action="login.php">
        <label class="fld" for="username">Benutzername</label>
        <input type="text" id="username" name="username" required autofocus>
        <div style="height:12px"></div>
        <label class="fld" for="passwort">Passwort</label>
        <input type="password" id="passwort" name="passwort" required>
        <div style="height:16px"></div>
        <button class="btn" type="submit" style="width:100%">Einloggen</button>
    </form>
    <p class="muted" style="margin-top:12px">Noch kein Konto? <a href="register.php">Jetzt registrieren</a></p>
</div>

<?php if (DEMO_MODE && $testUsers): ?>
    <div class="card" style="max-width:760px;margin:24px auto 0">
        <h2>🧪 Demo: Testkonten (ohne Passwort)</h2>
        <p class="muted">Zum Hin- und Herswitchen einfach anklicken. Jeder Testnutzer hat Startguthaben.</p>
        <div class="testgrid">
            <?php foreach ($testUsers as $t): ?>
                <a class="testuser" href="login.php?switch=<?= (int)$t['id'] ?>">
                    <div class="name"><?= h(gender_age($t)) ?> <?= h($t['vorname']) ?> <?= h($t['nachname']) ?></div>
                    <div class="meta"><?= h($t['username']) ?> · <?= money((float)$t['guthaben']) ?> · <?= h($t['ort']) ?></div>
                </a>
            <?php endforeach; ?>
            <a class="testuser" href="login.php?admin=1" style="border-color:var(--accent2)">
                <div class="name">⚙️ Admin</div>
                <div class="meta">Backend: Gästekartei, Events, Standort</div>
            </a>
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
