<?php
require_once __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$u = current_user();

if ($action === 'vorschlag') {
    if (!$u) {
        http_response_code(401);
        echo json_encode(['error' => 'nicht eingeloggt']);
        exit;
    }
    $v = herz_vorschlag_fuer((int)$u['id']);
    echo json_encode($v ? ['text' => $v['text']] : ['leer' => true]);
    exit;
}

if ($action === 'preis') {
    $S = herz_settings();
    $p = herz_aktueller_preis($S);
    echo json_encode(['preis' => number_format($p, 2, '.', ''), 'preis_text' => money($p)]);
    exit;
}

if ($action === 'feed') {
    $S = herz_settings();
    echo json_encode(['nachrichten' => herz_feed(5), 'intervall' => $S['beamer_sek']]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'unbekannte Aktion']);
