<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function money(float $amount): string
{
    return number_format($amount, 2, ',', '.') . ' €';
}

function age(string $geburtsdatum): int
{
    try {
        $dob = new DateTime($geburtsdatum);
    } catch (Exception $e) {
        return 0;
    }
    return (int)$dob->diff(new DateTime('now'))->y;
}

function gender_age(array $user): string
{
    return $user['geschlecht'] . age($user['geburtsdatum']);
}

function gender_css(string $g): string
{
    return $g === 'W' ? 'pin-w' : ($g === 'M' ? 'pin-m' : 'pin-d');
}

function richtung_text(string $r): string
{
    return [
        'hin_zurueck' => 'Hin & zurück',
        'nur_hin' => 'Nur hin',
        'nur_zurueck' => 'Nur zurück',
    ][$r] ?? $r;
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cache = [];
    $id = (int)$_SESSION['user_id'];
    if (isset($cache[$id])) {
        return $cache[$id];
    }
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    $u = $st->fetch();
    return $cache[$id] = ($u ?: null);
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        header('Location: login.php');
        exit;
    }
    return $u;
}

function require_admin(): array
{
    $u = current_user();
    if (!$u || !(int)$u['is_admin']) {
        set_flash('Bitte als Admin einloggen.', 'error');
        header('Location: ../login.php');
        exit;
    }
    return $u;
}

function set_flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

function take_flash(): ?array
{
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function event_location(): array
{
    $st = db()->prepare('SELECT skey, svalue FROM settings WHERE skey IN (?, ?, ?)');
    $st->execute(['event_name', 'event_lat', 'event_lng']);
    $s = [];
    foreach ($st->fetchAll() as $row) {
        $s[$row['skey']] = $row['svalue'];
    }
    return [
        'name' => $s['event_name'] ?? 'Eventlocation',
        'lat' => (float)($s['event_lat'] ?? 51.5136),
        'lng' => (float)($s['event_lng'] ?? 7.4653),
    ];
}

function set_setting(string $key, string $value): void
{
    if (DB_DRIVER === 'mysql') {
        db()->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')
            ->execute([$key, $value]);
    } else {
        db()->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?) ON CONFLICT(skey) DO UPDATE SET svalue = excluded.svalue')
            ->execute([$key, $value]);
    }
}

function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($a)));
}

function point_in_corridor(float $lat, float $lng, float $alat, float $alng, float $blat, float $blng, float $widthKm): bool
{
    $midLat = ($alat + $blat) / 2;
    $kx = 111.32 * cos(deg2rad($midLat));
    $ky = 110.57;
    $ax = ($alng - $lng) * $kx;
    $ay = ($alat - $lat) * $ky;
    $bx = ($blng - $lng) * $kx;
    $by = ($blat - $lat) * $ky;
    $dx = $bx - $ax;
    $dy = $by - $ay;
    $len2 = $dx * $dx + $dy * $dy;
    if ($len2 == 0.0) {
        $dist = sqrt($ax * $ax + $ay * $ay);
    } else {
        $t = max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $len2));
        $px = $ax + $t * $dx;
        $py = $ay + $t * $dy;
        $dist = sqrt($px * $px + $py * $py);
    }
    return $dist <= $widthKm;
}

function fetch_user(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    $u = $st->fetch();
    return $u ?: null;
}

function notify(int $userId, string $typ, string $text, ?string $link = null): void
{
    db()->prepare('INSERT INTO notifications (user_id, typ, text, link) VALUES (?, ?, ?, ?)')
        ->execute([$userId, $typ, $text, $link]);
}

function adjust_balance(int $userId, float $delta, string $typ, string $info): float
{
    db()->prepare('UPDATE users SET guthaben = guthaben + ? WHERE id = ?')->execute([$delta, $userId]);
    db()->prepare('INSERT INTO transactions (user_id, typ, betrag, info) VALUES (?, ?, ?, ?)')
        ->execute([$userId, $typ, $delta, $info]);
    $u = fetch_user($userId);
    return $u ? (float)$u['guthaben'] : 0.0;
}

function auto_username(string $vorname, string $geburtsdatum): string
{
    try {
        $d = new DateTime($geburtsdatum);
    } catch (Exception $e) {
        $d = new DateTime('2000-01-01');
    }
    $base = preg_replace('/[^A-Za-zäöüÄÖÜß]/u', '', $vorname) . $d->format('dmY');
    $base = mb_substr($base, 0, 40);
    $name = $base;
    $i = 2;
    $st = db()->prepare('SELECT COUNT(*) AS c FROM users WHERE username = ?');
    while (true) {
        $st->execute([$name]);
        if ((int)$st->fetch()['c'] === 0) {
            return $name;
        }
        $name = $base . '_' . $i;
        $i++;
    }
}

function new_qr_token(): string
{
    return bin2hex(random_bytes(16));
}

function unread_notification_count(int $userId): int
{
    $st = db()->prepare('SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND gelesen = 0');
    $st->execute([$userId]);
    return (int)$st->fetch()['c'];
}

function time_options(): array
{
    $out = [];
    for ($h = 0; $h < 24; $h++) {
        $out[] = sprintf('%02d:00', $h);
    }
    $out[] = '24:00';
    return $out;
}

function aktionen_laden(): array
{
    return db()->query('SELECT * FROM aktionen WHERE aktiv = 1 ORDER BY id ASC')->fetchAll();
}

function aktion_im_zeitfenster(array $a): bool
{
    $jetzt = date('H:i');
    $von = $a['ausspiel_von'] ?? null;
    $bis = $a['ausspiel_bis'] ?? null;
    if ($von && $bis) {
        if ($von <= $bis) {
            if ($jetzt < $von || $jetzt > $bis) return false;
        } elseif ($jetzt < $von && $jetzt > $bis) {
            return false;
        }
    }
    return true;
}

function aktion_passt_ziel(array $a, array $u): bool
{
    $g = $a['ziel_geschlecht'];
    if ($g !== 'alle' && $g !== $u['geschlecht']) return false;
    $alter = (int)age($u['geburtsdatum']);
    if ($alter < (int)$a['ziel_alter_min'] || $alter > (int)$a['ziel_alter_max']) return false;
    return true;
}

function aktion_fuer_user(array $u): ?array
{
    gewinne_settle((int)$u['id']);
    foreach (aktionen_laden() as $a) {
        if (!aktion_passt_ziel($a, $u)) continue;
        if (!aktion_im_zeitfenster($a)) continue;
        $st = db()->prepare("SELECT COUNT(*) AS c FROM spiel_teilnahmen WHERE user_id = ? AND aktion_id = ? AND started_at >= ?");
        $st->execute([(int)$u['id'], (int)$a['id'], date('Y-m-d 00:00:00')]);
        if ((int)$st->fetch()['c'] >= max(1, (int)$a['limit_pro_tag'])) continue;
        return $a;
    }
    return null;
}

function gewinne_settle(int $userId): void
{
    $st = db()->prepare("SELECT * FROM gewinne WHERE user_id = ? AND status = 'offen' AND verfaellt_am IS NOT NULL AND verfaellt_am <= ?");
    $st->execute([$userId, date('Y-m-d H:i:s')]);
    foreach ($st->fetchAll() as $g) {
        if ($g['art'] === 'guthaben') {
            $u = fetch_user($userId);
            $delta = min((float)$g['betrag'], $u ? (float)$u['guthaben'] : 0.0);
            if ($delta > 0) {
                adjust_balance($userId, -$delta, 'gewinn_verfallen', 'Verfallener Spielgewinn #' . $g['id']);
            }
        }
        db()->prepare("UPDATE gewinne SET status = 'verfallen' WHERE id = ?")->execute([(int)$g['id']]);
    }
}

function gewinn_verfall_zeit(array $a): ?string
{
    $kandidaten = [];
    if (!empty($a['gueltig_minuten'])) {
        $kandidaten[] = date('Y-m-d H:i:s', time() + ((int)$a['gueltig_minuten'] * 60));
    }
    if (!empty($a['einloesbar_bis'])) {
        $bis = $a['einloesbar_bis'];
        $ziel = date('Y-m-d ') . ($bis === '24:00' ? '23:59:59' : $bis . ':00');
        if (strtotime($ziel) < time()) $ziel = date('Y-m-d H:i:s');
        $kandidaten[] = date('Y-m-d H:i:s', strtotime($ziel));
    }
    if (!$kandidaten) return null;
    sort($kandidaten);
    return $kandidaten[0];
}

function gewinn_erstellen(int $userId, array $a, ?int $teilnahmeId, string $art, float $betrag): array
{
    $code = $art === 'freikarte' ? 'MFR-FREE:' . $userId . ':' . new_qr_token() : '';
    $verfall = gewinn_verfall_zeit($a);
    db()->prepare('INSERT INTO gewinne (user_id, aktion_id, teilnahme_id, art, betrag, code, status, verfaellt_am) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$userId, (int)$a['id'], $teilnahmeId, $art, $betrag, $code, 'offen', $verfall]);
    $gid = (int)db()->lastInsertId();
    if ($art === 'guthaben' && $betrag > 0) {
        adjust_balance($userId, $betrag, 'gewinnspiel', 'Gewinn: ' . $a['titel']);
    }
    $st = db()->prepare('SELECT * FROM gewinne WHERE id = ?');
    $st->execute([$gid]);
    return $st->fetch() ?: [];
}

function gewinne_offen(int $userId): array
{
    $st = db()->prepare("SELECT g.*, a.titel FROM gewinne g LEFT JOIN aktionen a ON a.id = g.aktion_id WHERE g.user_id = ? AND g.status = 'offen' ORDER BY g.id DESC");
    $st->execute([$userId]);
    return $st->fetchAll();
}
