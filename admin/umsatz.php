<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Umsatz-Analyse';
$base = '../';
$u = require_admin();

$zeitraum = $_GET['zeitraum'] ?? '7';
$von = trim($_GET['von'] ?? '');
$bis = trim($_GET['bis'] ?? '');

$wo = '';
$params = [];
if ($zeitraum === 'custom' && $von !== '') {
    $wo = ' AND datum >= ?';
    $params[] = $von . ($bis !== '' ? ' 00:00:00' : '');
    if ($bis !== '') {
        $wo = ' AND datum >= ? AND datum <= ?';
        $params[] = $von . ' 00:00:00';
        $params[] = $bis . ' 23:59:59';
    }
} elseif (in_array($zeitraum, ['1', '7', '30'], true)) {
    $wo = ' AND datum >= ?';
    $params[] = date('Y-m-d H:i:s', time() - (int)$zeitraum * 86400);
}

$bar = [];
$st = db()->prepare('SELECT bp.name AS name, SUM(bp.menge) AS anz, SUM(bp.preis * bp.menge) AS umsatz, MIN(bp.preis) AS pmin, MAX(bp.preis) AS pmax
    FROM bestellung_positionen bp JOIN bestellungen b ON b.id = bp.bestellung_id
    WHERE 1=1' . $wo . ' GROUP BY bp.name ORDER BY umsatz DESC');
$st->execute($params);
foreach ($st->fetchAll() as $r) {
    $bar[mb_strtolower(trim($r['name']))] = $r;
}

$bo = [];
$st = db()->prepare('SELECT d.name AS name, COUNT(*) AS anz, SUM(k.preis) AS umsatz, MIN(k.preis) AS pmin, MAX(k.preis) AS pmax
    FROM boerse_kaeufe k JOIN boerse_drinks d ON d.id = k.drink_id
    WHERE 1=1' . $wo . ' GROUP BY d.name ORDER BY umsatz DESC');
$st->execute($params);
foreach ($st->fetchAll() as $r) {
    $bo[mb_strtolower(trim($r['name']))] = $r;
}

$namen = array_unique(array_merge(array_keys($bar), array_keys($bo)));
$zeilen = [];
foreach ($namen as $n) {
    $b = $bar[$n] ?? null;
    $o = $bo[$n] ?? null;
    $zeilen[] = [
        'name' => $b['name'] ?? $o['name'],
        'bar_anz' => $b ? (int)$b['anz'] : 0,
        'bar_umsatz' => $b ? (float)$b['umsatz'] : 0.0,
        'bo_anz' => $o ? (int)$o['anz'] : 0,
        'bo_umsatz' => $o ? (float)$o['umsatz'] : 0.0,
        'pmin' => min((float)($b['pmin'] ?? 99), (float)($o['pmin'] ?? 99)),
        'pmax' => max((float)($b['pmax'] ?? 0), (float)($o['pmax'] ?? 0)),
    ];
}
usort($zeilen, function ($a, $b2) {
    return ($b2['bar_umsatz'] + $b2['bo_umsatz']) <=> ($a['bar_umsatz'] + $a['bo_umsatz']);
});

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="umsatz-analyse.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Getränk', 'Bar-Anzahl', 'Bar-Umsatz', 'Börsen-Anzahl', 'Börsen-Umsatz', 'Gesamt-Umsatz', 'Min-Preis', 'Max-Preis'], ';');
    foreach ($zeilen as $z) {
        fputcsv($out, [
            $z['name'], $z['bar_anz'], number_format($z['bar_umsatz'], 2, ',', ''),
            $z['bo_anz'], number_format($z['bo_umsatz'], 2, ',', ''),
            number_format($z['bar_umsatz'] + $z['bo_umsatz'], 2, ',', ''),
            number_format($z['pmin'], 2, ',', ''), number_format($z['pmax'], 2, ',', ''),
        ], ';');
    }
    fclose($out);
    exit;
}

$stunden = [];
$st = db()->prepare("SELECT substr(k.created_at, 11, 2) AS h, COUNT(*) AS anz, SUM(k.preis) AS umsatz FROM boerse_kaeufe k WHERE 1=1" . str_replace('datum', 'k.created_at', $wo) . " GROUP BY h ORDER BY h");
$st->execute($params);
$stundenBoerse = [];
foreach ($st->fetchAll() as $r) $stundenBoerse[$r['h']] = $r;

$st = db()->prepare("SELECT substr(b.erstellt_am, 11, 2) AS h, SUM(bp.menge) AS anz, SUM(bp.preis * bp.menge) AS umsatz
    FROM bestellung_positionen bp JOIN bestellungen b ON b.id = bp.bestellung_id WHERE 1=1" . str_replace('datum', 'b.erstellt_am', $wo) . " GROUP BY h ORDER BY h");
$st->execute($params);
$stundenBar = [];
foreach ($st->fetchAll() as $r) $stundenBar[$r['h']] = $r;

$altersgruppen = ['unter 21' => [0, 20], '21-25' => [21, 25], '26-30' => [26, 30], '31-40' => [31, 40], 'über 40' => [41, 200]];
$freikarten = [];
$st = db()->prepare("SELECT tt.name AS typ, u.geschlecht AS geschlecht, u.geburtsdatum AS gb, t.checkin_am AS checkin
    FROM tickets t JOIN ticket_typen tt ON tt.id = t.typ_id JOIN users u ON u.id = t.user_id
    WHERE t.checkin_am IS NOT NULL AND t.preis_bezahlt = 0 AND 1=1" . str_replace('datum', 't.checkin_am', $wo));
$st->execute($params);
$checkinsAlle = $st->fetchAll();

$nachTyp = [];
$nachGeschlecht = ['m' => 0, 'w' => 0, 'D' => 0];
$nachAlter = array_fill_keys(array_keys($altersgruppen), 0);
$nachStunde = [];
foreach ($checkinsAlle as $c) {
    $typ = $c['typ'];
    $nachTyp[$typ] = ($nachTyp[$typ] ?? 0) + 1;
    $g = $c['geschlecht'];
    if (isset($nachGeschlecht[$g])) $nachGeschlecht[$g]++;
    $alter = $c['gb'] ? (int)age($c['gb']) : 0;
    foreach ($altersgruppen as $label => $spanne) {
        if ($alter >= $spanne[0] && $alter <= $spanne[1]) { $nachAlter[$label]++; break; }
    }
    $h = $c['checkin'] ? substr((string)$c['checkin'], 11, 2) : '--';
    $nachStunde[$h] = ($nachStunde[$h] ?? 0) + 1;
}

include __DIR__ . '/../header.php';
?>

<h1>📊 Umsatz-Analyse</h1>

<form method="get" class="form-row">
    <label>Zeitraum <select name="zeitraum" onchange="this.form.submit()">
        <option value="1"<?= $zeitraum === '1' ? ' selected' : '' ?>>Heute (24 h)</option>
        <option value="7"<?= $zeitraum === '7' ? ' selected' : '' ?>>Letzte 7 Tage</option>
        <option value="30"<?= $zeitraum === '30' ? ' selected' : '' ?>>Letzte 30 Tage</option>
        <option value="custom"<?= $zeitraum === 'custom' ? ' selected' : '' ?>>Custom</option>
    </select></label>
    <?php if ($zeitraum === 'custom'): ?>
        <label>Von <input type="date" name="von" value="<?= h($von) ?>"></label>
        <label>Bis <input type="date" name="bis" value="<?= h($bis) ?>"></label>
        <button class="btn" type="submit">Anwenden</button>
    <?php endif; ?>
    <a class="btn ghost" href="?<?= http_build_query(array_merge($_GET, ['csv' => '1']))">⬇ CSV-Export</a>
</form>

<div class="card">
    <h2>💰 Getränke-Umsätze (Bar + Börse)</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Getränk</th><th>Bar</th><th>Bar-Umsatz</th><th>Börse</th><th>Börsen-Umsatz</th><th>Gesamt</th><th>Preisspanne</th></tr>
            <?php $sumBar = $sumBo = 0; foreach ($zeilen as $z): $sumBar += $z['bar_umsatz']; $sumBo += $z['bo_umsatz']; ?>
            <tr>
                <td><strong><?= h($z['name']) ?></strong></td>
                <td><?= $z['bar_anz'] ?>×</td>
                <td><?= money($z['bar_umsatz']) ?></td>
                <td><?= $z['bo_anz'] ?>×</td>
                <td><?= money($z['bo_umsatz']) ?></td>
                <td><strong><?= money($z['bar_umsatz'] + $z['bo_umsatz']) ?></strong></td>
                <td class="muted"><?= $z['pmin'] < 99 ? money($z['pmin']) . ' – ' . money($z['pmax']) : '–' ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$zeilen): ?><tr><td colspan="7" class="muted">Keine Verkäufe im Zeitraum.</td></tr><?php endif; ?>
            <?php if ($zeilen): ?>
            <tr>
                <td><strong>Summe</strong></td><td></td><td><strong><?= money($sumBar) ?></strong></td><td></td>
                <td><strong><?= money($sumBo) ?></strong></td><td><strong><?= money($sumBar + $sumBo) ?></strong></td><td></td>
            </tr>
            <?php endif; ?>
        </table>
    </div>
</div>

<div class="card">
    <h2>🕐 Umsatz nach Uhrzeit</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Stunde</th><th>Bar-Umsatz</th><th>Börsen-Umsatz</th></tr>
            <?php
            $alleStunden = array_unique(array_merge(array_keys($stundenBar), array_keys($stundenBoerse)));
            sort($alleStunden);
            foreach ($alleStunden as $h): ?>
            <tr>
                <td><?= h($h) ?>:00</td>
                <td><?= money((float)($stundenBar[$h]['umsatz'] ?? 0)) ?> (<?= (int)($stundenBar[$h]['anz'] ?? 0) ?>×)</td>
                <td><?= money((float)($stundenBoerse[$h]['umsatz'] ?? 0)) ?> (<?= (int)($stundenBoerse[$h]['anz'] ?? 0) ?>×)</td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$alleStunden): ?><tr><td colspan="3" class="muted">Keine Daten im Zeitraum.</td></tr><?php endif; ?>
        </table>
    </div>
</div>

<div class="card">
    <h2>🎟 Check-in-Analyse (Freikarten)</h2>
    <p class="muted"><?= count($checkinsAlle) ?> Freikarten-Check-ins im Zeitraum.</p>
    <div class="form-row">
        <div style="flex:1">
            <h3>Nach Kartenart</h3>
            <table class="list">
                <?php arsort($nachTyp); foreach ($nachTyp as $typ => $c): ?>
                <tr><td><?= h($typ) ?></td><td><?= $c ?>×</td></tr>
                <?php endforeach; ?>
                <?php if (!$nachTyp): ?><tr><td class="muted">Keine Freikarten-Check-ins.</td></tr><?php endif; ?>
            </table>
        </div>
        <div style="flex:1">
            <h3>Nach Geschlecht</h3>
            <table class="list">
                <tr><td>männlich</td><td><?= $nachGeschlecht['m'] ?></td></tr>
                <tr><td>weiblich</td><td><?= $nachGeschlecht['w'] ?></td></tr>
                <tr><td>divers</td><td><?= $nachGeschlecht['D'] ?></td></tr>
            </table>
            <h3 style="margin-top:12px">Nach Altersgruppe</h3>
            <table class="list">
                <?php foreach ($nachAlter as $label => $c): ?>
                <tr><td><?= h($label) ?></td><td><?= $c ?>×</td></tr>
                <?php endforeach; ?>
            </table>
        </div>
        <div style="flex:1">
            <h3>Nach Uhrzeit (Ankunft)</h3>
            <table class="list">
                <?php ksort($nachStunde); foreach ($nachStunde as $h => $c): ?>
                <tr><td><?= h($h) ?>:00–<?= h($h) ?>:59</td><td><?= $c ?>×</td></tr>
                <?php endforeach; ?>
                <?php if (!$nachStunde): ?><tr><td class="muted">Keine Daten.</td></tr><?php endif; ?>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <h2>⚡ Umfrage-Trends</h2>
    <?php
    $fragen = db()->query('SELECT * FROM umfrage_fragen ORDER BY id ASC')->fetchAll();
    if (!$fragen): ?>
        <p class="muted">Noch keine Fragen angelegt – <a href="umfragen.php">hier Umfragen verwalten</a>.</p>
    <?php endif; ?>
    <?php foreach ($fragen as $f):
        $st = db()->prepare('SELECT antwort, COUNT(*) AS c FROM umfrage_antworten WHERE frage_id = ? GROUP BY antwort ORDER BY c DESC LIMIT 10');
        $st->execute([(int)$f['id']]);
        $top = $st->fetchAll();
        if (!$top) continue;
        $stG = db()->prepare('SELECT COUNT(*) AS c FROM umfrage_antworten WHERE frage_id = ?');
        $stG->execute([(int)$f['id']]);
        $gesamt = (int)$stG->fetch()['c'];
    ?>
        <h3 style="margin:14px 0 4px"><?= h($f['frage']) ?> <span class="muted">(<?= $gesamt ?>)</span></h3>
        <div class="table-wrap">
            <table class="list">
                <?php foreach ($top as $t): ?>
                <tr>
                    <td style="width:60%"><?= h($t['antwort']) ?></td>
                    <td><?= (int)$t['c'] ?>× (<?= $gesamt ? round((int)$t['c'] / $gesamt * 100) : 0 ?> %)</td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endforeach; ?>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
