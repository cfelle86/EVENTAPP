<?php
require_once __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$u = current_user();

if (!$u) {
    http_response_code(401);
    echo json_encode(['error' => 'nicht eingeloggt']);
    exit;
}
$uid = (int)$u['id'];

if ($action === 'bestellung') {
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) {
        $in = $_POST;
    }
    $positionen = $in['positionen'] ?? [];
    if (!is_array($positionen) || !count($positionen)) {
        echo json_encode(['error' => 'Warenkorb ist leer']);
        exit;
    }
    $zahlungsart = ($in['zahlungsart'] ?? 'guthaben') === 'ec' ? 'ec' : 'guthaben';
    $trinkgeldProzent = max(0, min(10, (float)($in['trinkgeld_prozent'] ?? 0)));
    $summe = 0.0;
    $zeilen = [];
    foreach ($positionen as $p) {
        $gid = (int)($p['id'] ?? 0);
        $menge = max(1, min(50, (int)($p['menge'] ?? 1)));
        $st = db()->prepare('SELECT * FROM getraenke WHERE id = ? AND aktiv = 1');
        $st->execute([$gid]);
        $g = $st->fetch();
        if (!$g) {
            echo json_encode(['error' => 'Getränk nicht mehr verfügbar']);
            exit;
        }
        $zeilen[] = ['getraenk' => $g, 'menge' => $menge];
        $summe += (float)$g['preis'] * $menge;
    }
    $trinkgeld = round($summe * $trinkgeldProzent / 100, 2);
    $gesamt = round($summe + $trinkgeld, 2);
    if ($zahlungsart === 'guthaben' && (float)$u['guthaben'] < $gesamt) {
        echo json_encode(['error' => 'Nicht genug Guthaben (' . money($gesamt) . ' nötig). Bitte aufladen oder mit EC-Karte zahlen.']);
        exit;
    }
    $token = new_qr_token();
    db()->prepare('INSERT INTO bestellungen (user_id, code_token, zahlungsart, trinkgeld, summe, status, erstellt_am) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$uid, $token, $zahlungsart, $trinkgeld, $gesamt, $zahlungsart === 'guthaben' ? 'bezahlt' : 'offen', date('Y-m-d H:i:s')]);
    $bestellungId = (int)db()->lastInsertId();
    $st = db()->prepare('INSERT INTO bestellung_positionen (bestellung_id, getraenk_id, name, preis, menge) VALUES (?, ?, ?, ?, ?)');
    foreach ($zeilen as $z) {
        $st->execute([$bestellungId, (int)$z['getraenk']['id'], $z['getraenk']['name'], (float)$z['getraenk']['preis'], $z['menge']]);
    }
    if ($zahlungsart === 'guthaben') {
        db()->prepare("UPDATE bestellungen SET bezahlt_am = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $bestellungId]);
        adjust_balance($uid, -$gesamt, 'bar_zahlung', 'Getränkebestellung #' . $bestellungId . ($trinkgeld > 0 ? ' inkl. Trinkgeld ' . money($trinkgeld) : ''));
        if (function_exists('bonus_umsatz')) {
            bonus_umsatz($uid, $gesamt);
        }
    }
    echo json_encode([
        'ok' => true,
        'bestellung_id' => $bestellungId,
        'code' => 'MFR-ORDER:' . $bestellungId . ':' . $token,
        'summe' => $gesamt,
        'summe_text' => money($gesamt),
        'trinkgeld' => $trinkgeld,
        'zahlungsart' => $zahlungsart,
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'unbekannte Aktion']);
