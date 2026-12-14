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

function lade_aktion(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM aktionen WHERE id = ?');
    $st->execute([$id]);
    $a = $st->fetch();
    return $a ?: null;
}

function ziehe_fragen(array $a): array
{
    quiz_fragen_seed_300();
    $thema = trim((string)$a['thema']);
    $limit = max(1, (int)$a['fragen_anzahl']);
    $aktion = (int)$a['id'];
    if ($thema !== '' && $thema !== 'gemischt') {
        $st = db()->prepare('SELECT * FROM quiz_fragen WHERE aktiv = 1 AND (aktion_id = ? OR aktion_id IS NULL) AND thema = ? ORDER BY RANDOM() LIMIT ?');
        $st->execute([$aktion, $thema, $limit]);
        $rows = $st->fetchAll();
        if ($rows) {
            return $rows;
        }
    }
    $st = db()->prepare('SELECT * FROM quiz_fragen WHERE aktiv = 1 AND (aktion_id = ? OR aktion_id IS NULL) ORDER BY RANDOM() LIMIT ?');
    $st->execute([$aktion, $limit]);
    $rows = $st->fetchAll();
    if ($rows) {
        return $rows;
    }
    $st = db()->prepare('SELECT * FROM quiz_fragen WHERE aktiv = 1 ORDER BY RANDOM() LIMIT ?');
    $st->execute([$limit]);
    return $st->fetchAll();
}

if ($action === 'start') {
    $a = lade_aktion((int)($_POST['aktion_id'] ?? 0));
    if (!$a || !(int)$a['aktiv']) json_out(['ok' => false, 'error' => 'Aktion nicht verfügbar.']);
    if (!aktion_passt_ziel($a, $u)) json_out(['ok' => false, 'error' => 'Diese Aktion gilt nicht für deine Zielgruppe.']);
    if (!aktion_im_zeitfenster($a)) json_out(['ok' => false, 'error' => 'Diese Aktion wird gerade nicht ausgespielt.']);
    $st = db()->prepare("SELECT COUNT(*) AS c FROM spiel_teilnahmen WHERE user_id = ? AND aktion_id = ? AND started_at >= ?");
    $st->execute([$uid, (int)$a['id'], date('Y-m-d 00:00:00')]);
    if ((int)$st->fetch()['c'] >= max(1, (int)$a['limit_pro_tag'])) json_out(['ok' => false, 'error' => 'Tageslimit für diese Aktion erreicht.']);

    if ($a['typ'] === 'quiz') {
        $fragen = ziehe_fragen($a);
        if (count($fragen) < 1) json_out(['ok' => false, 'error' => 'Keine Fragen im Pool. Im Admin Fragen anlegen.']);
        $richtig = [];
        $liste = [];
        foreach ($fragen as $f) {
            $richtig[(int)$f['id']] = $f['richtig'];
            $liste[] = ['id' => (int)$f['id'], 'frage' => $f['frage'], 'antworten' => [$f['antwort_a'], $f['antwort_b'], $f['antwort_c'], $f['antwort_d']]];
        }
        db()->prepare('INSERT INTO spiel_teilnahmen (user_id, aktion_id, status) VALUES (?, ?, ?)')->execute([$uid, (int)$a['id'], 'offen']);
        $tid = (int)db()->lastInsertId();
        $_SESSION['spiel_' . $tid] = ['richtig' => $richtig, 'fort' => 0, 'versuche' => 0];
        json_out(['ok' => true, 'typ' => 'quiz', 'teilnahme_id' => $tid, 'gesamt' => count($liste), 'fragen' => $liste, 'versuche_max' => (int)$a['versuche'], 'preis' => (float)$a['preis']]);
    }

    if ($a['typ'] === 'rad') {
        $preis = (float)$a['preis'];
        $werte = [0, round($preis * 0.1, 2), 0, round($preis * 0.25, 2), 0, round($preis * 0.15, 2), round($preis * 0.4, 2), 0, round($preis * 0.2, 2), 0, $preis, 0];
        shuffle($werte);
        db()->prepare('INSERT INTO spiel_teilnahmen (user_id, aktion_id, status) VALUES (?, ?, ?)')->execute([$uid, (int)$a['id'], 'offen']);
        $tid = (int)db()->lastInsertId();
        $_SESSION['spiel_' . $tid] = ['werte' => $werte];
        json_out(['ok' => true, 'typ' => 'rad', 'teilnahme_id' => $tid, 'werte' => $werte]);
    }

    if ($a['typ'] === 'rubbellos') {
        db()->prepare('INSERT INTO spiel_teilnahmen (user_id, aktion_id, status) VALUES (?, ?, ?)')->execute([$uid, (int)$a['id'], 'offen']);
        $tid = (int)db()->lastInsertId();
        $gewinnFeld = random_int(0, 2);
        $felder = [];
        for ($i = 0; $i < 3; $i++) {
            $felder[] = $i === $gewinnFeld ? ['text' => '🎉 ' . money((float)$a['preis']), 'gewinn' => true] : ['text' => 'Leider leer', 'gewinn' => false];
        }
        $_SESSION['spiel_' . $tid] = ['felder' => $felder, 'aufgedeckt' => 0];
        json_out(['ok' => true, 'typ' => 'rubbellos', 'teilnahme_id' => $tid]);
    }
    json_out(['ok' => false, 'error' => 'Unbekannter Spieltyp.']);
}

$tid = (int)($_POST['teilnahme_id'] ?? 0);
$st = db()->prepare('SELECT * FROM spiel_teilnahmen WHERE id = ? AND user_id = ?');
$st->execute([$tid, $uid]);
$teilnahme = $st->fetch();
if (!$teilnahme || $teilnahme['status'] !== 'offen') json_out(['ok' => false, 'error' => 'Spiel nicht (mehr) aktiv.']);
$a = lade_aktion((int)$teilnahme['aktion_id']);
if (!$a) json_out(['ok' => false, 'error' => 'Aktion nicht gefunden.']);
$state = $_SESSION['spiel_' . $tid] ?? null;

if ($action === 'answer' && $a['typ'] === 'quiz' && $state) {
    $fid = (int)($_POST['frage_id'] ?? 0);
    $antwort = substr(trim((string)$_POST['antwort']), 0, 1);
    $richtigKey = $state['richtig'][$fid] ?? null;
    if (!$richtigKey) json_out(['ok' => false, 'error' => 'Frage nicht gefunden.']);
    $istRichtig = ($antwort === $richtigKey);
    if ($istRichtig) {
        $state['fort']++;
        $_SESSION['spiel_' . $tid] = $state;
        db()->prepare('UPDATE spiel_teilnahmen SET fort = ? WHERE id = ?')->execute([(int)$state['fort'], $tid]);
        json_out(['ok' => true, 'richtig' => true, 'fort' => (int)$state['fort'], 'gesamt' => (int)$a['fragen_anzahl'], 'potenziell' => (float)$a['preis']]);
    }
    $state['versuche']++;
    $_SESSION['spiel_' . $tid] = $state;
    if ($state['versuche'] < (int)$a['versuche']) {
        $neueFragen = [];
        $richtig = [];
        foreach (ziehe_fragen($a) as $f) {
            $richtig[(int)$f['id']] = $f['richtig'];
            $neueFragen[] = ['id' => (int)$f['id'], 'frage' => $f['frage'], 'antworten' => [$f['antwort_a'], $f['antwort_b'], $f['antwort_c'], $f['antwort_d']]];
        }
        if (!$neueFragen) json_out(['ok' => true, 'richtig' => false, 'verloren' => true]);
        $state['richtig'] = $richtig;
        $state['fort'] = 0;
        $_SESSION['spiel_' . $tid] = $state;
        db()->prepare('UPDATE spiel_teilnahmen SET fort = 0, versuche_genutzt = ? WHERE id = ?')->execute([(int)$state['versuche'], $tid]);
        json_out(['ok' => true, 'richtig' => false, 'neustart' => true, 'versuche_uebrig' => (int)$a['versuche'] - (int)$state['versuche'], 'fragen' => $neueFragen, 'gesamt' => (int)$a['fragen_anzahl']]);
    }
    db()->prepare("UPDATE spiel_teilnahmen SET status = 'verloren', ended_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $tid]);
    unset($_SESSION['spiel_' . $tid]);
    json_out(['ok' => true, 'richtig' => false, 'verloren' => true]);
}

if ($action === 'claim' && $a['typ'] === 'quiz' && $state) {
    if ((int)$state['fort'] < (int)$a['fragen_anzahl']) json_out(['ok' => false, 'error' => 'Spiel noch nicht durchgespielt.']);
    $art = (random_int(1, 100) <= (int)$a['freikarte_quote']) ? 'freikarte' : 'guthaben';
    $betrag = $art === 'guthaben' ? (float)$a['preis'] : 0.0;
    $g = gewinn_erstellen($uid, $a, $tid, $art, $betrag);
    db()->prepare("UPDATE spiel_teilnahmen SET status = 'gewonnen', gewinn_art = ?, gewinn_betrag = ?, ended_at = ? WHERE id = ?")
        ->execute([$art, $betrag, date('Y-m-d H:i:s'), $tid]);
    unset($_SESSION['spiel_' . $tid]);
    json_out(['ok' => true, 'art' => $art, 'betrag' => $betrag, 'verfaellt' => $g['verfaellt_am'] ?? null, 'code' => $g['code'] ?? '']);
}

if ($action === 'spin' && $a['typ'] === 'rad' && $state) {
    $werte = $state['werte'];
    $gewicht = [];
    foreach ($werte as $i => $w) {
        $gewicht[$i] = $w == 0 ? 6 : ($w >= (float)$a['preis'] ? 1 : 3);
    }
    $sum = array_sum($gewicht);
    $los = random_int(1, $sum);
    $index = 0;
    foreach ($gewicht as $i => $w) {
        $los -= $w;
        if ($los <= 0) { $index = $i; break; }
    }
    $betrag = (float)$werte[$index];
    if ($betrag > 0) {
        $art = (random_int(1, 100) <= (int)$a['freikarte_quote']) ? 'freikarte' : 'guthaben';
        if ($art === 'freikarte') $betrag = 0.0;
        $g = gewinn_erstellen($uid, $a, $tid, $art, $betrag);
        db()->prepare("UPDATE spiel_teilnahmen SET status = 'gewonnen', gewinn_art = ?, gewinn_betrag = ?, ended_at = ? WHERE id = ?")
            ->execute([$art, $betrag, date('Y-m-d H:i:s'), $tid]);
        unset($_SESSION['spiel_' . $tid]);
        json_out(['ok' => true, 'index' => $index, 'art' => $art, 'betrag' => $betrag, 'verfaellt' => $g['verfaellt_am'] ?? null, 'code' => $g['code'] ?? '']);
    }
    db()->prepare("UPDATE spiel_teilnahmen SET status = 'verloren', ended_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $tid]);
    unset($_SESSION['spiel_' . $tid]);
    json_out(['ok' => true, 'index' => $index, 'art' => 'niete', 'betrag' => 0]);
}

if ($action === 'scratch' && $a['typ'] === 'rubbellos' && $state) {
    $feldIndex = (int)($_POST['feld'] ?? 0);
    $felder = $state['felder'];
    if (!isset($felder[$feldIndex])) json_out(['ok' => false, 'error' => 'Ungültiges Feld.']);
    $state['aufgedeckt']++;
    $_SESSION['spiel_' . $tid] = $state;
    $f = $felder[$feldIndex];
    if ($f['gewinn']) {
        $art = (random_int(1, 100) <= (int)$a['freikarte_quote']) ? 'freikarte' : 'guthaben';
        $betrag = $art === 'guthaben' ? (float)$a['preis'] : 0.0;
        $g = gewinn_erstellen($uid, $a, $tid, $art, $betrag);
        db()->prepare("UPDATE spiel_teilnahmen SET status = 'gewonnen', gewinn_art = ?, gewinn_betrag = ?, ended_at = ? WHERE id = ?")
            ->execute([$art, $betrag, date('Y-m-d H:i:s'), $tid]);
        unset($_SESSION['spiel_' . $tid]);
        json_out(['ok' => true, 'feld' => $feldIndex, 'text' => $f['text'], 'gewinn' => true, 'art' => $art, 'betrag' => $betrag, 'verfaellt' => $g['verfaellt_am'] ?? null, 'code' => $g['code'] ?? '']);
    }
    if ($state['aufgedeckt'] >= 3) {
        db()->prepare("UPDATE spiel_teilnahmen SET status = 'verloren', ended_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $tid]);
        unset($_SESSION['spiel_' . $tid]);
        json_out(['ok' => true, 'feld' => $feldIndex, 'text' => $f['text'], 'gewinn' => false, 'verloren' => true]);
    }
    json_out(['ok' => true, 'feld' => $feldIndex, 'text' => $f['text'], 'gewinn' => false]);
}

json_out(['ok' => false, 'error' => 'Unbekannte Aktion.']);
