<?php
require_once __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? '';
$u = current_user();

if (!$u) {
    http_response_code(401);
    echo json_encode(['error' => 'nicht eingeloggt']);
    exit;
}

if ($action === 'meine') {
    $liste = [];
    foreach (gutscheine_meine((int)$u['id']) as $g) {
        $liste[] = [
            'id' => (int)$g['id'],
            'titel' => $g['titel'],
            'wert' => (float)$g['wert'],
            'wert_text' => money((float)$g['wert']),
            'quelle' => $g['quelle'],
            'code' => 'MFR-VCHR:' . (int)$g['id'] . ':' . $g['qr_token'],
            'laeuft_ab' => $g['laeuft_ab'],
            'rest_sek' => max(0, strtotime($g['laeuft_ab']) - time()),
        ];
    }
    echo json_encode(['gutscheine' => $liste, 'jetzt' => date('Y-m-d H:i:s')]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'unbekannte Aktion']);
