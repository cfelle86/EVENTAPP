<?php
require_once __DIR__ . '/lib.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
if (!isset($_SESSION)) session_start();

$u = current_user();
if (!$u) {
    echo json_encode(['ok' => false, 'error' => 'Nicht eingeloggt.']);
    exit;
}
$uid = (int)$u['id'];

$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($action === 'holen') {
    $zaehler = (int)($u['oeffnungs_zaehler'] ?? 0);
    $intervall = umfrage_intervall();
    if ($zaehler <= 0 || $zaehler % $intervall !== 0) {
        echo json_encode(['ok' => true, 'zeigen' => false]);
        exit;
    }
    $anzahl = umfrage_anzahl();
    $st = db()->prepare('SELECT id, frage, typ, optionen FROM umfrage_fragen WHERE aktiv = 1 AND id NOT IN (SELECT frage_id FROM umfrage_antworten WHERE user_id = ?) ORDER BY id ASC LIMIT ' . $anzahl);
    $st->execute([$uid]);
    $fragen = [];
    foreach ($st->fetchAll() as $f) {
        $fragen[] = [
            'id' => (int)$f['id'],
            'frage' => $f['frage'],
            'typ' => $f['typ'] === 'auswahl' ? 'auswahl' : 'text',
            'optionen' => $f['optionen'] === '' ? [] : array_values(array_filter(array_map('trim', explode("\n", (string)$f['optionen'])))),
        ];
    }
    echo json_encode(['ok' => true, 'zeigen' => count($fragen) > 0, 'fragen' => $fragen], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'antworten') {
    $eingaben = json_decode((string)($_POST['daten'] ?? $_GET['daten'] ?? '[]'), true);
    if (!is_array($eingaben)) $eingaben = [];
    $okCount = 0;
    foreach ($eingaben as $e) {
        $frageId = (int)($e['frage'] ?? 0);
        $antwort = trim((string)($e['antwort'] ?? ''));
        if ($frageId <= 0 || $antwort === '') continue;
        $st = db()->prepare('SELECT id, typ, optionen FROM umfrage_fragen WHERE id = ? AND aktiv = 1');
        $st->execute([$frageId]);
        $f = $st->fetch();
        if (!$f) continue;
        if ($f['typ'] === 'auswahl') {
            $optionen = array_filter(array_map('trim', explode("\n", (string)$f['optionen'])));
            if ($optionen && !in_array($antwort, $optionen, true)) continue;
        }
        $hat = db()->prepare('SELECT COUNT(*) AS c FROM umfrage_antworten WHERE frage_id = ? AND user_id = ?');
        $hat->execute([$frageId, $uid]);
        if ((int)$hat->fetch()['c'] > 0) continue;
        db()->prepare('INSERT INTO umfrage_antworten (frage_id, user_id, antwort) VALUES (?, ?, ?)')
            ->execute([$frageId, $uid, mb_substr($antwort, 0, 200)]);
        $okCount++;
    }
    echo json_encode(['ok' => true, 'gespeichert' => $okCount]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Unbekannte Aktion.']);
