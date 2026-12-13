<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Transaktionen';
$base = '../';
$u = require_admin();

$st = db()->query('SELECT t.*, u.username, u.vorname FROM transactions t JOIN users u ON u.id = t.user_id ORDER BY t.id DESC LIMIT 200');

include __DIR__ . '/../header.php';
?>

<h1>📒 Transaktionen</h1>

<div class="card">
    <div class="table-wrap">
        <table class="list">
            <tr><th>Datum</th><th>Nutzer</th><th>Typ</th><th>Betrag</th><th>Info</th></tr>
            <?php foreach ($st->fetchAll() as $t): ?>
                <tr>
                    <td><?= h(substr((string)$t['created_at'], 0, 16)) ?></td>
                    <td><?= h($t['username']) ?> (<?= h($t['vorname']) ?>)</td>
                    <td><span class="chip"><?= h($t['typ']) ?></span></td>
                    <td style="color:<?= (float)$t['betrag'] >= 0 ? 'var(--ok)' : 'var(--error)' ?>"><?= money((float)$t['betrag']) ?></td>
                    <td class="muted"><?= h($t['info']) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
