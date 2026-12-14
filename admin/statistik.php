<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Statistiken';
$base = '../';
$u = require_admin();

$gFilter = in_array($_GET['g'] ?? '', ['W', 'M', 'D'], true) ? $_GET['g'] : '';
$aFilter = in_array($_GET['a'] ?? '', ['14-17', '18-20', '21-25', '26-99'], true) ? $_GET['a'] : '';

$altersgruppen = ['14-17' => [14, 17], '18-20' => [18, 20], '21-25' => [21, 25], '26-99' => [26, 99]];

$where = [];
$args = [];
if ($gFilter !== '') {
    $where[] = 'u.geschlecht = ?';
    $args[] = $gFilter;
}
if ($aFilter !== '') {
    [$amin, $amax] = $altersgruppen[$aFilter];
    $where[] = "CAST((julianday('now') - julianday(u.geburtsdatum)) / 365.25 AS INTEGER) BETWEEN ? AND ?";
    $args[] = $amin;
    $args[] = $amax;
}
$whereSql = $where ? (' AND ' . implode(' AND ', $where)) : '';

$altersSql = "CAST((julianday('now') - julianday(u.geburtsdatum)) / 365.25 AS INTEGER)";

$aktionen = db()->query('SELECT * FROM aktionen ORDER BY id ASC')->fetchAll();

function statistik_fuer_aktion(array $aktion, string $whereSql, array $args, string $altersSql): array
{
    $out = ['teilnahmen' => 0, 'gewonnen' => 0, 'verloren' => 0, 'ausgezahlt' => 0.0, 'verfallen' => 0.0, 'w' => 0, 'm' => 0, 'd' => 0];
    $base = 'FROM spiel_teilnahmen t JOIN users u ON u.id = t.user_id WHERE t.aktion_id = ?' . $whereSql;

    $st = db()->prepare("SELECT COUNT(*) AS c FROM spiel_teilnahmen t JOIN users u ON u.id = t.user_id WHERE t.aktion_id = ?" . $whereSql);
    $st->execute([...[$aktion['id']], ...$args]);
    $out['teilnahmen'] = (int)$st->fetch()['c'];

    $st = db()->prepare("SELECT status, COUNT(*) AS c FROM spiel_teilnahmen t JOIN users u ON u.id = t.user_id WHERE t.aktion_id = ?" . $whereSql . " GROUP BY status");
    $st->execute([...[$aktion['id']], ...$args]);
    foreach ($st->fetchAll() as $row) {
        if ($row['status'] === 'gewonnen') $out['gewonnen'] = (int)$row['c'];
        if ($row['status'] === 'verloren') $out['verloren'] = (int)$row['c'];
    }

    $st = db()->prepare("SELECT g.art, g.status, SUM(g.betrag) AS s, COUNT(*) AS c
        FROM gewinne g JOIN users u ON u.id = g.user_id
        WHERE g.aktion_id = ?" . $whereSql . " GROUP BY g.art, g.status");
    $st->execute([...[$aktion['id']], ...$args]);
    foreach ($st->fetchAll() as $row) {
        if ($row['art'] === 'guthaben' && in_array($row['status'], ['offen', 'eingeloest'], true)) $out['ausgezahlt'] += (float)$row['s'];
        if ($row['status'] === 'verfallen') $out['verfallen'] += (float)$row['s'];
    }

    $st = db()->prepare("SELECT u.geschlecht, COUNT(*) AS c FROM spiel_teilnahmen t JOIN users u ON u.id = t.user_id WHERE t.aktion_id = ?" . $whereSql . " GROUP BY u.geschlecht");
    $st->execute([...[$aktion['id']], ...$args]);
    foreach ($st->fetchAll() as $row) {
        if ($row['geschlecht'] === 'W') $out['w'] = (int)$row['c'];
        if ($row['geschlecht'] === 'M') $out['m'] = (int)$row['c'];
        if ($row['geschlecht'] === 'D') $out['d'] = (int)$row['c'];
    }
    return $out;
}

$gesammt = ['teilnahmen' => 0, 'gewonnen' => 0, 'verloren' => 0, 'ausgezahlt' => 0.0, 'verfallen' => 0.0];
$statistiken = [];
foreach ($aktionen as $aktion) {
    $s = statistik_fuer_aktion($aktion, $whereSql, $args, $altersSql);
    $statistiken[] = ['aktion' => $aktion, 's' => $s];
    foreach (['teilnahmen', 'gewonnen', 'verloren', 'ausgezahlt', 'verfallen'] as $k) $gesammt[$k] += $s[$k];
}

$geschlecht = [];
$st = db()->prepare("SELECT u.geschlecht, COUNT(*) AS c FROM spiel_teilnahmen t JOIN users u ON u.id = t.user_id WHERE 1=1" . $whereSql . " GROUP BY u.geschlecht");
$st->execute($args);
foreach ($st->fetchAll() as $row) $geschlecht[$row['geschlecht']] = (int)$row['c'];

$gruppen = [];
$st = db()->prepare("SELECT
    SUM(CASE WHEN $altersSql BETWEEN 14 AND 17 THEN 1 ELSE 0 END) AS g1,
    SUM(CASE WHEN $altersSql BETWEEN 18 AND 20 THEN 1 ELSE 0 END) AS g2,
    SUM(CASE WHEN $altersSql BETWEEN 21 AND 25 THEN 1 ELSE 0 END) AS g3,
    SUM(CASE WHEN $altersSql >= 26 THEN 1 ELSE 0 END) AS g4
    FROM spiel_teilnahmen t JOIN users u ON u.id = t.user_id WHERE 1=1" . $whereSql);
$st->execute($args);
$r = $st->fetch();
$gruppen = ['14–17' => (int)($r['g1'] ?? 0), '18–20' => (int)($r['g2'] ?? 0), '21–25' => (int)($r['g3'] ?? 0), '26+' => (int)($r['g4'] ?? 0)];

$chartsRunden = (int)db()->query("SELECT COUNT(*) AS c FROM charts_runden")->fetch()['c'];
$chartsVotes = (int)db()->query("SELECT COUNT(*) AS c FROM charts_votes")->fetch()['c'];
$chartsGewinner = (int)db()->query("SELECT COUNT(DISTINCT user_id) AS c FROM charts_votes v JOIN charts_runden r ON r.gewinner_song_id = v.song_id AND v.runde_id = r.id WHERE r.status = 'beendet'")->fetch()['c'];

$boerseTop = db()->query("SELECT d.name, COUNT(k.id) AS kaeufe, COALESCE(SUM(k.preis), 0) AS umsatz
    FROM boerse_drinks d LEFT JOIN boerse_kaeufe k ON k.drink_id = d.id
    GROUP BY d.id ORDER BY kaeufe DESC")->fetchAll();

include __DIR__ . '/../header.php';
?>

<h1>📊 Statistiken</h1>
<p class="muted">Auswertung aller Spiele & Aktionen – anonym, ohne Namen.</p>

<div class="card">
    <form method="get" class="form-row">
        <label>Geschlecht
            <select name="g">
                <option value="">Alle</option>
                <option value="W" <?= $gFilter === 'W' ? 'selected' : '' ?>>Weiblich</option>
                <option value="M" <?= $gFilter === 'M' ? 'selected' : '' ?>>Männlich</option>
                <option value="D" <?= $gFilter === 'D' ? 'selected' : '' ?>>Divers</option>
            </select>
        </label>
        <label>Altersgruppe
            <select name="a">
                <option value="">Alle</option>
                <?php foreach (array_keys($altersgruppen) as $k): ?>
                    <option value="<?= $k ?>" <?= $aFilter === $k ? 'selected' : '' ?>><?= str_replace('-', '–', $k) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="btn" type="submit">Filtern</button>
        <?php if ($gFilter || $aFilter): ?><a class="btn ghost" href="statistik.php">Zurücksetzen</a><?php endif; ?>
    </form>
</div>

<div class="card">
    <h2>🏆 Aktionen & Spiele</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Aktion</th><th>Typ</th><th>Teilnahmen</th><th>Gewonnen</th><th>Verloren</th><th>Ausgezahlt</th><th>Verfallen</th><th>W / M / D</th></tr>
            <?php if (!$statistiken): ?>
                <tr><td colspan="8" class="muted">Noch keine Aktionen angelegt.</td></tr>
            <?php endif; ?>
            <?php foreach ($statistiken as $row): $s = $row['s']; ?>
                <tr>
                    <td><?= h($row['aktion']['titel']) ?></td>
                    <td class="muted"><?= h($row['aktion']['typ']) ?></td>
                    <td><?= (int)$s['teilnahmen'] ?></td>
                    <td><?= (int)$s['gewonnen'] ?></td>
                    <td><?= (int)$s['verloren'] ?></td>
                    <td><?= money((float)$s['ausgezahlt']) ?></td>
                    <td><?= money((float)$s['verfallen']) ?></td>
                    <td class="muted"><?= (int)$s['w'] ?> / <?= (int)$s['m'] ?> / <?= (int)$s['d'] ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($statistiken): ?>
                <tr>
                    <td><strong>Gesamt</strong></td><td></td>
                    <td><strong><?= (int)$gesammt['teilnahmen'] ?></strong></td>
                    <td><strong><?= (int)$gesammt['gewonnen'] ?></strong></td>
                    <td><strong><?= (int)$gesammt['verloren'] ?></strong></td>
                    <td><strong><?= money((float)$gesammt['ausgezahlt']) ?></strong></td>
                    <td><strong><?= money((float)$gesammt['verfallen']) ?></strong></td>
                    <td></td>
                </tr>
            <?php endif; ?>
        </table>
    </div>
</div>

<div class="grid">
    <div class="card">
        <h2>Geschlecht (Teilnahmen)</h2>
        <p>♀ Weiblich: <strong><?= (int)($geschlecht['W'] ?? 0) ?></strong></p>
        <p>♂ Männlich: <strong><?= (int)($geschlecht['M'] ?? 0) ?></strong></p>
        <p>⚪ Divers: <strong><?= (int)($geschlecht['D'] ?? 0) ?></strong></p>
    </div>
    <div class="card">
        <h2>Altersgruppen (Teilnahmen)</h2>
        <?php foreach ($gruppen as $label => $anzahl): ?>
            <p><?= h($label) ?>: <strong><?= $anzahl ?></strong></p>
        <?php endforeach; ?>
    </div>
</div>

<div class="grid">
    <div class="card">
        <h2>🎵 DJ-Chart-Game</h2>
        <p>Runden: <strong><?= $chartsRunden ?></strong></p>
        <p>Abgegebene Tipps: <strong><?= $chartsVotes ?></strong></p>
        <p>Gewinner-Tipps: <strong><?= $chartsGewinner ?></strong></p>
    </div>
    <div class="card">
        <h2>📈 Börsencrash</h2>
        <div class="table-wrap">
            <table class="list">
                <tr><th>Getränk</th><th>Käufe</th><th>Umsatz</th></tr>
                <?php foreach ($boerseTop as $b): ?>
                    <tr><td><?= h($b['name']) ?></td><td><?= (int)$b['kaeufe'] ?></td><td><?= money((float)$b['umsatz']) ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$boerseTop): ?><tr><td colspan="3" class="muted">Noch keine Getränke angelegt.</td></tr><?php endif; ?>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
