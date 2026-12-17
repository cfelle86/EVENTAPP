<?php
require_once __DIR__ . '/lib.php';

header('Content-Type: application/json');
if (!isset($_SESSION)) session_start();
$u = current_user();
if (!$u) {
    echo json_encode(['ok' => false, 'error' => 'Nicht eingeloggt']);
    exit;
}
$uid = (int)$u['id'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$S = rad_settings();

function rad_json(array $data): void
{
    echo json_encode($data);
    exit;
}

function rad_gewinne_offen_freitritt(int $uid): array
{
    $st = db()->prepare("SELECT id, titel, code, verfaellt_am FROM gewinne WHERE user_id = ? AND art = 'freikarte' AND status = 'offen' AND code LIKE 'MFR-FREE:%' ORDER BY id DESC");
    $st->execute([$uid]);
    return $st->fetchAll();
}

if ($action === 'state') {
    [$darf, $grund] = rad_darf_drehen($u, $S);
    rad_json([
        'ok' => true,
        'darf' => $darf,
        'grund' => $grund,
        'laufzeit' => $S['laufzeit'],
        'empfindlichkeit' => $S['empfindlichkeit'],
        'widerstand' => $S['widerstand'],
        'limit_pro_tag' => $S['limit_pro_tag'],
        'joker_max' => $S['joker_max'],
        'joker_heute' => rad_joker_heute($uid),
        'streak' => rad_streak($uid),
        'sperre_bis' => rad_sperre_bis($uid),
        'gewinne' => rad_gewinne_offen_freitritt($uid),
    ]);
}

if ($action === 'start') {
    [$darf, $grund] = rad_darf_drehen($u, $S);
    if (!$darf) {
        rad_json(['ok' => false, 'error' => $grund]);
    }
    if ($S['modus'] === 'automatik') {
        [$typ, $seg] = rad_entscheide_automatik($S);
        rad_json(['ok' => true, 'preset' => $seg]);
    }
    rad_json(['ok' => true, 'preset' => null]);
}

if ($action === 'drehen') {
    [$darf, $grund] = rad_darf_drehen($u, $S);
    if (!$darf) {
        rad_json(['ok' => false, 'error' => $grund]);
    }
    $segment = (int)($_POST['segment'] ?? 0);
    if ($segment < 0 || $segment > 36) {
        rad_json(['ok' => false, 'error' => 'Ungültiges Segment.']);
    }
    $ergebnis = rad_segment_typ($segment);
    $res = rad_buche_drehung($uid, $ergebnis, $segment, $S['modus'], $S);
    $msg = '';
    if ($ergebnis === 'gaesteliste') {
        $msg = 'GLÜCK GEHABT! Du hast einen Platz auf der Gästeliste gewonnen – dein Freitritt-QR wartet auf der Seite!';
    } elseif ($ergebnis === 'joker') {
        $msg = 'JOKER! Du darfst nochmal drehen – viel Glück!';
    } elseif ($ergebnis === 'sonstig') {
        $k = rad_konfig();
        $label = trim((string)($k['segmente'][$segment]['t'] ?? ''));
        if ($label === '' && preg_match('/^c\d+$/', (string)($k['segmente'][$segment]['y'] ?? ''))) {
            $ai = (int)substr((string)$k['segmente'][$segment]['y'], 1);
            $label = $k['gewinnarten'][$ai] ?? 'Sondergewinn';
        }
        $msg = '🎉 GEWONNEN: ' . ($label !== '' ? $label : 'Sondergewinn') . '! Wird vor Ort eingelöst.';
    } elseif ((int)$res['streak'] === 1) {
        $msg = 'Niete. Aber keine Sorge – das erste Mal war zum Üben: Du darfst nochmal drehen!';
    } else {
        $min = $res['gesperrt_bis'] ? (int)ceil((strtotime((string)$res['gesperrt_bis']) - time()) / 60) : $S['sperre_minuten'];
        $msg = 'Leider wieder Niete. Probier es in ' . max(1, $min) . ' Minuten wieder – bis dahin ist das Rad für dich gesperrt.';
    }
    rad_json([
        'ok' => true,
        'ergebnis' => $ergebnis,
        'message' => $msg,
        'gewinn' => $res['gewinn'],
        'gesperrt_bis' => $res['gesperrt_bis'],
        'streak' => (int)$res['streak'],
    ]);
}

if ($action === 'gewinne') {
    rad_json(['ok' => true, 'gewinne' => rad_gewinne_offen_freitritt($uid)]);
}

rad_json(['ok' => false, 'error' => 'Unbekannte Aktion.']);
