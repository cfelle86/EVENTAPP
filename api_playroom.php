<?php
require_once __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');

$S = play_settings();
$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$u = current_user();

if (!$u) {
    http_response_code(401);
    echo json_encode(['error' => 'nicht eingeloggt']);
    exit;
}
$uid = (int)$u['id'];

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) {
    $in = $_POST;
}

if ($action === 'spiele') {
    $liste = [];
    foreach ($S['spiele'] as $k => $aktiv) {
        if ($aktiv) {
            $liste[] = $k;
        }
    }
    echo json_encode(['spiele' => $liste, 'aktiv' => $S['aktiv'], 'wert' => $S['wert'], 'blockierte' => play_blockierte($u)]);
    exit;
}

if ($action === 'start') {
    if (!$S['aktiv']) {
        echo json_encode(['error' => 'Playroom ist gerade deaktiviert.']);
        exit;
    }
    $spiel = trim((string)($in['spiel'] ?? ''));
    if (!isset($S['spiele'][$spiel]) || !$S['spiele'][$spiel]) {
        echo json_encode(['error' => 'Spiel nicht verfügbar']);
        exit;
    }
    $r = play_start($u, $spiel, $S);
    echo json_encode(['spiel_id' => (int)$r['game']['id'], 'status' => $r['game']['status']]);
    exit;
}

if ($action === 'poll') {
    $spielId = (int)($in['spiel_id'] ?? 0);
    $out = play_poll($u, $spielId, $S);
    if (($out['status'] ?? '') === 'laeuft' && ($out['opp_bekannt'] ?? false)
        && ($out['spiel'] ?? '') === 'quiz' && !isset($out['fragen'])) {
        $game = play_game_by_id($spielId);
        if ($game) {
            $out['fragen'] = play_quiz_fragen((int)$game['seed']);
        }
    }
    echo json_encode($out);
    exit;
}

if ($action === 'antwort') {
    $spielId = (int)($in['spiel_id'] ?? 0);
    $idx = (int)($in['idx'] ?? 0);
    $antwort = substr(trim((string)($in['antwort'] ?? '')), 0, 1);
    echo json_encode(play_antwort($u, $spielId, $idx, $antwort, $S));
    exit;
}

if ($action === 'fertig') {
    $spielId = (int)($in['spiel_id'] ?? 0);
    $score = isset($in['score']) && $in['score'] !== null ? (int)$in['score'] : null;
    echo json_encode(play_fertig($u, $spielId, $score, $S));
    exit;
}

if ($action === 'chat') {
    $chatId = (int)($in['chat_id'] ?? 0);
    echo json_encode(play_chat_state($u, $chatId, $S));
    exit;
}

if ($action === 'chat_send') {
    $chatId = (int)($in['chat_id'] ?? 0);
    echo json_encode(play_chat_send($u, $chatId, (string)($in['text'] ?? '')));
    exit;
}

if ($action === 'chat_typing') {
    play_chat_typing($u, (int)($in['chat_id'] ?? 0));
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'blockieren') {
    $otherId = (int)($in['user_id'] ?? 0);
    play_blockieren($u, $otherId);
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'entblocken') {
    play_entblocken($u, (int)($in['user_id'] ?? 0));
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'melden') {
    $chatId = isset($in['chat_id']) && $in['chat_id'] !== '' ? (int)$in['chat_id'] : null;
    play_melden($u, $chatId, (int)($in['user_id'] ?? 0), (string)($in['grund'] ?? ''));
    echo json_encode(['ok' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'unbekannte Aktion']);
