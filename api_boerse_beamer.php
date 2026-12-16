<?php
require_once __DIR__ . '/lib.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

if (!isset($_SESSION)) session_start();

function beamer_json(array $data): void
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

boerse_tick();

$drinks = db()->query('SELECT * FROM boerse_drinks WHERE aktiv = 1 ORDER BY name ASC')->fetchAll();
$S = boerse_settings();
$D = boerse_beamer_design();

$liste = [];
foreach ($drinks as $d) {
    $hist = boerse_history((int)$d['id'], 120);
    $punkte = [];
    foreach ($hist as $row) {
        $ts = strtotime((string)$row['created_at']);
        if ($ts === false) continue;
        $punkte[] = ['t' => $ts, 'k' => (float)$row['kurs'], 'e' => $row['ereignis']];
    }
    $kurs = (float)$d['kurs'];
    if (!$punkte || end($punkte)['k'] !== $kurs) {
        $punkte[] = ['t' => time(), 'k' => $kurs, 'e' => null];
    }
    $vorher = count($punkte) >= 2 ? $punkte[count($punkte) - 2]['k'] : (float)$d['basispreis'];
    $liste[] = [
        'id' => (int)$d['id'],
        'name' => $d['name'],
        'kurs' => $kurs,
        'basis' => (float)$d['basispreis'],
        'min' => (float)$d['min_preis'],
        'diff' => round($kurs - $vorher, 2),
        'ereignis' => $punkte ? $punkte[count($punkte) - 1]['e'] : null,
        'ueberhitzt' => $kurs > (float)$d['basispreis'] * (float)$S['crash_schwelle'],
        'punkte' => $punkte,
    ];
}

beamer_json(['ok' => true, 'drinks' => $liste, 'design' => $D, 'crash_schwelle' => (float)$S['crash_schwelle']]);
