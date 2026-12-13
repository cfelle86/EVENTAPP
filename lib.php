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
