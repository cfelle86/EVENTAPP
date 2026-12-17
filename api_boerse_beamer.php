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

$fenster = in_array((int)$D['zeitfenster'], [15, 30, 45, 60], true) ? (int)$D['zeitfenster'] : 30;
$jetzt = time();
$minStart = intdiv($jetzt, 60) * 60;
$winMinStart = $minStart - ($fenster - 1) * 60;

$liste = [];
foreach ($drinks as $d) {
    $st = db()->prepare('SELECT kurs, anim, ereignis, created_at FROM boerse_kurse WHERE drink_id = ? ORDER BY id DESC LIMIT 400');
    $st->execute([(int)$d['id']]);
    $rows = array_reverse($st->fetchAll());

    $punkte = [];
    foreach ($rows as $row) {
        $ts = strtotime((string)$row['created_at']);
        if ($ts === false) continue;
        $punkte[] = [
            't' => $ts,
            'a' => $row['anim'] === null ? (float)$row['kurs'] : (float)$row['anim'],
            'e' => $row['ereignis'],
        ];
    }

    $anker = (float)$d['kurs'];
    $anim = $d['anim_kurs'] === null ? $anker : (float)$d['anim_kurs'];

    $prevAnker = (float)$d['basispreis'];
    for ($i = count($rows) - 1; $i >= 0; $i--) {
        if (abs((float)$rows[$i]['kurs'] - $anker) >= 0.005) {
            $prevAnker = (float)$rows[$i]['kurs'];
            break;
        }
    }

    $startKurs = null;
    foreach ($punkte as $p) {
        if ($p['t'] <= $winMinStart) $startKurs = $p['a'];
    }
    if ($startKurs === null) {
        foreach ($punkte as $p) {
            $startKurs = $p['a'];
            break;
        }
    }
    if ($startKurs === null) $startKurs = $anim;

    $kerzen = [];
    $carry = $startKurs;
    for ($m = $winMinStart; $m <= $minStart; $m += 60) {
        $inMin = [];
        $ev = null;
        foreach ($punkte as $p) {
            if ($p['t'] >= $m && $p['t'] < $m + 60) {
                $inMin[] = $p['a'];
                if ($p['e'] !== null) $ev = $p['e'];
            }
        }
        if ($m === $minStart) {
            if ($inMin) {
                $o = $inMin[0];
                $c = end($inMin);
            } else {
                $o = $carry;
                $c = $anim;
            }
        } elseif ($inMin) {
            $o = $inMin[0];
            $c = end($inMin);
        } else {
            $o = $carry;
            $c = $carry;
        }
        $vals = $inMin ?: [$o, $c];
        $h = max($o, $c, max($vals));
        $l = min($o, $c, min($vals));
        $kerzen[] = ['t' => $m, 'o' => round((float)$o, 2), 'h' => round((float)$h, 2), 'l' => round((float)$l, 2), 'c' => round((float)$c, 2), 'e' => $ev];
        $carry = (float)$c;
    }

    $lastEv = null;
    for ($i = count($punkte) - 1; $i >= 0; $i--) {
        if ($punkte[$i]['e'] !== null) {
            $lastEv = $punkte[$i]['e'];
            break;
        }
    }

    $crashAktiv = false;
    for ($i = count($punkte) - 1; $i >= 0; $i--) {
        $e = $punkte[$i]['e'];
        if ($e === null) continue;
        if ($e === 'ERHOLUNG') break;
        if ($e === 'CRASH') {
            $crashAktiv = ($jetzt - $punkte[$i]['t']) <= 120;
            break;
        }
    }

    $liste[] = [
        'id' => (int)$d['id'],
        'name' => $d['name'],
        'kurs' => round($anker, 2),
        'anim' => round($anim, 2),
        'basis' => (float)$d['basispreis'],
        'min' => (float)$d['min_preis'],
        'diff' => round($anker - $prevAnker, 2),
        'ereignis' => $lastEv,
        'crash_aktiv' => $crashAktiv,
        'ueberhitzt' => $anker > (float)$d['basispreis'] * (float)$S['crash_schwelle'],
        'start_kurs' => round((float)$startKurs, 2),
        'kerzen' => $kerzen,
    ];
}

beamer_json([
    'ok' => true,
    'drinks' => $liste,
    'design' => $D,
    'fenster' => $fenster,
    'min_start' => $minStart,
    'crash_schwelle' => (float)$S['crash_schwelle'],
]);
