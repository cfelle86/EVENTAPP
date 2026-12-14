<?php
require_once __DIR__ . '/lib.php';

header('Content-Type: application/json');
if (!isset($_SESSION)) session_start();

function json_out(array $data): void
{
    echo json_encode($data);
    exit;
}

$u = current_user();
if (!$u) json_out(['ok' => false, 'error' => 'Nicht eingeloggt.']);
if (sperre_aktiv($u)) json_out(['ok' => false, 'error' => 'Dein Konto ist gesperrt.']);
$uid = (int)$u['id'];

$action = $_POST['action'] ?? '';

if ($action === 'kurse') {
    boerse_tick();
    $drinks = db()->query('SELECT * FROM boerse_drinks WHERE aktiv = 1 ORDER BY name ASC')->fetchAll();
    $liste = [];
    foreach ($drinks as $d) {
        $hist = boerse_history((int)$d['id'], 30);
        $vorher = count($hist) >= 2 ? (float)$hist[count($hist) - 2]['kurs'] : (float)$d['basispreis'];
        $diff = count($hist) >= 2 ? (float)$d['kurs'] - $vorher : 0.0;
        $liste[] = [
            'id' => (int)$d['id'],
            'name' => $d['name'],
            'kurs' => (float)$d['kurs'],
            'basis' => (float)$d['basispreis'],
            'min' => (float)$d['min_preis'],
            'diff' => round($diff, 2),
            'ereignis' => $hist ? $hist[count($hist) - 1]['ereignis'] : null,
            'history' => array_map(fn($row) => (float)$row['kurs'], $hist),
        ];
    }
    json_out(['ok' => true, 'drinks' => $liste, 'guthaben' => (float)fetch_user($uid)['guthaben']]);
}

if ($action === 'kaufen') {
    boerse_tick();
    $res = boerse_kaufen($uid, (int)($_POST['drink_id'] ?? 0));
    json_out($res);
}

json_out(['ok' => false, 'error' => 'Unbekannte Aktion.']);
