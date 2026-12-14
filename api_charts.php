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

if ($action === 'status') {
    $runde = charts_offene_runde();
    if (!$runde) json_out(['ok' => true, 'runde' => null]);
    $songs = [];
    foreach ($runde['songs_list'] as $s) {
        if (!$s) continue;
        $songs[] = ['id' => (int)$s['id'], 'titel' => $s['titel'], 'kuenstler' => $s['kuenstler']];
    }
    json_out([
        'ok' => true,
        'runde' => [
            'id' => (int)$runde['id'],
            'started_at' => $runde['started_at'],
            'songs' => $songs,
            'gevoted' => charts_hat_gevoted((int)$runde['id'], $uid),
        ],
    ]);
}

if ($action === 'vote') {
    $runde = charts_offene_runde();
    if (!$runde) json_out(['ok' => false, 'error' => 'Gerade läuft keine Chart-Runde.']);
    if (charts_hat_gevoted((int)$runde['id'], $uid)) json_out(['ok' => false, 'error' => 'Du hast in dieser Runde schon abgestimmt.']);
    $songId = (int)($_POST['song_id'] ?? 0);
    $ids = array_map(fn($s) => (int)$s['id'], array_filter($runde['songs_list']));
    if (!in_array($songId, $ids, true)) json_out(['ok' => false, 'error' => 'Ungültiger Song.']);

    $einsatz = max(0, (float)boerse_setting('charts_einsatz', 1));
    $neu = (float)$u['guthaben'];
    if ($einsatz > 0) {
        $abbuchung = min($einsatz, $neu);
        if ($abbuchung > 0) {
            $neu = adjust_balance($uid, -$abbuchung, 'charts_einsatz', 'Chart-Tipp Einsatz Runde #' . (int)$runde['id']);
        }
    }
    db()->prepare('INSERT INTO charts_votes (runde_id, user_id, song_id, created_at) VALUES (?, ?, ?, ?)')
        ->execute([(int)$runde['id'], $uid, $songId, date('Y-m-d H:i:s')]);
    json_out(['ok' => true, 'guthaben' => $neu, 'message' => 'Tipp gespeichert! Bei richtigem Song bekommst du ' . money(max(0, (float)boerse_setting('charts_gewinn', 2))) . '.']);
}

json_out(['ok' => false, 'error' => 'Unbekannte Aktion.']);
