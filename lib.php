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
        $prozent = (int)($a['ausspiel_prozent'] ?? 100);
        if ($prozent < 100 && (crc32('mfr-aktion-' . $a['id'] . '-user-' . $u['id']) % 100) >= $prozent) continue;
        $st = db()->prepare("SELECT COUNT(*) AS c FROM spiel_teilnahmen WHERE user_id = ? AND aktion_id = ? AND started_at >= ?");
        $st->execute([(int)$u['id'], (int)$a['id'], date('Y-m-d 00:00:00')]);
        if ((int)$st->fetch()['c'] >= max(1, (int)$a['limit_pro_tag'])) continue;
        $stV = db()->prepare("SELECT COUNT(*) AS c FROM aktion_views WHERE user_id = ? AND aktion_id = ? AND angezeigt_am >= ?");
        $stV->execute([(int)$u['id'], (int)$a['id'], date('Y-m-d 00:00:00')]);
        if ((int)$stV->fetch()['c'] > max(0, (int)($a['wiederholungen'] ?? 20))) continue;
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
    if ($teilnahmeId !== null) {
        bonus_aktion($userId, (int)$a['id']);
    }
    $st = db()->prepare('SELECT * FROM gewinne WHERE id = ?');
    $st->execute([$gid]);
    return $st->fetch() ?: [];
}

function gewinne_offen(int $userId): array
{
    $st = db()->prepare("SELECT g.*, COALESCE(NULLIF(g.titel, ''), a.titel, 'Aktion') AS titel FROM gewinne g LEFT JOIN aktionen a ON a.id = g.aktion_id WHERE g.user_id = ? AND g.status = 'offen' ORDER BY g.id DESC");
    $st->execute([$userId]);
    return $st->fetchAll();
}

/* ================= DJ-Chart-Game ================= */

function charts_offene_runde(): ?array
{
    $r = db()->query("SELECT * FROM charts_runden WHERE status = 'offen' ORDER BY id DESC LIMIT 1")->fetch();
    if (!$r) return null;
    $ids = array_values(array_filter(array_map('intval', explode(',', (string)$r['songs']))));
    if (!$ids) return null;
    $in = implode(',', $ids);
    $songs = [];
    foreach (db()->query("SELECT * FROM charts_songs WHERE id IN ($in)")->fetchAll() as $s) {
        $songs[(int)$s['id']] = $s;
    }
    $r['songs_list'] = array_map(fn($i) => $songs[$i] ?? null, $ids);
    return $r;
}

function charts_hat_gevoted(int $rundeId, int $userId): bool
{
    $st = db()->prepare('SELECT COUNT(*) AS c FROM charts_votes WHERE runde_id = ? AND user_id = ?');
    $st->execute([$rundeId, $userId]);
    return (int)$st->fetch()['c'] > 0;
}

function charts_gewinn_aktion(): array
{
    return [
        'id' => 0,
        'titel' => 'DJ-Chart-Game',
        'gueltig_minuten' => max(5, (int)boerse_setting('charts_gueltig_minuten', 240)),
        'einloesbar_bis' => null,
        'freikarte_quote' => 0,
    ];
}

function charts_payout(array $runde): int
{
    $gid = (int)($runde['gewinner_song_id'] ?? 0);
    if ($gid <= 0) return 0;
    $betrag = max(0, (float)boerse_setting('charts_gewinn', 2));
    if ($betrag <= 0) return 0;
    $st = db()->prepare('SELECT DISTINCT user_id FROM charts_votes WHERE runde_id = ? AND song_id = ?');
    $st->execute([(int)$runde['id'], $gid]);
    $n = 0;
    foreach ($st->fetchAll() as $row) {
        gewinn_erstellen((int)$row['user_id'], charts_gewinn_aktion(), null, 'guthaben', $betrag);
        notify((int)$row['user_id'], 'charts', "🎵 Chart-Tipp richtig! " . money($betrag) . " Party-Guthaben gewonnen.");
        $n++;
    }
    return $n;
}

/* ================= Börsencrash ================= */

function boerse_setting(string $key, $default): string
{
    $st = db()->prepare('SELECT svalue FROM settings WHERE skey = ?');
    $st->execute([$key]);
    $row = $st->fetch();
    return $row !== false ? (string)$row['svalue'] : (string)$default;
}

function boerse_settings(): array
{
    return [
        'intervall' => max(10, (int)boerse_setting('boerse_intervall', 60)),
        'boost' => max(0, (float)boerse_setting('boerse_boost', 10)) / 100,
        'abkling' => max(0, (float)boerse_setting('boerse_abkling', 1)) / 100,
        'sigma' => max(0, (float)boerse_setting('boerse_sigma', 1.5)) / 100,
        'crash_schwelle' => max(1.05, (float)boerse_setting('boerse_crash_schwelle', 1.6)),
        'crash_faktor' => max(0.2, min(0.99, (float)boerse_setting('boerse_crash_faktor', 0.65))),
        'crash_chance' => max(1, min(100, (int)boerse_setting('boerse_crash_chance', 12))),
        'max_faktor' => max(1.2, (float)boerse_setting('boerse_max_faktor', 2.5)),
        'erholung_ab' => max(0, min(90, (float)boerse_setting('boerse_erholung_ab', 15))) / 100,
        'modus' => boerse_setting('boerse_modus', 'klassisch') === 'abendzyklus' ? 'abendzyklus' : 'klassisch',
        'kauf_impact' => max(0, min(10, (float)boerse_setting('boerse_kauf_impact', 2))),
        'anstieg' => max(0, min(50, (float)boerse_setting('boerse_anstieg', 8))),
        'crash_min' => max(10, min(240, (int)boerse_setting('boerse_crash_min', 60))),
        'versatz' => max(0, min(60, (int)boerse_setting('boerse_versatz', 10))),
        'tief_staffel' => max(0, min(20, (float)boerse_setting('boerse_tief_staffel', 2))),
        'ueberhitz' => max(1.05, min(3, (float)boerse_setting('boerse_ueberhitz', 1.25))),
        'ueberhitz_chance' => max(1, min(100, (int)boerse_setting('boerse_ueberhitz_chance', 25))),
        'zyklus_start' => trim((string)boerse_setting('boerse_zyklus_start', '20:00')),
    ];
}

function boerse_tick(): void
{
    $jetzt = time();
    $letzteStr = boerse_setting('boerse_letzter_tick', '');
    $S = boerse_settings();
    if ($letzteStr === '') {
        set_setting('boerse_letzter_tick', date('Y-m-d H:i:s', $jetzt));
        return;
    }
    $letzte = strtotime($letzteStr);
    if ($letzte === false) {
        set_setting('boerse_letzter_tick', date('Y-m-d H:i:s', $jetzt));
        return;
    }
    if ($jetzt - $letzte < $S['intervall']) return;

    $ticks = min(30, (int)floor(($jetzt - $letzte) / $S['intervall']));

    $st = db()->prepare('SELECT drink_id, COUNT(*) AS c FROM boerse_kaeufe WHERE created_at > ? GROUP BY drink_id');
    $st->execute([date('Y-m-d H:i:s', $letzte)]);
    $kaeufeProDrink = [];
    $kaeufeGesamt = 0;
    foreach ($st->fetchAll() as $row) {
        $kaeufeProDrink[(int)$row['drink_id']] = (int)$row['c'];
        $kaeufeGesamt += (int)$row['c'];
    }

    $drinks = db()->query('SELECT * FROM boerse_drinks WHERE aktiv = 1')->fetchAll();
    if (!$drinks) {
        set_setting('boerse_letzter_tick', date('Y-m-d H:i:s', $jetzt));
        return;
    }

    $updateDrink = db()->prepare('UPDATE boerse_drinks SET kurs = ?, anim_kurs = ? WHERE id = ?');
    $startCrash = db()->prepare('UPDATE boerse_drinks SET crash_start = ?, crash_start_kurs = ?, crash_ziel = ?, crash_ts = ?, erholung_ts = NULL WHERE id = ?');
    $clearCrash = db()->prepare('UPDATE boerse_drinks SET crash_start = NULL, crash_start_kurs = NULL, crash_ziel = NULL WHERE id = ?');
    $updateTief = db()->prepare('UPDATE boerse_drinks SET session_tief = ? WHERE id = ?');

    $zyklusStart = null;
    if ($S['modus'] === 'abendzyklus') {
        $zyklusStart = strtotime(date('Y-m-d ', $jetzt) . $S['zyklus_start']);
        if ($zyklusStart === false) $zyklusStart = strtotime(date('Y-m-d 20:00', $jetzt));
        if ($jetzt < $zyklusStart && ($zyklusStart - $jetzt) > 43200) $zyklusStart -= 86400;
    }
    $drinkIdx = 0;

    for ($i = 0; $i < $ticks; $i++) {
        $n = max(1, count($drinks));
        $avg = $kaeufeGesamt / $n;
        $drinkIdx = 0;
        foreach ($drinks as $d) {
            $kaeufe = ($i === 0) ? ($kaeufeProDrink[(int)$d['id']] ?? 0) : 0;
            $basis = max(0.1, (float)$d['basispreis']);
            $kurs = (float)$d['kurs'];
            $minP = max(0.1, (float)$d['min_preis']);

            if ($d['crash_start'] !== null) {
                $n = (int)floor(($jetzt - (int)$d['crash_start']) / 5);
                $startK = (float)$d['crash_start_kurs'];
                $zielK = (float)$d['crash_ziel'];
                if ($n >= 10) {
                    $kurs = $zielK;
                    $clearCrash->execute([(int)$d['id']]);
                    $updateTief->execute([$zielK, (int)$d['id']]);
                    $d['session_tief'] = $zielK;
                    $d['crash_start'] = null;
                } else {
                    $kurs = round($startK - ($n * 0.1) * ($startK - $zielK), 2);
                }
                $anim = $kurs;
                $crashEreignis = ($n >= 10) ? 'CRASH' : null;
                if (abs($kurs - (float)$d['kurs']) >= 0.005 || abs($anim - (float)$d['anim_kurs']) >= 0.005 || $crashEreignis !== null) {
                    $updateDrink->execute([$kurs, $anim, (int)$d['id']]);
                    boerse_kurszeile((int)$d['id'], $kurs, $anim, $crashEreignis);
                }
                $d['kurs'] = $kurs;
                $d['anim_kurs'] = $anim;
                continue;
            }

            $ereignis = null;
            $raster = boerse_raster($d);
            if ($S['modus'] === 'abendzyklus') {
                $stunden = max(0, ($jetzt - $zyklusStart) / 3600);
                $linie = min($basis * (1 + $S['anstieg'] / 100 * $stunden), $basis * $S['max_faktor']);
                $reversion = -$S['abkling'] * log(max(0.01, $kurs / max(0.1, $linie)));
                $noise = $S['sigma'] * (mt_rand(-100, 100) / 100);
                $kurs *= (1 + $reversion + $noise);

                if ($d['erholung_ts'] !== null && ($jetzt - (int)$d['erholung_ts']) <= 120 && $kurs < $linie) {
                    $kurs += ($linie - $kurs) * (1 - exp(-$S['intervall'] / 25));
                }
                if ($kurs >= $linie * 0.95 && (float)$d['kurs'] < $linie * 0.95) {
                    $ereignis = 'ERHOLUNG';
                }

                $tief = ($d['session_tief'] === null) ? null : (float)$d['session_tief'];
                $zielFuss = ($tief !== null) ? $tief * (1 + $S['tief_staffel'] / 100) : $minP;

                $versatzOffset = $drinkIdx * ($S['versatz'] * 60);
                $drinkIdx++;
                $intervallS = max(300, $S['crash_min'] * 60);
                $rel = $jetzt - $zyklusStart - $versatzOffset;
                $slot = (int)floor($rel / $intervallS);
                $lastSlot = ($d['crash_ts'] !== null) ? (int)floor(((int)$d['crash_ts'] - $zyklusStart - $versatzOffset) / $intervallS) : -1;

                if ($rel >= 0 && $slot > $lastSlot) {
                    $ziel = round(max($minP, $zielFuss, $kurs * $S['crash_faktor']), 2);
                    if ($ziel < $kurs) {
                        $startCrash->execute([$jetzt, $kurs, $ziel, $jetzt, (int)$d['id']]);
                        $d['crash_start'] = $jetzt;
                        $d['crash_start_kurs'] = $kurs;
                        $d['crash_ziel'] = $ziel;
                        continue;
                    }
                }
                if ($kurs / max(0.1, $linie) > $S['ueberhitz'] && mt_rand(1, 100) <= $S['ueberhitz_chance']) {
                    $ziel = round(max($minP, $zielFuss, $kurs * $S['crash_faktor']), 2);
                    if ($ziel < $kurs) {
                        $startCrash->execute([$jetzt, $kurs, $ziel, $jetzt, (int)$d['id']]);
                        $d['crash_start'] = $jetzt;
                        $d['crash_start_kurs'] = $kurs;
                        $d['crash_ziel'] = $ziel;
                        continue;
                    }
                }
                if ($tief !== null) $kurs = max($kurs, $tief);
            } else {
                $trend = $S['boost'] * log(1 + ($kaeufe / max($avg, 0.6)));
                $ratio = $kurs / $basis;
                $reversion = -$S['abkling'] * log(max(0.01, $ratio));
                $noise = $S['sigma'] * (mt_rand(-100, 100) / 100);

                $kurs *= (1 + $trend + $reversion + $noise);

                if ($ratio > $S['crash_schwelle'] && mt_rand(1, 100) <= $S['crash_chance']) {
                    $ziel = round(max($minP, $kurs * $S['crash_faktor']), 2);
                    if ($ziel < $kurs) {
                        $startCrash->execute([$jetzt, $kurs, $ziel, $jetzt, (int)$d['id']]);
                        $d['crash_start'] = $jetzt;
                        $d['crash_start_kurs'] = $kurs;
                        $d['crash_ziel'] = $ziel;
                        continue;
                    }
                }
                if ($kurs < $basis * (1 - $S['erholung_ab'])) {
                    $kurs += ($basis - $kurs) * (1 - exp(-$S['intervall'] / 40));
                    $kurs = min($basis, $kurs);
                    if ($kurs >= $basis * 0.95 && (float)$d['kurs'] < $basis * 0.95) {
                        $ereignis = 'ERHOLUNG';
                    }
                }
            }
            $kurs = boerse_rund(max($minP, min($basis * $S['max_faktor'], $kurs)), $raster);
            $kurs = max($minP, $kurs);
            if ($S['modus'] === 'abendzyklus' && $d['session_tief'] !== null) {
                $kurs = max($kurs, (float)$d['session_tief']);
            }

            $anchorAlt = (float)$d['kurs'];
            $band = $raster / 2;
            $anim = ($d['anim_kurs'] === null) ? $anchorAlt : (float)$d['anim_kurs'];
            if (abs($kurs - $anchorAlt) >= 0.005 || abs($anim - $kurs) > $band + 0.005) {
                $anim = $kurs;
            } else {
                $faktor = max(0.3, min(1.0, $S['intervall'] / 60));
                $anim = round($anim + ((mt_rand(0, 1) ? 1 : -1) * $band * 2 * (mt_rand(8, 20) / 100) * $faktor), 2);
                $anim = max($kurs - $band, min($kurs + $band, $anim));
            }

            if ($ereignis !== null || abs($kurs - $anchorAlt) >= 0.005 || abs($anim - $anchorAlt) >= 0.005) {
                $updateDrink->execute([$kurs, $anim, (int)$d['id']]);
                boerse_kurszeile((int)$d['id'], $kurs, $anim, $ereignis);
            }
            $d['kurs'] = $kurs;
            $d['anim_kurs'] = $anim;
        }
    }
    set_setting('boerse_letzter_tick', date('Y-m-d H:i:s', $jetzt));
}

function boerse_kaufen(int $userId, int $drinkId): array
{
    $st = db()->prepare('SELECT * FROM boerse_drinks WHERE id = ? AND aktiv = 1');
    $st->execute([$drinkId]);
    $d = $st->fetch();
    if (!$d) return ['ok' => false, 'error' => 'Getränk nicht verfügbar.'];
    $kurs = (float)$d['kurs'];
    $u = fetch_user($userId);
    if (!$u) return ['ok' => false, 'error' => 'Konto nicht gefunden.'];
    if ((float)$u['guthaben'] < $kurs) return ['ok' => false, 'error' => 'Nicht genug Guthaben.'];

    db()->prepare('INSERT INTO boerse_kaeufe (drink_id, user_id, preis, created_at) VALUES (?, ?, ?, ?)')
        ->execute([$drinkId, $userId, $kurs, date('Y-m-d H:i:s')]);
    $neu = adjust_balance($userId, -$kurs, 'boerse_kauf', 'Börsencrash: ' . $d['name']);

    $S = boerse_settings();
    if ($S['modus'] === 'abendzyklus') {
        $neuerKurs = round($kurs * (1 + $S['kauf_impact'] / 100), 2);
        if ($d['session_tief'] !== null && $kurs <= (float)$d['session_tief'] * 1.06) {
            db()->prepare('UPDATE boerse_drinks SET erholung_ts = ? WHERE id = ?')->execute([time(), $drinkId]);
        }
    } else {
        $neuerKurs = $kurs * (1 + $S['boost']);
    }
    $neuerKurs = boerse_rund(max((float)$d['min_preis'], min((float)$d['basispreis'] * $S['max_faktor'], max($kurs, $neuerKurs))), boerse_raster($d));
    $neuerKurs = max((float)$d['min_preis'], $neuerKurs);
    db()->prepare('UPDATE boerse_drinks SET kurs = ?, anim_kurs = ? WHERE id = ?')->execute([$neuerKurs, $neuerKurs, $drinkId]);
    boerse_kurszeile($drinkId, $neuerKurs, $neuerKurs, 'KAUF');

    return ['ok' => true, 'kurs' => $kurs, 'neuer_kurs' => $neuerKurs, 'guthaben' => $neu];
}

function boerse_ereignis(int $drinkId, string $art): bool
{
    $faktoren = ['happyhour' => 0.8, 'boom' => 1.25];
    $st = db()->prepare('SELECT * FROM boerse_drinks WHERE id = ?');
    $st->execute([$drinkId]);
    $d = $st->fetch();
    if (!$d) return false;
    $S = boerse_settings();
    $kurs = (float)$d['kurs'];
    if ($art === 'crash') {
        $ziel = round(max((float)$d['min_preis'], $kurs * $S['crash_faktor']), 2);
        if ($S['modus'] === 'abendzyklus' && $d['session_tief'] !== null) {
            $ziel = max($ziel, (float)$d['session_tief'] * (1 + $S['tief_staffel'] / 100));
        }
        $ziel = round(min($kurs, $ziel), 2);
        if ($ziel >= $kurs) return false;
        db()->prepare('UPDATE boerse_drinks SET crash_start = ?, crash_start_kurs = ?, crash_ziel = ?, crash_ts = ?, erholung_ts = NULL WHERE id = ?')
            ->execute([time(), $kurs, $ziel, time(), $drinkId]);
        return true;
    }
    if (!isset($faktoren[$art])) return false;
    $kurs = $kurs * $faktoren[$art];
    $kurs = boerse_rund(max((float)$d['min_preis'], min((float)$d['basispreis'] * $S['max_faktor'], $kurs)), boerse_raster($d));
    $kurs = max((float)$d['min_preis'], $kurs);
    db()->prepare('UPDATE boerse_drinks SET kurs = ?, anim_kurs = ? WHERE id = ?')->execute([$kurs, $kurs, $drinkId]);
    boerse_kurszeile($drinkId, $kurs, $kurs, strtoupper($art));
    return true;
}

function boerse_beamer_design(): array
{
    $hex = function (string $key, string $default): string {
        $v = (string)boerse_setting($key, $default);
        return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : $default;
    };
    $zahl = function (string $key, float $min, float $max, float $default): float {
        $v = (float)boerse_setting($key, (string)$default);
        return max($min, min($max, $v));
    };
    $label = (string)boerse_setting('boerse_beamer_label', 'auto');
    if (!in_array($label, ['auto', '1', '5', '15'], true)) {
        $label = 'auto';
    }
    return [
        'chart_typ' => boerse_setting('boerse_beamer_chart_typ', 'linie') === 'kerzen' ? 'kerzen' : 'linie',
        'kerzen' => (int)$zahl('boerse_beamer_kerzen', 8, 40, 15),
        'badge' => boerse_setting('boerse_beamer_badge', '1') === '1',
        'badge_alpha' => (int)$zahl('boerse_beamer_badge_alpha', 0, 100, 100),
        'textfarbe' => $hex('boerse_beamer_textfarbe', '#FFFFFF'),
        'achsenfarbe' => $hex('boerse_beamer_achsenfarbe', '#9aa3b2'),
        'flash_sek' => (int)$zahl('boerse_beamer_flash', 0, 30, 5),
        'abstrahl_px' => (int)$zahl('boerse_beamer_abstrahl', 0, 200, 60),
        'label_min' => $label,
        'px_x' => (int)$zahl('boerse_beamer_px_x', 8, 40, 14),
        'px_y' => (int)$zahl('boerse_beamer_px_y', 8, 40, 14),
        'px_badge' => (int)$zahl('boerse_beamer_px_badge', 10, 48, 20),
        'px_titel' => (int)$zahl('boerse_beamer_px_titel', 12, 64, 28),
        'px_preis' => (int)$zahl('boerse_beamer_px_preis', 12, 56, 22),
        'px_delta' => (int)$zahl('boerse_beamer_px_delta', 10, 48, 18),
        'px_prozent' => (int)$zahl('boerse_beamer_px_prozent', 10, 48, 18),
        'prozent' => boerse_setting('boerse_beamer_prozent', '1') === '1',
        'titel' => trim((string)boerse_setting('boerse_beamer_titel', '📈 Börsencrash – Live')),
        'zeitfenster' => in_array((int)$zahl('boerse_beamer_zeitfenster', 15, 60, 30), [15, 30, 45, 60], true)
            ? (int)$zahl('boerse_beamer_zeitfenster', 15, 60, 30) : 30,
    ];
}

function boerse_raster(?array $d): float
{
    $r = (float)($d['raster'] ?? 0.5);
    return in_array($r, [0.01, 0.05, 0.1, 0.5], true) ? $r : 0.5;
}

function boerse_rund(float $kurs, float $raster): float
{
    return round(round($kurs / $raster) * $raster, 2);
}

function boerse_kurszeile(int $drinkId, float $kurs, float $anim, ?string $ereignis): void
{
    db()->prepare('INSERT INTO boerse_kurse (drink_id, kurs, anim, ereignis, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$drinkId, $kurs, $anim, $ereignis, date('Y-m-d H:i:s')]);
}

function boerse_history(int $drinkId, int $limit = 30): array
{
    $st = db()->prepare('SELECT kurs, ereignis, created_at FROM boerse_kurse WHERE drink_id = ? ORDER BY id DESC LIMIT ' . (int)$limit);
    $st->execute([$drinkId]);
    return array_reverse($st->fetchAll());
}

/* ================= Umfragen ================= */

function umfrage_intervall(): int
{
    return max(1, min(50, (int)boerse_setting('umfrage_intervall', 1)));
}

function umfrage_anzahl(): int
{
    return max(1, min(5, (int)boerse_setting('umfrage_anzahl', 2)));
}

function loot_anim_aktiv(): bool
{
    return boerse_setting('loot_anim', '1') === '1';
}

/* ================= Sperren ================= */

function sperre_aktiv(?array $u): ?array
{
    if (!$u || empty($u['sperre_bis'])) return null;
    if (strtotime((string)$u['sperre_bis']) <= time()) return null;
    return ['bis' => (string)$u['sperre_bis'], 'grund' => (string)($u['sperre_grund'] ?? '')];
}

function sperre_rest_text(string $bis): string
{
    $rest = max(0, strtotime($bis) - time());
    $tage = (int)floor($rest / 86400);
    $std = (int)floor(($rest % 86400) / 3600);
    $min = (int)floor(($rest % 3600) / 60);
    if ($tage > 0) return $tage . ' Tage, ' . $std . ' Std.';
    if ($std > 0) return $std . ' Std., ' . $min . ' Min.';
    return $min . ' Min.';
}

/* ================= Tickets ================= */

function ticket_nachkauf_modus(): string
{
    $m = boerse_setting('ticket_nachkauf', 'guthaben');
    return in_array($m, ['guthaben', 'kasse'], true) ? $m : 'guthaben';
}

function ticket_typen_fuer_event(?int $eventId, ?array $u = null): array
{
    if ($eventId) {
        $st = db()->prepare('SELECT * FROM ticket_typen WHERE aktiv = 1 AND (event_id = ? OR event_id IS NULL) ORDER BY preis ASC');
        $st->execute([$eventId]);
    } else {
        $st = db()->query('SELECT * FROM ticket_typen WHERE aktiv = 1 AND event_id IS NULL ORDER BY preis ASC');
    }
    if (!$u) return $st->fetchAll();
    $out = [];
    foreach ($st->fetchAll() as $t) {
        $g = $t['ziel_geschlecht'] ?? 'alle';
        if ($g !== 'alle' && $g !== $u['geschlecht']) continue;
        $alter = (int)age($u['geburtsdatum']);
        if ($alter < (int)($t['ziel_alter_min'] ?? 14) || $alter > (int)($t['ziel_alter_max'] ?? 99)) continue;
        $out[] = $t;
    }
    return $out;
}

function ticket_hoechstpreis(?int $eventId, ?array $u = null): float
{
    $max = 0.0;
    foreach (ticket_typen_fuer_event($eventId, $u) as $t) {
        $max = max($max, (float)$t['preis']);
    }
    return $max;
}

function ticket_kaufen(array $u, int $typId): array
{
    $st = db()->prepare('SELECT * FROM ticket_typen WHERE id = ? AND aktiv = 1');
    $st->execute([$typId]);
    $typ = $st->fetch();
    if (!$typ) return ['ok' => false, 'error' => 'Ticket-Typ nicht verfügbar.'];
    $g = $typ['ziel_geschlecht'] ?? 'alle';
    if ($g !== 'alle' && $g !== $u['geschlecht']) return ['ok' => false, 'error' => 'Dieses Ticket gilt nicht für deine Zielgruppe.'];
    $alter = (int)age($u['geburtsdatum']);
    if ($alter < (int)($typ['ziel_alter_min'] ?? 14) || $alter > (int)($typ['ziel_alter_max'] ?? 99)) {
        return ['ok' => false, 'error' => 'Dieses Ticket gilt nicht für deine Zielgruppe.'];
    }
    $preis = (float)$typ['preis'];
    if ((float)$u['guthaben'] < $preis) return ['ok' => false, 'error' => 'Nicht genug Guthaben (' . money((float)$u['guthaben']) . '). Lade es unter "Guthaben" auf.'];

    $token = new_qr_token();
    db()->prepare('INSERT INTO tickets (user_id, event_id, typ_id, preis_bezahlt, status, qr_token, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([(int)$u['id'], $typ['event_id'] !== null ? (int)$typ['event_id'] : null, $typId, $preis, 'gueltig', $token, date('Y-m-d H:i:s')]);
    $tid = (int)db()->lastInsertId();
    adjust_balance((int)$u['id'], -$preis, 'ticket_kauf', 'Ticket "' . $typ['name'] . '" (#' . $tid . ')');
    notify((int)$u['id'], 'ticket', '🎟️ Ticket "' . $typ['name'] . '" gekauft (' . money($preis) . '). Dein QR liegt unter Bezahlen.', 'qr.php');
    return ['ok' => true, 'ticket_id' => $tid, 'name' => $typ['name'], 'preis' => $preis];
}

function tickets_meine(int $userId): array
{
    $st = db()->prepare('SELECT t.*, tt.name AS typ_name, tt.einlass_bis, e.titel AS event_titel, e.datum AS event_datum
        FROM tickets t LEFT JOIN ticket_typen tt ON tt.id = t.typ_id LEFT JOIN events e ON e.id = t.event_id
        WHERE t.user_id = ? ORDER BY t.id DESC');
    $st->execute([$userId]);
    return $st->fetchAll();
}

/* ================= Geburtstags-Paket ================= */

function geburtstag_settings(): array
{
    $art = boerse_setting('geb_gueltigkeit', 'monatsende');
    if (!in_array($art, ['monatsende', 'tage', 'events'], true)) $art = 'monatsende';
    $modus = boerse_setting('geb_nicht_erfuellt', 'zahlen');
    return [
        'aktiv' => (int)boerse_setting('geb_aktiv', 1) === 1,
        'personen' => max(1, (int)boerse_setting('geb_personen', 5)),
        'gueltigkeit_art' => $art,
        'gueltigkeit_wert' => max(1, (int)boerse_setting('geb_gueltigkeit_wert', 3)),
        'einladen_min' => max(1, (int)boerse_setting('geb_einladen_min', 5)),
        'annahme_tage' => max(1, (int)boerse_setting('geb_annahme_tage', 7)),
        'checkin_min' => max(1, (int)boerse_setting('geb_checkin_min', 3)),
        'nicht_erfuellt' => in_array($modus, ['zahlen', 'gueltig'], true) ? $modus : 'zahlen',
        'geschenk_aktiv' => (int)boerse_setting('geb_geschenk_aktiv', 1) === 1,
        'geschenk' => boerse_setting('geb_geschenk', "🍾 1 Flasche Sekt für die Gruppe"),
    ];
}

function hat_geburtstag_heute(array $u): bool
{
    return date('m-d', strtotime((string)$u['geburtsdatum'])) === date('m-d');
}

function geburtstag_gueltig_bis(array $S): string
{
    if ($S['gueltigkeit_art'] === 'tage') {
        return date('Y-m-d 23:59:59', time() + $S['gueltigkeit_wert'] * 86400);
    }
    if ($S['gueltigkeit_art'] === 'events') {
        $events = db()->query('SELECT datum FROM events WHERE datum >= ' . (DB_DRIVER === 'mysql' ? 'CURDATE()' : "date('now','localtime')") . ' ORDER BY datum ASC LIMIT ' . (int)$S['gueltigkeit_wert'])->fetchAll();
        if ($events) {
            return date('Y-m-d 23:59:59', strtotime((string)$events[count($events) - 1]['datum']));
        }
    }
    return date('Y-m-t 23:59:59');
}

function geburtstag_paket_offen(int $userId): ?array
{
    $st = db()->prepare("SELECT p.*, e.titel AS event_titel, e.datum AS event_datum
        FROM geburtstag_pakete p LEFT JOIN events e ON e.id = p.event_id
        WHERE p.user_id = ? AND p.status IN ('offen', 'bestaetigt') ORDER BY p.id DESC LIMIT 1");
    $st->execute([$userId]);
    $r = $st->fetch();
    return $r ?: null;
}

function geburtstag_paket_fuer_user(int $userId): ?array
{
    $st = db()->prepare("SELECT p.*, g.status AS gast_status, g.id AS gast_id, e.titel AS event_titel, e.datum AS event_datum,
        b.vorname AS kind_vorname, b.username AS kind_username
        FROM geburtstag_pakete p
        LEFT JOIN geburtstag_gaeste g ON g.paket_id = p.id AND g.user_id = ?
        LEFT JOIN events e ON e.id = p.event_id
        LEFT JOIN users b ON b.id = p.user_id
        WHERE (p.user_id = ? OR g.user_id = ?) AND p.status IN ('offen', 'bestaetigt')
        ORDER BY p.id DESC LIMIT 1");
    $st->execute([$userId, $userId, $userId]);
    $r = $st->fetch();
    if (!$r) return null;
    $r['rolle'] = (int)$r['user_id'] === $userId ? 'kind' : 'gast';
    return $r;
}

function geburtstag_gaeste(int $paketId): array
{
    $st = db()->prepare("SELECT g.*, u.vorname, u.username, u.geschlecht, u.geburtsdatum
        FROM geburtstag_gaeste g JOIN users u ON u.id = g.user_id
        WHERE g.paket_id = ? ORDER BY g.id ASC");
    $st->execute([$paketId]);
    return $st->fetchAll();
}

function geburtstag_paket_buchen(array $u, int $eventId): array
{
    $S = geburtstag_settings();
    if (!$S['aktiv']) return ['ok' => false, 'error' => 'Das Geburtstags-Paket ist gerade deaktiviert.'];
    if (geburtstag_paket_offen((int)$u['id'])) return ['ok' => false, 'error' => 'Du hast bereits ein aktives Geburtstags-Paket.'];
    $st = db()->prepare('SELECT * FROM events WHERE id = ?');
    $st->execute([$eventId]);
    if (!$st->fetch()) return ['ok' => false, 'error' => 'Bitte ein Event auswählen.'];
    $token = new_qr_token();
    db()->prepare('INSERT INTO geburtstag_pakete (user_id, event_id, status, qr_token, gueltig_bis, erstellt_am) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([(int)$u['id'], $eventId, 'offen', $token, geburtstag_gueltig_bis($S), date('Y-m-d H:i:s')]);
    notify((int)$u['id'], 'geburtstag', "🎂 Dein Geburtstags-Paket ist gebucht! Lade jetzt Freunde hinzu und checkt zusammen ein.");
    return ['ok' => true];
}

function geburtstag_suche(string $begriff): ?array
{
    $begriff = trim($begriff);
    if ($begriff === '') return null;
    $st = db()->prepare('SELECT id, username, vorname, nachname, geschlecht, geburtsdatum FROM users WHERE username = ? LIMIT 1');
    $st->execute([$begriff]);
    $r = $st->fetch();
    if ($r) return $r;
    $st = db()->prepare('SELECT id, username, vorname, nachname, geschlecht, geburtsdatum FROM users WHERE username LIKE ? AND is_admin = 0 ORDER BY username LIMIT 5');
    $st->execute([$begriff . '%']);
    return $st->fetchAll() ?: null;
}

function geburtstag_annahme_rest(array $gast, array $S): int
{
    $ende = strtotime((string)$gast['created_at']) + $S['annahme_tage'] * 86400;
    return (int)floor(max(0, $ende - time()) / 86400);
}

function schranke_aktiv(): bool
{
    return boerse_setting('schranke_aktiv', '0') === '1';
}

function schranke_zonen(): array
{
    $roh = trim((string)boerse_setting('schranke_zonen', 'Kasse, Dancefloor, Balkon, WC, Biergarten, Eingang'));
    if ($roh === '') return [];
    $zonen = array_values(array_filter(array_map('trim', explode(',', $roh)), fn($z) => $z !== ''));
    return $zonen ?: [];
}

function stoerung_melden(string $zone): array
{
    $zonen = schranke_zonen();
    if (!in_array($zone, $zonen, true)) {
        return ['ok' => false, 'msg' => 'Unbekannte Zone.'];
    }
    $letzter = $_SESSION['stoerung_last'] ?? 0;
    if (time() - (int)$letzter < 120) {
        $rest = 120 - (time() - (int)$letzter);
        return ['ok' => false, 'msg' => 'Danke, deine Meldung ist bereits eingegangen. Nächste Meldung möglich in ' . $rest . ' Sekunden.'];
    }
    db()->prepare('INSERT INTO stoerungen (zone, erstellt_am) VALUES (?, ?)')->execute([$zone, date('Y-m-d H:i:s')]);
    $_SESSION['stoerung_last'] = time();
    return ['ok' => true, 'msg' => '🚨 Meldung für Zone "' . $zone . '" wurde anonym erfasst. Danke!'];
}

function checkout_erfassen(int $userId): bool
{
    $u = fetch_user($userId);
    if (!$u) return false;
    db()->prepare('INSERT INTO checkouts (user_id, event_id, erstellt_am) VALUES (?, NULL, ?)')->execute([$userId, date('Y-m-d H:i:s')]);
    return true;
}

function noch_im_haus(): array
{
    $heute = date('Y-m-d');
    $st = db()->prepare("SELECT t.user_id, t.checkin_am, tt.name AS typ_name, u.vorname, u.nachname, u.username, u.geschlecht, u.geburtsdatum, u.plz, u.ort, u.strasse, u.hausnummer
        FROM tickets t LEFT JOIN ticket_typen tt ON tt.id = t.typ_id JOIN users u ON u.id = t.user_id
        WHERE t.status = 'eingeloest' AND t.checkin_am >= ?");
    $st->execute([$heute . ' 00:00:00']);
    $drin = [];
    foreach ($st->fetchAll() as $row) {
        $drin[(int)$row['user_id']] = $row;
    }
    $st = db()->prepare('SELECT DISTINCT user_id FROM checkouts WHERE erstellt_am >= ?');
    $st->execute([$heute . ' 00:00:00']);
    foreach ($st->fetchAll() as $row) {
        unset($drin[(int)$row['user_id']]);
    }
    ksort($drin);
    return array_values($drin);
}

function stoerung_cluster(int $minuten = 120): array
{
    $st = db()->prepare("SELECT zone, COUNT(*) AS c FROM stoerungen WHERE erstellt_am >= ? GROUP BY zone ORDER BY c DESC");
    $st->execute([date('Y-m-d H:i:s', time() - $minuten * 60)]);
    return $st->fetchAll();
}

function stoerung_slots_heute(): array
{
    $st = db()->prepare("SELECT zone, substr(erstellt_am, 12, 2) AS stunde, CAST(substr(erstellt_am, 15, 1) AS INTEGER) / 3 AS drittel, COUNT(*) AS c
        FROM stoerungen WHERE erstellt_am >= ?
        GROUP BY zone, stunde, drittel ORDER BY stunde, zone");
    $st->execute([date('Y-m-d 00:00:00')]);
    return $st->fetchAll();
}

function aktion_view_speichern(int $aktionId, int $userId): void
{
    db()->prepare('INSERT INTO aktion_views (aktion_id, user_id, angezeigt_am) VALUES (?, ?, ?)')->execute([$aktionId, $userId, date('Y-m-d H:i:s')]);
}

/* ================= Partytaxi ================= */

function taxi_settings(): array
{
    return [
        'aktiv' => boerse_setting('taxi_aktiv', '0') === '1',
        'hin_von' => boerse_setting('taxi_hin_von', '20:00'),
        'hin_bis' => boerse_setting('taxi_hin_bis', '23:00'),
        'rueck_von' => boerse_setting('taxi_rueck_von', '23:00'),
        'rueck_bis' => boerse_setting('taxi_rueck_bis', '04:00'),
        'slot_min' => max(15, min(120, (int)boerse_setting('taxi_slot_min', 30))),
        'grund_taxi' => (float)boerse_setting('taxi_grund_taxi', 5.70),
        'grund_bus' => (float)boerse_setting('taxi_grund_bus', 12.00),
        'km_preis' => (float)boerse_setting('taxi_km_preis', 2.20),
        'nachtzuschlag' => (float)boerse_setting('taxi_nachtzuschlag', 2.50),
        'plaetze_taxi' => max(1, (int)boerse_setting('taxi_plaetze_taxi', 4)),
        'plaetze_bus' => max(2, (int)boerse_setting('taxi_plaetze_bus', 8)),
        'rundung' => boerse_setting('taxi_rundung', '50cent') === '5cent' ? 0.05 : 0.50,
        'min_preis' => (float)boerse_setting('taxi_min_preis', 6.00),
        'storno_frist_h' => max(0, (int)boerse_setting('taxi_storno_frist_h', 6)),
        'storno_gebuehr' => (float)boerse_setting('taxi_storno_gebuehr', 5.00),
        'min_teilnehmer' => max(1, (int)boerse_setting('taxi_min_teilnehmer', 5)),
        'mindest_modus' => boerse_setting('taxi_mindest_modus', 'storno') === 'club' ? 'club' : 'storno',
        'plz_liste' => trim((string)boerse_setting('taxi_plz_liste', '84164, 84160, 84168, 84171, 84172, 84177, 84180, 84184, 84186, 84189, 94405, 94419, 94424, 94428, 94431, 94436, 94437, 94439, 94454, 94469, 94481, 94486, 94491, 94496, 94499')),
        'alter_min' => max(14, (int)boerse_setting('taxi_alter_min', 18)),
        'alter_max' => min(99, (int)boerse_setting('taxi_alter_max', 27)),
    ];
}

function taxi_5050_berechtigt(array $u, array $S = null): bool
{
    $S = $S ?: taxi_settings();
    if (!(int)$u['taxi_5050']) return false;
    $alter = (int)age($u['geburtsdatum']);
    if ($alter < $S['alter_min'] || $alter > $S['alter_max']) return false;
    $plz = trim((string)$u['plz']);
    if ($plz === '') return false;
    foreach (preg_split('/[\s,;]+/', $S['plz_liste']) as $ok) {
        if ($ok !== '' && $ok === $plz) return true;
    }
    return false;
}

function taxi_slots(string $richtung, array $S): array
{
    $slots = [];
    $von = $richtung === 'hin' ? $S['hin_von'] : $S['rueck_von'];
    $bis = $richtung === 'hin' ? $S['hin_bis'] : $S['rueck_bis'];
    $start = strtotime(date('Y-m-d ') . $von);
    $ende = strtotime(date('Y-m-d ') . $bis);
    if ($ende <= $start) $ende = strtotime(date('Y-m-d ') . $bis . ' +1 day');
    for ($t = $start; $t < $ende; $t += $S['slot_min'] * 60) {
        $slots[] = date('H:i', $t);
    }
    return $slots;
}

function taxi_route_km(array $punkte): array
{
    if (count($punkte) < 2) return [0.0, false];
    $url = 'https://router.project-osrm.org/trip/v1/driving/' . implode(';', array_map(fn($p) => round((float)$p['lng'], 6) . ',' . round((float)$p['lat'], 6), $punkte)) . '?roundtrip=true&source=first';
    $ctx = stream_context_create(['http' => ['timeout' => 4]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw !== false) {
        $d = json_decode($raw, true);
        if (($d['code'] ?? '') === 'Ok' && isset($d['trips'][0]['distance'])) {
            return [round((float)$d['trips'][0]['distance'] / 1000, 1), true];
        }
    }
    $rest = $punkte;
    $aktuell = array_shift($rest);
    $km = 0.0;
    while ($rest) {
        $best = null;
        $bestD = PHP_FLOAT_MAX;
        foreach ($rest as $i => $p) {
            $d = haversine_km((float)$aktuell['lat'], (float)$aktuell['lng'], (float)$p['lat'], (float)$p['lng']);
            if ($d < $bestD) { $bestD = $d; $best = $i; }
        }
        $km += $bestD;
        $aktuell = $rest[$best];
        unset($rest[$best]);
        $rest = array_values($rest);
    }
    return [round($km * 1.3, 1), false];
}

function taxi_fahrkosten(float $km, int $plaetze, string $slotUhr, array $S): float
{
    $bus = $plaetze > $S['plaetze_taxi'];
    $kosten = $bus ? $S['grund_bus'] : $S['grund_taxi'];
    $kosten += $km * $S['km_preis'];
    $h = (int)substr($slotUhr, 0, 2);
    if ($h >= 23 || $h < 5) $kosten += $S['nachtzuschlag'];
    return round($kosten, 2);
}

function taxi_tour_buchen(array $u, string $richtung, string $slotUhr, int $zusatz, array $S): array
{
    if (!$S['aktiv']) return ['ok' => false, 'msg' => 'Das Partytaxi ist gerade nicht aktiv.'];
    if (!in_array($richtung, ['hin', 'rueck'], true)) return ['ok' => false, 'msg' => 'Ungültige Richtung.'];
    if (!in_array($slotUhr, taxi_slots($richtung, $S), true)) return ['ok' => false, 'msg' => 'Ungültiger Zeitkorridor.'];
    $zusatz = max(0, min(7, $zusatz));
    $personen = 1 + $zusatz;
    if ((float)$u['guthaben'] < $S['min_preis']) return ['ok' => false, 'msg' => 'Dein Guthaben reicht nicht (mindestens ' . money($S['min_preis']) . ' nötig). Lade zuerst auf.'];

    $loc = event_location();
    $tag = date('Y-m-d');
    $slotStart = $tag . ' ' . $slotUhr . ':00';
    if ($richtung === 'rueck' && $S['rueck_bis'] < $S['rueck_von'] && $slotUhr < '05:00') {
        $slotStart = date('Y-m-d H:i:s', strtotime($slotStart . ' +1 day'));
    }
    $st = db()->prepare("SELECT * FROM taxi_touren WHERE richtung = ? AND slot_start = ? AND status IN ('offen','bestaetigt')");
    $st->execute([$richtung, $slotStart]);
    $tour = $st->fetch();
    if (!$tour) {
        db()->prepare('INSERT INTO taxi_touren (event_id, richtung, slot_start, status) VALUES (NULL, ?, ?, ?)')
            ->execute([$richtung, $slotStart, 'offen']);
        $tourId = (int)db()->lastInsertId();
        $st = db()->prepare('SELECT * FROM taxi_touren WHERE id = ?');
        $st->execute([$tourId]);
        $tour = $st->fetch();
    }

    $buchungen = taxi_buchungen_fuer_tour((int)$tour['id']);
    $plaetzeBelegt = array_sum(array_map(fn($b) => (int)$b['personen'], $buchungen));
    $plaetzeMax = $plaetzeBelegt + $personen > $S['plaetze_taxi'] ? $S['plaetze_bus'] : $S['plaetze_taxi'];
    if ($plaetzeBelegt + $personen > $S['plaetze_bus']) {
        return ['ok' => false, 'msg' => 'Für diesen Korridor ist der Shuttle voll (' . $S['plaetze_bus'] . ' Plätze).'];
    }

    $punkte = [['lat' => $loc['lat'], 'lng' => $loc['lng']]];
    foreach ($buchungen as $b) {
        $punkte[] = ['lat' => (float)$b['lat'], 'lng' => (float)$b['lng']];
    }
    $punkte[] = ['lat' => (float)$u['lat'], 'lng' => (float)$u['lng']];
    [$km, $echt] = taxi_route_km($punkte);
    $kosten = taxi_fahrkosten($km, $plaetzeMax, $slotUhr, $S);

    $plaetzeNeu = $plaetzeBelegt + $personen;
    $proSitz = max($S['min_preis'], ceil(($kosten / $plaetzeNeu) / $S['rundung']) * $S['rundung']);
    $preis = round($proSitz * $personen, 2);

    $berechtigt = taxi_5050_berechtigt($u, $S) ? 1 : 0;

    db()->prepare('UPDATE taxi_touren SET km = ?, kosten = ? WHERE id = ?')->execute([$km, $kosten, (int)$tour['id']]);
    db()->prepare('INSERT INTO taxi_buchungen (tour_id, user_id, personen, preis, status, berechtigt_5050) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([(int)$tour['id'], (int)$u['id'], $personen, $preis, 'gebucht', $berechtigt]);
    adjust_balance((int)$u['id'], -$preis, 'taxi_reserviert', 'Partytaxi ' . ($richtung === 'hin' ? 'Hinfahrt' : 'Rückfahrt') . ' ' . $slotUhr . ' (' . ($echt ? 'Route' : 'Schätzung') . ')');

    $preisKontext = $plaetzeBelegt > 0 ? ' Preis kann sich durch spätere Mitfahrer nur verringern.' : ' Voraussichtlicher Preis – er kann sich bei mehr Mitfahrern nur verringern.';
    return ['ok' => true, 'msg' => '🚕 Gebucht: ' . ($richtung === 'hin' ? 'Hinfahrt' : 'Rückfahrt') . ' ' . $slotUhr . ' Uhr für ' . $personen . ' Person(en) – ' . money($preis) . ' reserviert.' . ($berechtigt ? ' 50/50-Berechtigung erkannt: nach der Fahrt bekommst du 50 % zurück (nach Bestätigung).' : '') . $preisKontext];
}

function taxi_buchungen_fuer_tour(int $tourId): array
{
    $st = db()->prepare("SELECT b.*, u.vorname, u.nachname, u.username, u.plz, u.ort, u.lat, u.lng
        FROM taxi_buchungen b JOIN users u ON u.id = b.user_id
        WHERE b.tour_id = ? AND b.status IN ('gebucht','abgerechnet') ORDER BY b.id ASC");
    $st->execute([$tourId]);
    return $st->fetchAll();
}

function taxi_preise_aktualisieren(int $tourId, array $S = null): void
{
    $S = $S ?: taxi_settings();
    $st = db()->prepare("SELECT * FROM taxi_touren WHERE id = ? AND status IN ('offen','bestaetigt')");
    $st->execute([$tourId]);
    $tour = $st->fetch();
    if (!$tour) return;
    $buchungen = taxi_buchungen_fuer_tour($tourId);
    if (!$buchungen) return;
    $loc = event_location();
    $plaetze = array_sum(array_map(fn($b) => (int)$b['personen'], $buchungen));
    $punkte = [['lat' => $loc['lat'], 'lng' => $loc['lng']]];
    foreach ($buchungen as $b) {
        $punkte[] = ['lat' => (float)$b['lat'], 'lng' => (float)$b['lng']];
    }
    [$km, $echt] = taxi_route_km($punkte);
    $kosten = taxi_fahrkosten($km, $plaetze > $S['plaetze_taxi'] ? $plaetze : min($plaetze, $S['plaetze_taxi']), date('H:i', strtotime((string)$tour['slot_start'])), $S);
    db()->prepare('UPDATE taxi_touren SET km = ?, kosten = ? WHERE id = ?')->execute([$km, $kosten, $tourId]);
    $proSitz = max($S['min_preis'], ceil(($kosten / $plaetze) / $S['rundung']) * $S['rundung']);
    foreach ($buchungen as $b) {
        $neu = round($proSitz * (int)$b['personen'], 2);
        if ($neu < (float)$b['preis'] - 0.004) {
            $diff = round((float)$b['preis'] - $neu, 2);
            adjust_balance((int)$b['user_id'], $diff, 'taxi_erstattung', 'Preis-Verringerung Partytaxi-Tour #' . $tourId . ' (neue Mitfahrer)');
            db()->prepare('UPDATE taxi_buchungen SET preis = ? WHERE id = ?')->execute([$neu, (int)$b['id']]);
        }
    }
}

function taxi_buchung_stornieren(int $buchungId, int $userId, array $S = null): array
{
    $S = $S ?: taxi_settings();
    $st = db()->prepare("SELECT b.*, t.slot_start, t.richtung, t.status AS tour_status FROM taxi_buchungen b JOIN taxi_touren t ON t.id = b.tour_id WHERE b.id = ? AND b.user_id = ? AND b.status = 'gebucht'");
    $st->execute([$buchungId, $userId]);
    $b = $st->fetch();
    if (!$b) return ['ok' => false, 'msg' => 'Buchung nicht gefunden oder bereits storniert.'];
    if ($b['tour_status'] === 'abgerechnet') return ['ok' => false, 'msg' => 'Die Tour ist bereits abgerechnet – Storno nicht mehr möglich.'];

    $frist = strtotime((string)$b['slot_start']) - $S['storno_frist_h'] * 3600;
    $gebuhr = time() < $frist ? 0.0 : $S['storno_gebuehr'];
    $rueck = max(0.0, round((float)$b['preis'] - $gebuhr, 2));
    db()->prepare("UPDATE taxi_buchungen SET status = 'storniert', storno_gebuehr = ? WHERE id = ?")->execute([$gebuhr, $buchungId]);
    if ($rueck > 0) {
        adjust_balance((int)$b['user_id'], $rueck, 'taxi_storno', 'Storno Partytaxi (Gebühr ' . money($gebuhr) . ')');
    }
    taxi_preise_aktualisieren((int)$b['tour_id'], $S);
    return ['ok' => true, 'msg' => $gebuhr > 0
        ? 'Storno innerhalb der Frist versäumt: ' . money($gebuhr) . ' Gebühr, ' . money($rueck) . ' zurückgebucht.'
        : 'Kostenlos storniert: ' . money($rueck) . ' zurück auf dein Konto.'];
}

function taxi_5050_erstattung(int $buchungId, array $S = null): array
{
    $S = $S ?: taxi_settings();
    $st = db()->prepare("SELECT b.* FROM taxi_buchungen b WHERE b.id = ? AND b.status IN ('gebucht','abgerechnet')");
    $st->execute([$buchungId]);
    $b = $st->fetch();
    if (!$b) return ['ok' => false, 'msg' => 'Buchung nicht gefunden.'];
    if (!(int)$b['berechtigt_5050']) return ['ok' => false, 'msg' => 'Keine 50/50-Berechtigung hinterlegt.'];
    if ((int)$b['erstattet_5050']) return ['ok' => false, 'msg' => '50/50 bereits erstattet.'];
    $rueck = round((float)$b['preis'] / 2, 2);
    db()->prepare('UPDATE taxi_buchungen SET erstattet_5050 = 1 WHERE id = ?')->execute([$buchungId]);
    adjust_balance((int)$b['user_id'], $rueck, 'taxi_5050', '50/50-Taxi-Erstattung (Landkreis)');
    return ['ok' => true, 'msg' => '50 % (' . money($rueck) . ') auf das Konto erstattet.'];
}

function bonus_settings(): array
{
    return [
        'aktiv' => boerse_setting('bonus_aktiv', '1') === '1',
        'p_besuch' => (int)boerse_setting('bonus_p_besuch', 10),
        'p_euro' => (int)boerse_setting('bonus_p_euro', 1),
        'p_taxi' => (int)boerse_setting('bonus_p_taxi', 15),
        'p_einladung' => (int)boerse_setting('bonus_p_einladung', 25),
        'p_aktion' => (int)boerse_setting('bonus_p_aktion', 5),
        'p_streak' => (int)boerse_setting('bonus_p_streak', 20),
        'streak_laenge' => max(2, (int)boerse_setting('bonus_streak_laenge', 3)),
        'startbonus' => (int)boerse_setting('bonus_startbonus', 0),
        'umsatz_limit' => (int)boerse_setting('bonus_umsatz_limit', 0),
        'verfall_monate' => (int)boerse_setting('bonus_verfall_monate', 12),
        'geschenk_schwelle' => (int)boerse_setting('bonus_geschenk_schwelle', 0),
        'geschenk_titel' => boerse_setting('bonus_geschenk_titel', 'Überraschungs-Geschenk'),
        'geschenk_typ' => boerse_setting('bonus_geschenk_typ', 'guthaben'),
        'geschenk_wert' => (float)boerse_setting('bonus_geschenk_wert', 3),
        'gold_tage' => max(1, (int)boerse_setting('bonus_gold_tage', 30)),
    ];
}

function bonus_verfall_grenze(?array $S = null): ?string
{
    $S = $S ?: bonus_settings();
    if ($S['verfall_monate'] <= 0) return null;
    return date('Y-m-d H:i:s', strtotime('-' . $S['verfall_monate'] . ' months'));
}

function bonus_stand(int $userId, ?array $S = null): int
{
    $S = $S ?: bonus_settings();
    $sql = 'SELECT COALESCE(SUM(punkte), 0) AS p FROM bonus_punkte WHERE user_id = ?';
    $args = [$userId];
    if ($grenze = bonus_verfall_grenze($S)) {
        $sql .= ' AND erstellt_am >= ?';
        $args[] = $grenze;
    }
    $st = db()->prepare($sql);
    $st->execute($args);
    return (int)$st->fetch()['p'];
}

function bonus_punkte_vergeben(int $userId, int $punkte, string $art, string $info = ''): void
{
    if ($punkte <= 0) return;
    db()->prepare('INSERT INTO bonus_punkte (user_id, punkte, art, info) VALUES (?, ?, ?, ?)')
        ->execute([$userId, $punkte, $art, $info !== '' ? $info : null]);
}

function bonus_zaehler(int $userId, ?string $grenze): array
{
    $sql = 'SELECT art, COUNT(*) AS n, COALESCE(SUM(punkte), 0) AS p FROM bonus_punkte WHERE user_id = ?';
    $args = [$userId];
    if ($grenze) {
        $sql .= ' AND erstellt_am >= ?';
        $args[] = $grenze;
    }
    $sql .= ' GROUP BY art';
    $st = db()->prepare($sql);
    $st->execute($args);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[$r['art']] = ['n' => (int)$r['n'], 'p' => (int)$r['p']];
    }
    return $out;
}

function bonus_info_text(string $art, ?string $info): string
{
    $prefix = $info !== null ? substr((string)$info, 0, 6) : '';
    if ($prefix === 'event:') {
        $eid = (int)substr((string)$info, 6);
        $st = db()->prepare('SELECT titel FROM events WHERE id = ?');
        $st->execute([$eid]);
        $t = $st->fetch();
        return 'Besuch: ' . ($t ? $t['titel'] : 'Event #' . $eid);
    }
    if ($prefix === 'tour:') return 'Partytaxi-Tour #' . (int)substr((string)$info, 5);
    if ($prefix === 'user:') return 'Freund eingeladen (Nutzer #' . (int)substr((string)$info, 5) . ')';
    if ($prefix === 'aktion:') {
        $aid = (int)substr((string)$info, 7);
        $st = db()->prepare('SELECT titel FROM aktionen WHERE id = ?');
        $st->execute([$aid]);
        $t = $st->fetch();
        return 'Gewinnspiel: ' . ($t ? $t['titel'] : '#' . $aid);
    }
    switch ($art) {
        case 'umsatz': return 'Umsatz an der Bar';
        case 'start': return 'Startbonus';
        case 'manuell': return $info !== null && $info !== '' ? (string)$info : 'Manuelle Anpassung';
        default: return $info !== null && $info !== '' ? (string)$info : $art;
    }
}

function bonus_checkin(int $userId, int $eventId): void
{
    $S = bonus_settings();
    if (!$S['aktiv']) return;
    $infoEvent = 'event:' . $eventId;
    $st = db()->prepare("SELECT COUNT(*) AS c FROM bonus_punkte WHERE user_id = ? AND art = 'besuch' AND info = ?");
    $st->execute([$userId, $infoEvent]);
    if ((int)$st->fetch()['c'] > 0) return;

    bonus_punkte_vergeben($userId, $S['p_besuch'], 'besuch', $infoEvent);
    if ($S['p_besuch'] > 0) {
        notify($userId, 'bonus', '⭐ +' . $S['p_besuch'] . ' Punkte für deinen Event-Besuch!', 'bonus.php');
    }

    if ($S['p_streak'] > 0) {
        $st = db()->prepare("SELECT info FROM bonus_punkte WHERE user_id = ? AND art = 'besuch'");
        $st->execute([$userId]);
        $besucht = [];
        foreach ($st->fetchAll() as $r) {
            $besucht[(int)substr((string)$r['info'], 6)] = true;
        }
        $folge = 0;
        $inStreak = false;
        foreach (db()->query('SELECT id FROM events ORDER BY datum ASC, id ASC')->fetchAll() as $e) {
            $eid = (int)$e['id'];
            if ($eid === $eventId) {
                $folge++;
                $inStreak = true;
                break;
            }
            if (isset($besucht[$eid])) {
                $folge++;
            } else {
                $folge = 0;
            }
        }
        if ($inStreak && $folge > 0 && $folge % $S['streak_laenge'] === 0) {
            bonus_punkte_vergeben($userId, $S['p_streak'], 'streak', $infoEvent);
            notify($userId, 'bonus', '🔥 ' . $folge . ' Events in Folge! +' . $S['p_streak'] . ' Bonus-Punkte.', 'bonus.php');
        }
    }
    bonus_geschenk_pruefen($userId, $S);
}

function bonus_umsatz(int $userId, float $betrag): void
{
    $S = bonus_settings();
    if (!$S['aktiv'] || $S['p_euro'] <= 0 || $betrag <= 0) return;
    $punkte = (int)floor($betrag * $S['p_euro']);
    if ($punkte <= 0) return;
    if ($S['umsatz_limit'] > 0) {
        $st = db()->prepare("SELECT COALESCE(SUM(punkte), 0) AS p FROM bonus_punkte WHERE user_id = ? AND art = 'umsatz' AND erstellt_am >= ?");
        $st->execute([$userId, date('Y-m-01 00:00:00')]);
        $rest = $S['umsatz_limit'] - (int)$st->fetch()['p'];
        if ($rest <= 0) return;
        $punkte = min($punkte, $rest);
    }
    bonus_punkte_vergeben($userId, $punkte, 'umsatz', 'Bar-Umsatz ' . number_format($betrag, 2, ',', '.') . ' €');
    bonus_geschenk_pruefen($userId, $S);
}

function bonus_taxi(int $userId, int $tourId): void
{
    $S = bonus_settings();
    if (!$S['aktiv'] || $S['p_taxi'] <= 0) return;
    $info = 'tour:' . $tourId;
    $st = db()->prepare("SELECT COUNT(*) AS c FROM bonus_punkte WHERE user_id = ? AND art = 'taxi' AND info = ?");
    $st->execute([$userId, $info]);
    if ((int)$st->fetch()['c'] > 0) return;
    bonus_punkte_vergeben($userId, $S['p_taxi'], 'taxi', $info);
    bonus_geschenk_pruefen($userId, $S);
}

function bonus_aktion(int $userId, int $aktionId): void
{
    $S = bonus_settings();
    if (!$S['aktiv'] || $S['p_aktion'] <= 0) return;
    $info = 'aktion:' . $aktionId;
    $st = db()->prepare("SELECT COUNT(*) AS c FROM bonus_punkte WHERE user_id = ? AND art = 'aktion' AND info = ?");
    $st->execute([$userId, $info]);
    if ((int)$st->fetch()['c'] > 0) return;
    bonus_punkte_vergeben($userId, $S['p_aktion'], 'aktion', $info);
    bonus_geschenk_pruefen($userId, $S);
}

function bonus_einladung(int $inviterId, int $newUserId): void
{
    $S = bonus_settings();
    if (!$S['aktiv'] || $S['p_einladung'] <= 0) return;
    bonus_punkte_vergeben($inviterId, $S['p_einladung'], 'einladung', 'user:' . $newUserId);
    notify($inviterId, 'bonus', '⭐ Ein Freund hat sich mit deinem Einladungscode registriert – +' . $S['p_einladung'] . ' Punkte!', 'bonus.php');
    bonus_geschenk_pruefen($inviterId, $S);
}

function bonus_geschenk_erstellen(int $userId, string $titel, string $typ, float $wert, string $info = ''): int
{
    db()->prepare('INSERT INTO bonus_geschenke (user_id, titel, wert_typ, wert, qr_token, info) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$userId, $titel, $typ === 'guthaben' ? 'guthaben' : 'sonstiges', max(0, $wert), new_qr_token(), $info !== '' ? $info : null]);
    $id = (int)db()->lastInsertId();
    notify($userId, 'bonus', '🎁 Du hast ein Geschenk: ' . $titel . ' – öffne es in der App!', 'bonus.php');
    return $id;
}

function bonus_geschenk_pruefen(int $userId, ?array $S = null): void
{
    $S = $S ?: bonus_settings();
    if (!$S['aktiv'] || $S['geschenk_schwelle'] <= 0) return;
    $st = db()->prepare("SELECT COUNT(*) AS c FROM bonus_geschenke WHERE user_id = ? AND info = 'auto'");
    $st->execute([$userId]);
    if ((int)$st->fetch()['c'] > 0) return;
    if (bonus_stand($userId, $S) < $S['geschenk_schwelle']) return;
    $typ = $S['geschenk_typ'] === 'guthaben' ? 'guthaben' : 'sonstiges';
    bonus_geschenk_erstellen($userId, $S['geschenk_titel'], $typ, $typ === 'guthaben' ? $S['geschenk_wert'] : 0.0, 'auto');
}

function bonus_geschenk_offen(int $userId): ?array
{
    $st = db()->prepare("SELECT * FROM bonus_geschenke WHERE user_id = ? AND status = 'bereit' ORDER BY id DESC LIMIT 1");
    $st->execute([$userId]);
    $r = $st->fetch();
    return $r ?: null;
}

function bonus_geschenk_oeffnen(int $userId): array
{
    $g = bonus_geschenk_offen($userId);
    if (!$g) return ['ok' => false, 'msg' => 'Kein Geschenk vorhanden.'];
    db()->prepare("UPDATE bonus_geschenke SET status = 'geoeffnet', geoeffnet_am = ? WHERE id = ?")
        ->execute([date('Y-m-d H:i:s'), (int)$g['id']]);
    if ($g['wert_typ'] === 'guthaben' && (float)$g['wert'] > 0) {
        adjust_balance($userId, (float)$g['wert'], 'bonus_geschenk', 'Geschenk: ' . $g['titel']);
    }
    return ['ok' => true, 'geschenk' => $g];
}

function bonus_geschenke_fuer(int $userId, int $limit = 20): array
{
    $st = db()->prepare('SELECT * FROM bonus_geschenke WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit));
    $st->execute([$userId]);
    return $st->fetchAll();
}

function bonus_rangliste(int $limit = 0, string $suche = ''): array
{
    $S = bonus_settings();
    $grenze = bonus_verfall_grenze($S);
    $sql = 'SELECT u.id, u.username, u.vorname, u.nachname, u.geschlecht, u.geburtsdatum, u.gold_bis,
                   COALESCE(SUM(bp.punkte), 0) AS punkte
            FROM users u
            LEFT JOIN bonus_punkte bp ON bp.user_id = u.id' . ($grenze ? ' AND bp.erstellt_am >= ?' : '') . '
            WHERE u.is_admin = 0' . ($suche !== '' ? ' AND (u.vorname LIKE ? OR u.nachname LIKE ? OR u.username LIKE ?)' : '') . '
            GROUP BY u.id
            HAVING punkte > 0
            ORDER BY punkte DESC, u.vorname ASC' . ($limit > 0 ? ' LIMIT ' . (int)$limit : '');
    $st = db()->prepare($sql);
    $args = [];
    if ($grenze) $args[] = $grenze;
    if ($suche !== '') {
        $like = '%' . $suche . '%';
        $args[] = $like;
        $args[] = $like;
        $args[] = $like;
    }
    $st->execute($args);
    return $st->fetchAll();
}

function bonus_platz(int $userId): int
{
    foreach (bonus_rangliste() as $i => $r) {
        if ((int)$r['id'] === $userId) return $i + 1;
    }
    return 0;
}

function gold_aktiv(?array $u): bool
{
    return $u && !empty($u['gold_bis']) && strtotime((string)$u['gold_bis']) > time();
}

function gold_tage_rest(?array $u): int
{
    if (!gold_aktiv($u)) return 0;
    return (int)ceil((strtotime((string)$u['gold_bis']) - time()) / 86400);
}

function bonus_invite_code(array $u): string
{
    if (!empty($u['invite_code'])) return (string)$u['invite_code'];
    $code = 'MFR-' . strtoupper(substr(new_qr_token(), 0, 8));
    db()->prepare('UPDATE users SET invite_code = ? WHERE id = ?')->execute([$code, (int)$u['id']]);
    return $code;
}

function herz_settings(): array
{
    return [
        'aktiv' => boerse_setting('hb_aktiv', '0') === '1',
        'num_min' => max(100, min(9999, (int)boerse_setting('hb_num_min', 200))),
        'num_max' => max(100, min(9999, (int)boerse_setting('hb_num_max', 500))),
        'preis' => max(0, (float)boerse_setting('hb_preis', 0.5)),
        'dynamisch' => boerse_setting('hb_dynamisch', '1') === '1',
        'max_preis' => max(0, (float)boerse_setting('hb_max_preis', 2.0)),
        'text_max' => max(40, min(500, (int)boerse_setting('hb_text_max', 160))),
        'beamer_sek' => max(4, min(60, (int)boerse_setting('hb_beamer_sek', 8))),
        'moderation' => boerse_setting('hb_moderation', '1') === '1',
        'preis_fenster_min' => max(3, min(60, (int)boerse_setting('hb_preis_fenster_min', 10))),
    ];
}

function herz_seed_vorschlaege(): void
{
    $c = (int)db()->query('SELECT COUNT(*) AS c FROM herz_vorschlaege')->fetch()['c'];
    if ($c > 0) return;
    if (!is_file(__DIR__ . '/herz_vorschlaege.php')) return;
    $liste = require __DIR__ . '/herz_vorschlaege.php';
    $st = db()->prepare('INSERT INTO herz_vorschlaege (text) VALUES (?)');
    foreach ($liste as $t) {
        $st->execute([(string)$t]);
    }
}

function herz_nummer(array $u, ?array $S = null): int
{
    $S = $S ?: herz_settings();
    if (!empty($u['herz_nummer']) && (int)$u['herz_nummer'] >= $S['num_min'] && (int)$u['herz_nummer'] <= $S['num_max']) {
        return (int)$u['herz_nummer'];
    }
    $st = db()->prepare('SELECT DISTINCT herz_nummer FROM users WHERE herz_nummer IS NOT NULL AND herz_nummer BETWEEN ? AND ?');
    $st->execute([$S['num_min'], $S['num_max']]);
    $vergeben = [];
    foreach ($st->fetchAll() as $r) {
        $vergeben[(int)$r['herz_nummer']] = true;
    }
    $frei = [];
    for ($n = $S['num_min']; $n <= $S['num_max']; $n++) {
        if (!isset($vergeben[$n])) $frei[] = $n;
    }
    if (!$frei) return 0;
    $neu = $frei[array_rand($frei)];
    db()->prepare('UPDATE users SET herz_nummer = ? WHERE id = ? AND herz_nummer IS NULL')->execute([$neu, (int)$u['id']]);
    return $neu;
}

function herz_aktueller_preis(?array $S = null): float
{
    $S = $S ?: herz_settings();
    if (!$S['dynamisch']) return round($S['preis'], 2);
    $st = db()->prepare('SELECT COUNT(*) AS c FROM herz_nachrichten WHERE erstellt_am >= ?');
    $st->execute([date('Y-m-d H:i:s', strtotime('-' . $S['preis_fenster_min'] . ' minutes'))]);
    $n = (int)$st->fetch()['c'];
    if ($n === 0) return 0.0;
    return round(min($S['max_preis'], $S['preis'] * (1 + 0.5 * ($n - 1))), 2);
}

function herz_vorschlag_fuer(int $userId): ?array
{
    herz_seed_vorschlaege();
    $st = db()->prepare('SELECT v.id, v.text FROM herz_vorschlaege v
        WHERE v.id NOT IN (SELECT g.vorschlag_id FROM herz_vorschlag_genutzt g WHERE g.user_id = ?)
        ORDER BY RANDOM() LIMIT 1');
    $st->execute([$userId]);
    $r = $st->fetch();
    if (!$r) return null;
    db()->prepare('INSERT INTO herz_vorschlag_genutzt (vorschlag_id, user_id) VALUES (?, ?)')->execute([(int)$r['id'], $userId]);
    return ['id' => (int)$r['id'], 'text' => (string)$r['text']];
}

function herz_nachricht_senden(array $u, int $zielNummer, string $art, string $text, bool $eigeneNummer, float $preisBestaetigt, ?array $S = null): array
{
    $S = $S ?: herz_settings();
    if (!$S['aktiv']) return ['ok' => false, 'msg' => 'Herzblatt ist gerade nicht aktiv.'];
    $text = trim($text);
    if ($text === '') return ['ok' => false, 'msg' => 'Bitte eine Nachricht schreiben.'];
    if (mb_strlen($text) > $S['text_max']) return ['ok' => false, 'msg' => 'Zu lang – maximal ' . $S['text_max'] . ' Zeichen.'];
    if ($zielNummer < $S['num_min'] || $zielNummer > $S['num_max']) return ['ok' => false, 'msg' => 'Herz-Nummer muss zwischen ' . $S['num_min'] . ' und ' . $S['num_max'] . ' liegen.'];
    if ((int)$u['herz_nummer'] === $zielNummer) return ['ok' => false, 'msg' => 'Das ist deine eigene Nummer – dich selbst anzuschreiben ist sehr ehrlich, aber sinnfrei.'];
    $preis = herz_aktueller_preis($S);
    if (round($preis, 2) !== round($preisBestaetigt, 2)) {
        return ['ok' => false, 'msg' => 'Der Preis hat sich gerade geändert: jetzt ' . money($preis) . ' – bitte neu bestätigen.', 'preis' => $preis];
    }
    if ((float)$u['guthaben'] < $preis) {
        return ['ok' => false, 'msg' => 'Dein Guthaben (' . money((float)$u['guthaben']) . ') reicht nicht – die Nachricht kostet ' . money($preis) . '.'];
    }
    $art = in_array($art, ['suche', 'biete', 'gruss'], true) ? $art : 'gruss';
    $status = $S['moderation'] ? 'wartet' : 'freigegeben';
    adjust_balance((int)$u['id'], -$preis, 'herzblatt', 'Herzblatt-Nachricht an ❤️ #' . $zielNummer);
    db()->prepare('INSERT INTO herz_nachrichten (user_id, ziel_nummer, art, text, preis, eigene_nummer, status) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([(int)$u['id'], $zielNummer, $art, $text, $preis, $eigeneNummer ? 1 : 0, $status]);
    return ['ok' => true, 'msg' => $S['moderation'] ? '💌 Nachricht eingereicht – sie erscheint nach kurzer Prüfung auf dem Beamer.' : '💌 Nachricht ist auf dem Beamer!'];
}

function herz_feed(int $limit = 5): array
{
    $st = db()->prepare("SELECT n.*, u.geschlecht, u.geburtsdatum, u.username FROM herz_nachrichten n JOIN users u ON u.id = n.user_id WHERE n.status = 'freigegeben' ORDER BY n.id ASC LIMIT " . max(1, $limit));
    $st->execute();
    $rows = $st->fetchAll();
    if (!$rows) return [];
    $out = [];
    foreach ($rows as $n) {
        $von = gender_age($n);
        if ((int)$n['eigene_nummer'] === 1 && !empty($n['herz_nummer'])) {
            $von .= ' ❤️#' . (int)$n['herz_nummer'];
        }
        $praefix = $n['art'] === 'suche' ? 'sucht' : ($n['art'] === 'biete' ? 'bietet sich an' : 'grüßt');
        $out[] = [
            'id' => (int)$n['id'],
            'von' => $von,
            'praefix' => $praefix,
            'ziel' => '❤️#' . (int)$n['ziel_nummer'],
            'text' => (string)$n['text'],
        ];
    }
    $ids = array_map(fn($o) => $o['id'], $out);
    db()->prepare("UPDATE herz_nachrichten SET status = 'gezeigt', gezeigt_am = ? WHERE id IN (" . implode(',', $ids) . ")")
        ->execute([date('Y-m-d H:i:s')]);
    return $out;
}

function herz_stats(): array
{
    $gesamt = (int)db()->query('SELECT COUNT(*) AS c FROM herz_nachrichten')->fetch()['c'];
    $umsatz = (float)db()->query('SELECT COALESCE(SUM(preis), 0) AS s FROM herz_nachrichten')->fetch()['s'];
    $wartend = (int)db()->query("SELECT COUNT(*) AS c FROM herz_nachrichten WHERE status = 'wartet'")->fetch()['c'];
    return ['gesamt' => $gesamt, 'umsatz' => $umsatz, 'wartend' => $wartend];
}

/* ===================== Playroom / Getraenkekarte / Gutscheine ===================== */

function play_settings(): array
{
    $saetze = array_values(array_filter(array_map('trim', explode("\n", boerse_setting('play_bot_saetze', ''))), fn($s) => $s !== ''));
    if (count($saetze) < 10) {
        $saetze = [
            'Danke für das Duell, das hat echt Spaß gemacht! 😄',
            'Des war ja knapp, fast hätt i verlorn! 😅',
            'gg, nächstes Spiel gehört mir aber wieder 😜',
            'Wow, wie machstn das? Da komm i net mit haha',
            'Ich muss kurz los, die Party ruft 🎉 Viel Spaß dir noch!',
            'Du bist echt a starker Gegner, Respekt! 👍',
            'Sorry, muss grad weg – melden mich beim nächsten Mal!',
            'Warst heute einfach zu schnell für mi 😅',
            'Danke fürs mitspielen, bis bald am Wochenende!',
            'hätte beinahe gewonnen, dein letzter punkt war brutal',
            'Das war Fairplay pur, gerne wieder! 👌',
            'heast, next round gewinne i wieder, merk dir des 😂',
            'Nächstes Wochenende bin ich wieder dabei, dann revanchiere ich mich!',
            'Alter wie bist du denn so schnell?? 😳',
            'War ne schöne Runde, lass uns bald nochmal zocken! 🍀',
            'Heyy! Bist auch schon auf der Party oder zuhause?',
            'Na, was geht heute Abend ab?',
            'ich hab grad meinen dritten gimbable verloren lol',
            'Boa die Musik hier ist heute so gut 🔊',
            'Hast du eigentlich das neue Album von dem einen gehört, na du weißt wen ich mein',
            'grüße gehen raus an die crew 😎',
            'ich sollte eigentlich schon schlafen, aber egal',
            'wo ist denn heute die party? hier oder wo?',
            'Mir ist langweilig, erzähl was!',
            'Ich bin heute irgendwie gut drauf, keine Ahnung warum',
            'Des letzte Lied war eh des beste gestern',
            'sorry schreib gerade mit 3 leuten gleichzeitig 😅',
            'bist du eigentlich morgen auch da?',
            'Heast i bin so müde aber i geh trotzdem noch weg',
            'mein handy hat fast keinen akku mehr, typisch',
            'Was trinkst du so? Ich bin eher das Bier-Format 😄',
            'Ich hab heute schon 2 Spiele verloren, irgendwas ist gegen mich',
            'ehre, dass du hier mitspielst, die meisten trauen sich net',
            'boah der hunger kommt grad so raus, ich brauch was zu essen',
            'Ich liebe dieses Spiel einfach zu sehr',
            'war gestern bis 5 uhr auf, heute bin ich tot',
            'kommst aus der Gegend? Ich nämlich auch, krass!',
            'wenn ich gewinne kauf i mir a Radler aus 😌',
            'Mein bester Freund sagt immer ich spiel zu viel, lüge',
            'okok das war jetzt aber wirklich die letzte Runde... oder doch nicht',
            'Weißt du was heute für Musik läuft? Frag den DJ mal!',
            'Ich vergebe Punkte wie ein strenger Lehrer heute',
            'Bist eher Team Cocktail oder Team Bier?',
            'heute wird durchgemacht, egal wie spät',
            'Danke für den Chat, bis später vielleicht! 👋',
        ];
    }
    $fragen = array_values(array_filter(array_map('trim', explode("\n", boerse_setting('play_startfragen', ''))), fn($s) => $s !== ''));
    if (count($fragen) < 1) {
        $fragen = ['Na, auf was freust du dich heute Abend am meisten?'];
    }
    $nachfragen = array_values(array_filter(array_map('trim', explode("\n", boerse_setting('play_nachfragen', ''))), fn($s) => $s !== ''));
    if (count($nachfragen) < 1) {
        $nachfragen = [
            'Noch da? 🙂 Worauf hast du gerade Lust?',
            'Alles gut bei dir? Erzähl mal, was machst du so?',
        ];
    }
    $schimpf = array_values(array_filter(array_map(fn($x) => mb_strtolower(trim($x)), explode("\n", boerse_setting('play_bot_schimpfwoerter', ''))), fn($x) => $x !== ''));
    if (count($schimpf) < 1) {
        $schimpf = [
            'idiot', 'verpiss', 'hurensohn', 'missgeburt', 'wichser', 'arschloch',
            'scheiss', 'scheiß', 'halt die fresse', 'spast', 'behindert', 'nutte',
            'schlampe', 'fick', 'verdammt', 'leck mich', 'blöde kuh', 'du bist müll',
        ];
    }
    $botFragen = array_values(array_filter(array_map('trim', explode("\n", boerse_setting('play_bot_fragen', ''))), fn($x) => $x !== ''));
    if (count($botFragen) < 1) {
        $botFragen = [
            'Was machst du heute Abend so?',
            'Kommst du öfter in den Club?',
            'Was ist dein Lieblingsgetränk?',
            'Auf welche Musik stehst du?',
            'Warst du schon mal bei so einem Duell gewinnen?',
            'Bist du eher Früh-Aufsteher oder Nachtmensch?',
            'Welche Serie schaust du gerade?',
            'Mit wem kommst du heute aus?',
        ];
    }
    return [
        'aktiv' => boerse_setting('play_aktiv', '1') === '1',
        'wert' => max(0.5, (float)boerse_setting('play_prize_wert', 3)),
        'minuten' => max(5, (int)boerse_setting('play_prize_minuten', 180)),
        'popup_sek' => max(5, (int)boerse_setting('play_popup_sek', 45)),
        'match_timeout' => max(10, (int)boerse_setting('play_match_timeout', 25)),
        'sieg_erst' => min(100, max(0, (int)boerse_setting('play_bot_siegquote_erst', 20))),
        'sieg_gutschein' => min(100, max(0, (int)boerse_setting('play_bot_siegquote_gutschein', 5))),
        'chat_dauer' => max(1, (int)boerse_setting('play_chat_dauer', 4)),
        'bot_saetze' => $saetze,
        'startfragen' => $fragen,
        'nachfragen' => $nachfragen,
        'spiele' => [
            'quiz' => boerse_setting('play_spiel_quiz', '1') === '1',
            'beatdrop' => boerse_setting('play_spiel_beatdrop', '1') === '1',
            'whack' => boerse_setting('play_spiel_whack', '1') === '1',
            'flip' => boerse_setting('play_spiel_flip', '1') === '1',
            'ballon' => boerse_setting('play_spiel_ballon', '1') === '1',
        ],
        'fahrer_wert' => max(0, (float)boerse_setting('play_fahrer_gutschein', 2.5)),
        'fahrer_minuten' => max(30, (int)boerse_setting('play_fahrer_gutschein_minuten', 10080)),
        'ki_key' => trim((string)boerse_setting('play_ki_key', '')),
        'ki_url' => trim((string)boerse_setting('play_ki_url', 'https://api.mistral.ai/v1/chat/completions')),
        'ki_modell' => trim((string)boerse_setting('play_ki_modell', 'mistral-small-latest')),
        'ki_person' => trim((string)boerse_setting('play_ki_person', '')),
        'schimpf' => $schimpf,
        'bot_fragen' => $botFragen,
    ];
}

function getraenke_seed(): void
{
    if ((int)db()->query('SELECT COUNT(*) AS c FROM getraenke')->fetch()['c'] > 0) {
        return;
    }
    $rows = [
        ['Cola', 'softdrinks', '0,33 L', 4.50, '🥤'],
        ['Fanta', 'softdrinks', '0,33 L', 4.50, '🥤'],
        ['Sprite', 'softdrinks', '0,33 L', 4.50, '🥤'],
        ['Spezi', 'softdrinks', '0,33 L', 4.50, '🥤'],
        ['Apfelsaft', 'softdrinks', '0,33 L', 4.50, '🧃'],
        ['Helles', 'bier', '0,5 L', 4.50, '🍺'],
        ['Weizen', 'bier', '0,5 L', 4.50, '🍺'],
        ['Radler', 'bier', '0,5 L', 4.50, '🍺'],
        ['Alkoholfrei', 'bier', '0,5 L', 4.50, '🍺'],
        ['Wasser still', 'wasser', '0,2 L', 2.00, '💧'],
        ['Wasser sprudel', 'wasser', '0,2 L', 2.00, '💧'],
        ['Aperol Spritz', 'cocktails', '0,3 L', 8.90, '🍹'],
        ['Hugo', 'cocktails', '0,3 L', 8.50, '🍸'],
        ['Lillet Wild Berry', 'cocktails', '0,3 L', 9.50, '🍹'],
        ['Caipirinha', 'cocktails', '0,3 L', 9.90, '🥃'],
        ['Sex on the Beach', 'cocktails', '0,3 L', 10.50, '🍹'],
        ['Energy', 'energy', '0,25 L', 3.50, '⚡'],
        ['Sekt', 'sekt', '0,1 L', 4.50, '🍾'],
    ];
    $st = db()->prepare('INSERT INTO getraenke (name, kategorie, groesse, preis, emoji, aktiv, boerse) VALUES (?, ?, ?, ?, ?, 1, 0)');
    foreach ($rows as $r) {
        $st->execute([$r[0], $r[1], $r[2], $r[3], $r[4]]);
    }
}

function getraenke_alle(bool $nurAktive = true): array
{
    getraenke_seed();
    $sql = 'SELECT * FROM getraenke' . ($nurAktive ? ' WHERE aktiv = 1' : '') . ' ORDER BY kategorie, preis, name';
    return db()->query($sql)->fetchAll();
}

function gutschein_erstellen(int $empfaenger, string $titel, float $wert, int $minuten, int $vonUser = 0, ?int $getraenkId = null, string $quelle = 'admin'): int
{
    $st = db()->prepare('INSERT INTO gutscheine (user_id, von_user_id, titel, wert, getraenk_id, quelle, qr_token, status, erstellt_am, laeuft_ab) VALUES (?, ?, ?, ?, ?, ?, ?, \'aktiv\', ?, ?)');
    $st->execute([
        $empfaenger, $vonUser, $titel, $wert, $getraenkId, $quelle, new_qr_token(),
        date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() + max(1, $minuten) * 60),
    ]);
    $id = (int)db()->lastInsertId();
    notify($empfaenger, 'gutschein', '🎁 Neuer Gutschein: ' . $titel . ' (' . money($wert) . ')', 'guthaben.php');
    return $id;
}

function gutscheine_settle(): void
{
    $now = date('Y-m-d H:i:s');
    $rows = db()->query("SELECT * FROM gutscheine WHERE status = 'aktiv' AND laeuft_ab < " . (DB_DRIVER === 'mysql' ? "'" . $now . "'" : "'" . $now . "'"))->fetchAll();
    if (!$rows) {
        return;
    }
    foreach ($rows as $g) {
        db()->prepare("UPDATE gutscheine SET status = 'abgelaufen' WHERE id = ?")->execute([(int)$g['id']]);
        if ((int)$g['von_user_id'] > 0 && (float)$g['wert'] > 0) {
            adjust_balance((int)$g['von_user_id'], (float)$g['wert'], 'gutschein_verfall', 'Gutschein abgelaufen (Rückvergütung): ' . $g['titel']);
        }
    }
}

function gutscheine_meine(int $userId): array
{
    gutscheine_settle();
    $st = db()->prepare("SELECT * FROM gutscheine WHERE user_id = ? AND status = 'aktiv' ORDER BY laeuft_ab ASC");
    $st->execute([$userId]);
    return $st->fetchAll();
}

function play_blockiert(int $a, int $b): bool
{
    $st = db()->prepare('SELECT COUNT(*) AS c FROM chat_blockierungen WHERE (user_id = ? AND blockierter_id = ?) OR (user_id = ? AND blockierter_id = ?)');
    $st->execute([$a, $b, $b, $a]);
    return (int)$st->fetch()['c'] > 0;
}

function play_guthaben_verdient(int $userId): int
{
    $st = db()->prepare("SELECT COUNT(*) AS c FROM gutscheine WHERE user_id = ? AND quelle = 'playroom'");
    $st->execute([$userId]);
    return (int)$st->fetch()['c'];
}

function play_bot_plan(int $seed): array
{
    $x = $seed % 2147483647;
    if ($x <= 0) {
        $x += 2147483646;
    }
    $flags = [];
    for ($i = 0; $i < 5; $i++) {
        $x = ($x * 1103515245 + 12345) % 2147483648;
        $flags[] = ($x % 100) < 55 ? 1 : 0;
    }
    return $flags;
}

function play_bot_label_fuer(array $user, int $seed): array
{
    $g = $user['geschlecht'] === 'M' ? 'W' : ($user['geschlecht'] === 'W' ? 'M' : 'W');
    return ['geschlecht' => $g, 'alter' => 18 + ($seed % 8)];
}

function play_aktiv_game(int $userId, string $spiel): ?array
{
    $st = db()->prepare("SELECT * FROM playroom_spiele WHERE spiel = ? AND status IN ('wartet','laeuft') AND (user1 = ? OR user2 = ?) ORDER BY id DESC LIMIT 1");
    $st->execute([$spiel, $userId, $userId]);
    $row = $st->fetch();
    return $row ?: null;
}

function play_start(array $u, string $spiel, ?array $S = null): array
{
    $S = $S ?: play_settings();
    db()->prepare("UPDATE playroom_spiele SET status = 'verfallen' WHERE status = 'wartet' AND erstellt_am < ?")->execute([date('Y-m-d H:i:s', time() - 900)]);
    $bestehend = play_aktiv_game((int)$u['id'], $spiel);
    if ($bestehend) {
        return ['game' => $bestehend, 'neu' => false];
    }
    $st = db()->prepare("SELECT * FROM playroom_spiele WHERE spiel = ? AND status = 'wartet' AND bot_modus = 0 AND user1 <> ? AND erstellt_am >= ? ORDER BY id ASC LIMIT 1");
    $st->execute([$spiel, (int)$u['id'], date('Y-m-d H:i:s', time() - 600)]);
    $gegner = $st->fetch();
    if ($gegner && !play_blockiert((int)$gegner['user1'], (int)$u['id'])) {
        db()->prepare("UPDATE playroom_spiele SET user2 = ?, status = 'laeuft' WHERE id = ?")->execute([(int)$u['id'], (int)$gegner['id']]);
        notify((int)$gegner['user1'], 'playroom', '🎮 Dein Gegner ist da – das Spiel kann losgehen!', 'playroom.php');
        $neu = play_game_by_id((int)$gegner['id']);
        return ['game' => $neu, 'neu' => true];
    }
    db()->prepare('INSERT INTO playroom_spiele (spiel, user1, bot_modus, status, seed, erstellt_am) VALUES (?, ?, 0, \'wartet\', ?, ?)')
        ->execute([$spiel, (int)$u['id'], random_int(100000, 999999), date('Y-m-d H:i:s')]);
    $id = (int)db()->lastInsertId();
    return ['game' => play_game_by_id($id), 'neu' => true];
}

function play_game_by_id(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM playroom_spiele WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function play_plan_decodieren(?string $plan): array
{
    $out = ['typ' => null, 'plan' => [], 's1' => 0, 's2' => 0, 'p1' => -1, 'p2' => -1, 'f1' => 0, 'f2' => 0, 'joinat' => null];
    if (!$plan) {
        return $out;
    }
    $j = json_decode($plan, true);
    if (is_array($j)) {
        return array_merge($out, $j);
    }
    return $out;
}

function play_plan_speichern(int $spielId, array $plan): void
{
    db()->prepare('UPDATE playroom_spiele SET bot_plan = ? WHERE id = ?')->execute([json_encode($plan), $spielId]);
}

function quiz_fragen_seed_300(): void
{
    if (boerse_setting('quiz_seed_300', '') === '1') {
        return;
    }
    $datei = __DIR__ . '/quiz_fragen_300.php';
    if (!is_file($datei)) {
        return;
    }
    $fragen = require $datei;
    if (!is_array($fragen) || count($fragen) < 10) {
        return;
    }
    db()->exec('DELETE FROM quiz_fragen');
    $st = db()->prepare('INSERT INTO quiz_fragen (aktion_id, thema, schwierigkeit, frage, antwort_a, antwort_b, antwort_c, antwort_d, richtig) VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($fragen as $f) {
        $st->execute([
            (string)$f['thema'],
            (string)$f['schwierigkeit'],
            (string)$f['frage'],
            (string)$f['a'],
            (string)$f['b'],
            (string)$f['c'],
            (string)$f['d'],
            (string)$f['richtig'],
        ]);
    }
    set_setting('quiz_seed_300', '1');
}

function play_quiz_fragen(int $seed, int $n = 12): array
{
    quiz_fragen_seed_300();
    $rows = db()->query('SELECT id, frage, antwort_a, antwort_b, antwort_c, antwort_d, richtig FROM quiz_fragen ORDER BY id')->fetchAll();
    if (!$rows) {
        return [];
    }
    $x = $seed % 2147483647;
    if ($x <= 0) {
        $x += 2147483646;
    }
    $out = [];
    $pool = $rows;
    while (count($out) < min($n, count($rows))) {
        $x = ($x * 1103515245 + 12345) % 2147483648;
        $idx = $x % count($pool);
        $out[] = $pool[$idx];
        array_splice($pool, $idx, 1);
    }
    return array_map(fn($f) => [
        'frage' => $f['frage'], 'a' => $f['antwort_a'], 'b' => $f['antwort_b'], 'c' => $f['antwort_c'], 'd' => $f['antwort_d'],
    ], $out);
}

function play_quiz_richtig(int $seed, int $idx): ?string
{
    quiz_fragen_seed_300();
    $fragen = db()->query('SELECT id, richtig FROM quiz_fragen ORDER BY id')->fetchAll();
    if (!$fragen) {
        return null;
    }
    $x = $seed % 2147483647;
    if ($x <= 0) {
        $x += 2147483646;
    }
    $pool = $fragen;
    $gewaehlt = null;
    $gesamt = min(12, count($pool));
    for ($i = 0; $i < $gesamt; $i++) {
        $x = ($x * 1103515245 + 12345) % 2147483648;
        $idx2 = $x % count($pool);
        if ($i === $idx) {
            $gewaehlt = $pool[$idx2];
            break;
        }
        array_splice($pool, $idx2, 1);
    }
    return $gewaehlt ? $gewaehlt['richtig'] : null;
}

function play_poll(array $u, int $spielId, ?array $S = null): array
{
    $S = $S ?: play_settings();
    $game = play_game_by_id($spielId);
    if (!$game || ((int)$game['user1'] !== (int)$u['id'] && (int)$game['user2'] !== (int)$u['id'])) {
        return ['error' => 'Spiel nicht gefunden'];
    }
    $ichUser1 = (int)$game['user1'] === (int)$u['id'];
    if ($game['status'] === 'wartet') {
        $elapsed = time() - strtotime($game['erstellt_am']);
        if ($elapsed >= $S['match_timeout']) {
            $bot = play_bot_label_fuer($u, (int)$game['seed']);
            $joinat = date('Y-m-d H:i:s', time() + random_int(5, 15));
            db()->prepare("UPDATE playroom_spiele SET bot_modus = 1, status = 'laeuft', bot_plan = ? WHERE id = ?")
                ->execute([json_encode(['typ' => 'bot', 'plan' => play_bot_plan((int)$game['seed']), 'joinat' => $joinat, 'bot_g' => $bot['geschlecht'], 'bot_a' => $bot['alter'], 's1' => 0, 's2' => 0, 'p1' => -1, 'p2' => -1, 'f1' => 0, 'f2' => 0]), $spielId]);
            $game = play_game_by_id($spielId);
        } else {
            return ['status' => 'wartet', 'warte_seit' => $elapsed, 'timeout' => $S['match_timeout']];
        }
    }
    if ($game['status'] !== 'laeuft' && $game['status'] !== 'fertig') {
        return ['status' => $game['status']];
    }
    $plan = play_plan_decodieren($game['bot_plan']);
    $oppBekannt = true;
    if ($plan['typ'] === 'bot' && !empty($plan['joinat'])) {
        if (time() < strtotime($plan['joinat'])) {
            $oppBekannt = false;
        } elseif (empty($plan['revealed'])) {
            $plan['revealed'] = 1;
            play_plan_speichern($spielId, $plan);
        }
    }
    $out = [
        'status' => $game['status'],
        'spiel' => $game['spiel'],
        'seed' => (int)$game['seed'],
        'bot' => (int)$game['bot_modus'] === 1,
        'opp_bekannt' => $oppBekannt,
        'ich' => ['punkte' => $ichUser1 ? (int)$plan['s1'] : (int)$plan['s2']],
        'gegner_id' => $ichUser1 ? ($game['user2'] !== null ? (int)$game['user2'] : 0) : (int)$game['user1'],
        'gegner' => ['punkte' => $ichUser1 ? (int)$plan['s2'] : (int)$plan['s1']],
        'ich_fertig' => (bool)($ichUser1 ? $plan['f1'] : $plan['f2']),
        'gegner_fertig' => (bool)($ichUser1 ? $plan['f2'] : $plan['f1']),
        'chat_id' => $game['chat_id'] !== null ? (int)$game['chat_id'] : null,
    ];
    if ($plan['typ'] === 'bot' && !empty($plan['bot_g'])) {
        $out['gegner']['label'] = $plan['bot_g'] . $plan['bot_a'];
    } else {
        $oppId = (int)($ichUser1 ? $game['user2'] : $game['user1']);
        $opp = $oppId ? fetch_user($oppId) : null;
        $out['gegner']['label'] = $opp ? gender_age($opp) : '??';
    }
    if ($game['status'] === 'fertig') {
        $out['ergebnis'] = $game['ergebnis'];
        $out['gewinner_id'] = $game['gewinner_id'] !== null ? (int)$game['gewinner_id'] : null;
        $out['punkte1'] = (int)$game['punkte1'];
        $out['punkte2'] = (int)$game['punkte2'];
    }
    return $out;
}

function play_antwort(array $u, int $spielId, int $idx, string $antwort, ?array $S = null): array
{
    $game = play_game_by_id($spielId);
    if (!$game || ((int)$game['user1'] !== (int)$u['id'] && (int)$game['user2'] !== (int)$u['id']) || $game['status'] !== 'laeuft') {
        return ['error' => 'Spiel nicht offen'];
    }
    $ichUser1 = (int)$game['user1'] === (int)$u['id'];
    $plan = play_plan_decodieren($game['bot_plan']);
    $richtig = null;
    if ($game['spiel'] === 'quiz') {
        $korrekt = play_quiz_richtig((int)$game['seed'], $idx);
        $richtig = $korrekt !== null && $antwort === $korrekt;
    }
    if ($ichUser1) {
        if ($idx > (int)$plan['p1']) {
            $plan['p1'] = $idx;
            $plan['s1'] = (int)$plan['s1'] + ($richtig === true ? 1 : 0);
        }
        $richtigeAntwort = $game['spiel'] === 'quiz' ? play_quiz_richtig((int)$game['seed'], $idx) : null;
    } else {
        if ($idx > (int)$plan['p2']) {
            $plan['p2'] = $idx;
            $plan['s2'] = (int)$plan['s2'] + ($richtig === true ? 1 : 0);
        }
        $richtigeAntwort = $game['spiel'] === 'quiz' ? play_quiz_richtig((int)$game['seed'], $idx) : null;
    }
    play_plan_speichern($spielId, $plan);
    db()->prepare('UPDATE playroom_spiele SET punkte1 = ?, punkte2 = ? WHERE id = ?')
        ->execute([(int)$plan['s1'], (int)$plan['s2'], $spielId]);
    return ['richtig' => $richtig, 'richtige_antwort' => $richtigeAntwort ?? null, 'punkte' => $ichUser1 ? (int)$plan['s1'] : (int)$plan['s2']];
}

function play_score_settle(array $game, int $userScore, array $S): array
{
    $plan = play_plan_decodieren($game['bot_plan']);
    $botScore = 0;
    foreach ($plan['plan'] as $f) {
        $botScore += (int)$f;
    }
    $lowerBetter = $game['spiel'] === 'beatdrop';
    $gewinner = null;
    if (!$lowerBetter) {
        if ($userScore > $botScore) {
            $gewinner = 'ich';
        } elseif ($userScore === 5) {
            $gewinner = 'ich';
            $botScore = 4;
        } else {
            $quota = play_guthaben_verdient((int)$game['user1']) > 0 ? $S['sieg_gutschein'] : $S['sieg_erst'];
            $darf = $userScore >= 1;
            if ($darf && random_int(1, 100) <= $quota) {
                $gewinner = 'ich';
                $botScore = max(0, $userScore - 1);
            } else {
                $gewinner = 'bot';
                $botScore = min(5, max($botScore, $userScore + 1));
            }
        }
    } else {
        if ($userScore < $botScore) {
            $gewinner = 'ich';
        } else {
            $quota = play_guthaben_verdient((int)$game['user1']) > 0 ? $S['sieg_gutschein'] : $S['sieg_erst'];
            if (random_int(1, 100) <= $quota) {
                $gewinner = 'ich';
                $botScore = $userScore + 1;
            } else {
                $gewinner = 'bot';
                $botScore = max(0, min($botScore, $userScore - 1));
            }
        }
    }
    return ['bot_score' => $botScore, 'gewinner' => $gewinner];
}

function play_chat_ensure(array $game): int
{
    if ($game['chat_id'] !== null) {
        return (int)$game['chat_id'];
    }
    $u1 = fetch_user((int)$game['user1']);
    $botG = 'W';
    $botA = null;
    if ((int)$game['bot_modus'] === 1) {
        $bot = play_bot_label_fuer($u1 ?: ['geschlecht' => 'M'], (int)$game['seed']);
        $botG = $bot['geschlecht'];
        $botA = $bot['alter'];
    }
    db()->prepare('INSERT INTO chats (spiel_id, user1, user2, bot_geschlecht, bot_alter, status, start_am) VALUES (?, ?, ?, ?, ?, \'aktiv\', ?)')
        ->execute([(int)$game['id'], (int)$game['user1'], $game['user2'] !== null ? (int)$game['user2'] : null, $botG, $botA, date('Y-m-d H:i:s')]);
    $chatId = (int)db()->lastInsertId();
    db()->prepare('UPDATE playroom_spiele SET chat_id = ? WHERE id = ?')->execute([$chatId, (int)$game['id']]);
    return $chatId;
}

function play_fertig(array $u, int $spielId, ?int $score = null, ?array $S = null): array
{
    $S = $S ?: play_settings();
    $game = play_game_by_id($spielId);
    if (!$game || ((int)$game['user1'] !== (int)$u['id'] && (int)$game['user2'] !== (int)$u['id'])) {
        return ['error' => 'Spiel nicht gefunden'];
    }
    if ($game['status'] === 'fertig') {
        return play_poll($u, $spielId, $S);
    }
    $ichUser1 = (int)$game['user1'] === (int)$u['id'];
    $plan = play_plan_decodieren($game['bot_plan']);
    $now = date('Y-m-d H:i:s');
    if ((int)$game['bot_modus'] === 1) {
        $userScore = $ichUser1 ? (int)$plan['s1'] : (int)$plan['s2'];
        if ($score !== null && $game['spiel'] !== 'quiz') {
            $userScore = max(0, (int)$score);
            if ($ichUser1) {
                $plan['s1'] = $userScore;
            } else {
                $plan['s2'] = $userScore;
            }
        }
        $settle = play_score_settle($game, $userScore, $S);
        $botScore = $settle['bot_score'];
        $gewinnerIch = $settle['gewinner'] === 'ich';
        $label = ($plan['bot_g'] ?? 'W') . ($plan['bot_a'] ?? 20);
        if ($game['spiel'] === 'quiz') {
            $ergebnis = 'Du ' . $userScore . ' : ' . $botScore . ' ' . $label;
        } else {
            $ergebnis = 'Du ' . $userScore . ' : ' . $botScore . ' ' . $label;
        }
        $gewinnerId = $gewinnerIch ? (int)$game['user1'] : null;
        if ($gewinnerIch && $S['aktiv'] && $S['wert'] > 0) {
            gutschein_erstellen((int)$game['user1'], 'Getränkegutschein Playroom', $S['wert'], $S['minuten'], 0, null, 'playroom');
            $ergebnis .= ' – Du gewinnst ' . money($S['wert']) . ' 🎉';
        } elseif (!$gewinnerIch) {
            $ergebnis .= ' – ' . $label . ' gewinnt diesmal.';
        }
        db()->prepare("UPDATE playroom_spiele SET status = 'fertig', punkte1 = ?, punkte2 = ?, ergebnis = ?, gewinner_id = ?, fertig_am = ? WHERE id = ?")
            ->execute([$userScore, $botScore, $ergebnis, $gewinnerId, $now, $spielId]);
        $chatId = play_chat_ensure(play_game_by_id($spielId));
        return play_poll($u, $spielId, $S);
    }
    if ($score !== null) {
        if ($ichUser1) {
            $plan['s1'] = max(0, (int)$score);
            $plan['f1'] = 1;
        } else {
            $plan['s2'] = max(0, (int)$score);
            $plan['f2'] = 1;
        }
    } else {
        if ($ichUser1) {
            $plan['f1'] = 1;
        } else {
            $plan['f2'] = 1;
        }
    }
    play_plan_speichern($spielId, $plan);
    if (empty($plan['f1']) || empty($plan['f2'])) {
        db()->prepare('UPDATE playroom_spiele SET punkte1 = ?, punkte2 = ? WHERE id = ?')
            ->execute([(int)$plan['s1'], (int)$plan['s2'], $spielId]);
        return play_poll($u, $spielId, $S);
    }
    $lowerBetter = $game['spiel'] === 'beatdrop';
    $p1 = (int)$plan['s1'];
    $p2 = (int)$plan['s2'];
    $u1Wins = $lowerBetter ? $p1 < $p2 : $p1 > $p2;
    $unentschieden = $p1 === $p2;
    $gewinnerId = $unentschieden ? null : ($u1Wins ? (int)$game['user1'] : (int)$game['user2']);
    $ergebnis = 'Du ' . ($ichUser1 ? $p1 : $p2) . ' : ' . ($ichUser1 ? $p2 : $p1) . ' ' . ($game['user2'] ? gender_age(fetch_user((int)($ichUser1 ? $game['user2'] : $game['user1']))) : '??');
    if ($S['aktiv'] && $S['wert'] > 0) {
        if ($unentschieden) {
            gutschein_erstellen((int)$game['user1'], 'Getränkegutschein Playroom', $S['wert'], $S['minuten'], 0, null, 'playroom');
            gutschein_erstellen((int)$game['user2'], 'Getränkegutschein Playroom', $S['wert'], $S['minuten'], 0, null, 'playroom');
            $ergebnis .= ' – Unentschieden, beide gewinnen ' . money($S['wert']) . ' 🎉';
        } elseif ($gewinnerId !== null) {
            gutschein_erstellen($gewinnerId, 'Getränkegutschein Playroom', $S['wert'], $S['minuten'], 0, null, 'playroom');
        }
    }
    db()->prepare("UPDATE playroom_spiele SET status = 'fertig', punkte1 = ?, punkte2 = ?, ergebnis = ?, gewinner_id = ?, fertig_am = ? WHERE id = ?")
        ->execute([$p1, $p2, $ergebnis, $gewinnerId, $now, $spielId]);
    play_chat_ensure(play_game_by_id($spielId));
    notify((int)($ichUser1 ? $game['user2'] : $game['user1']), 'playroom', '🎮 Dein Gegner ist fertig – schau ins Ergebnis!', 'playroom.php');
    return play_poll($u, $spielId, $S);
}

function play_chat_by_id(int $chatId): ?array
{
    $st = db()->prepare('SELECT * FROM chats WHERE id = ?');
    $st->execute([$chatId]);
    $row = $st->fetch();
    return $row ?: null;
}

function play_chat_insert(int $chatId, int $userId, string $text, string $typ = 'msg'): void
{
    db()->prepare('INSERT INTO chat_nachrichten (chat_id, user_id, text, typ, erstellt_am) VALUES (?, ?, ?, ?, ?)')
        ->execute([$chatId, $userId, $text, $typ, date('Y-m-d H:i:s')]);
}

function play_chat_bot_label(array $chat): string
{
    return $chat['bot_geschlecht'] . ($chat['bot_alter'] !== null ? (int)$chat['bot_alter'] : 20);
}

function play_bot_mem(int $chatId, ?array $set = null): array
{
    $key = 'play_bot_mem_' . $chatId;
    $mem = ['facts' => [], 'insult' => 0, 'replied' => 0, 'gefragt' => [], 'botmsgs' => 0, 'last_bot_am' => null];
    $j = json_decode(boerse_setting($key, ''), true);
    if (is_array($j)) {
        $mem = array_merge($mem, $j);
    }
    if ($set !== null) {
        set_setting($key, json_encode($set));
        return $set;
    }
    return $mem;
}

function play_typo(string $text): string
{
    if (random_int(1, 100) > 30 || mb_strlen($text) < 6) {
        return $text;
    }
    $art = random_int(1, 3);
    $pos = random_int(1, max(1, mb_strlen($text) - 2));
    if ($art === 1) {
        $b = mb_substr($text, 0, $pos) . mb_substr($text, $pos, 1) . mb_substr($text, $pos);
        return $b;
    }
    if ($art === 2) {
        $a = mb_substr($text, $pos, 1);
        $b = mb_substr($text, $pos + 1, 1);
        if ($a === '' || $b === '') {
            return $text;
        }
        return mb_substr($text, 0, $pos) . $b . $a . mb_substr($text, $pos + 2);
    }
    return mb_substr($text, 0, $pos) . mb_substr($text, $pos + 1);
}

function play_bot_owaertet(string $text, array $S): int
{
    $t = ' ' . mb_strtolower($text) . ' ';
    $n = 0;
    foreach ($S['schimpf'] as $w) {
        if ($w !== '' && mb_strpos($t, $w) !== false) {
            $n++;
        }
    }
    return $n;
}

function play_bot_rule_antwort(int $chatId, array $chat, string $userText, array $S, array &$mem): string
{
    $t = mb_strtolower($userText);
    $hatFrage = mb_strpos($t, '?') !== false || preg_match('/\b(wie|was|wo|wann|warum|wer|welche|bist|kommst|trinkst)\b/u', $t) === 1;
    $themen = [
        'begruessung' => ['hallo', 'hi', 'hey', 'heyy', 'na', 'moin', 'servus'],
        'musik' => ['musik', 'song', 'lied', 'spotify', 'dj', 'charts', 'rap', 'techno'],
        'trinken' => ['bier', 'cocktail', 'trink', 'getränk', 'aperol', 'radler', 'weizen', 'vodka', 'sekt', 'cola'],
        'party' => ['party', 'feier', 'club', 'disko', 'tanzen', 'event', 'wochenende'],
        'herkunft' => ['woher', 'wohn', 'stadt', 'dingolfing', 'landau', 'moosthenning', 'regen', 'straubing', 'dorf'],
        'alter' => ['alt', 'jahre', 'jährig'],
        'liebe' => ['single', 'freund', 'freundin', 'date', 'vergeben', 'liebe', 'herzblatt'],
        'arbeit' => ['arbeit', 'studium', 'studier', 'schule', 'job', 'beruf', 'azubi'],
        'sport' => ['fußball', 'sport', 'gym', 'fitness', 'laufen', 'bundesliga'],
        'serie' => ['serie', 'netflix', 'film', 'kino', 'disney', 'amazon'],
        'essen' => ['essen', 'hunger', 'pizza', 'döner', 'burger', 'pommes'],
        'spiel' => ['spiel', 'quiz', 'duell', 'gewinn', 'gutschein'],
        'tschuess' => ['tschüss', 'ciao', 'bye', 'bis später', 'bis bald', 'gute nacht'],
        'lachen' => ['haha', 'hahaha', 'lol', 'xd', '😂', '🤣'],
        'wiegehts' => ['wie geht', 'alles gut', 'was machst'],
    ];
    $antworten = [
        'begruessung' => ['Heyy! 😄', 'Servus! Na, alles klar?', 'Hihi hey!', 'Heast servus!'],
        'musik' => ['Ich liebe gerade alles mögliche, gerade halt Charts-Kram 🎧', 'Ach musiktechnisch bin ich überall unterwegs, je nach Laune', 'Der DJ heute soll mal was Gutes spielen, drück mir die Daumen', 'Techno oder lieber Mainstream? Ich bin Team beides 😄'],
        'trinken' => ['Ich bin eher das Bier-Format, aber ab und zu ein Cocktail geht schon 😄', 'Aperol Spritz, immer wieder! 🍹', 'Radler ist unterschätzt, sag ich dir', 'Wasser. Jaja, langweilig, ich weiß 😅'],
        'party' => ['Boa ja, Party ist immer gut! 🔊', 'Ich geh eigentlich jedes Wochenende weg, schlimm oder?', 'Der Club am Wochenende wird wieder gut, glaub ich', 'Feiern kann ich am besten, frag meine Freunde 😄'],
        'herkunft' => ['Ich komm aus der Gegend, kennst du dich hier aus?', 'Bin hier in der Nähe zuhause, kleine Stadt halt', 'Dingolfing-Ecke! Und du so?'],
        'alter' => ['Rate mal! 😜', 'Zwischen 18 und 25 irgendwo, zähl selbst 😄', 'Jung genug für die Party, alt genug für die Verantwortung haha'],
        'liebe' => ['Haha klassische Frage 😄 bin gerade Single', 'Das ist ja fast schon Herzblatt-Niveau hier 💘', 'War länger Single, aber man ist ja optimistisch 😌'],
        'arbeit' => ['Bin noch im Lernchaos, either Studium oder Ausbildung haha', 'Arbeite, aber Wochenende gehört der Party', 'Sag ich dir lieber nicht, klingt langweilig 😅'],
        'sport' => ['Fußball schau ich gern, selbst spielen eher selten 😄', 'Gym ja, Ausdauer nein', 'Bundesliga-Wochenende ist heilig!'],
        'serie' => ['Ich bin gerade in Serien-Loch, nicht gut fürs Studium 😅', 'Netflix binge ich zu viel ehrlich gesagt', 'Serien ja, Kino eher selten'],
        'essen' => ['Boah jetzt hast du mich auf Pizza gebracht 🍕', 'Hunger ist immer, besonders nach Mitternacht', 'Döner-Spezi ist die beste Kombi, fight me 😄'],
        'spiel' => ['Das Spiel war doch glasklar deins... fast 😜', 'Nächstes Mal revanchiere ich mich!', 'Der Gutschein ruft! 🎉'],
        'tschuess' => ['Ok bis bald! War nett 😊', 'Ja, bis später vielleicht!', 'Tschau! Danke fürs Spielen 👋'],
        'lachen' => ['😂😂', 'hahaha genau', 'du bist lustig 😄'],
        'wiegehts' => ['Mir gehts gut, gut drauf heute! Und dir?', 'Alles halb so wild, gut drauf 😌'],
    ];
    $fallback = [
        'Hmm, weiß auch nicht so genau ehrlich gesagt',
        'Haha ok, interessant 😄',
        'Sag ich mal so: jein',
        'Boah gute Frage, ich überleg noch',
        'Kann ich nur zustimmen irgendwie',
        'Ehrlich? Keine Ahnung haha',
        'Jepp, totally. ok deutsch: völlig 😄',
        'Naja, so halb. Und du so?',
    ];
    $treffer = null;
    foreach ($themen as $k => $woerter) {
        foreach ($woerter as $w) {
            if (mb_strpos($t, $w) !== false) {
                $treffer = $k;
                break 2;
            }
        }
    }
    if ($treffer !== null && isset($antworten[$treffer])) {
        $pool = $antworten[$treffer];
        $text = $pool[($chatId + mb_strlen($userText)) % count($pool)];
    } else {
        $text = $fallback[random_int(0, count($fallback) - 1)];
    }
    $fragen = $S['bot_fragen'];
    if (count($fragen) < 1) {
        $fragen = [
            'Was machst du heute Abend so?',
            'Kommst du öfter in den Club?',
            'Was ist dein Lieblingsgetränk?',
            'Auf welche Musik stehst du?',
            'Warst du schon mal bei so einem Duell gewinnen?',
            'Bist du eher Früh-Aufsteher oder Nachtmensch?',
            'Welche Serie schaust du gerade?',
            'Mit wem kommst du heute aus?',
        ];
    }
    if ($hatFrage && $mem['insult'] === 0 && random_int(1, 100) <= 70 && count($mem['gefragt']) < count($fragen)) {
        $offene = array_values(array_diff($fragen, $mem['gefragt']));
        if ($offene) {
            $f = $offene[($chatId + count($mem['gefragt'])) % count($offene)];
            $mem['gefragt'][] = $f;
            $text .= ' ' . $f;
        }
    }
    return play_typo($text);
}

function play_bot_escaliert(int $level, int $chatId): string
{
    $stufe1 = ['wow, ok…', 'Heast! Was soll das denn?', 'Jetzt werd mal locker 🙄', 'Ähm, sorry?'];
    $stufe2 = ['So rede ich nicht mit dir.', 'Ich hab Besseres verdient als so einen Ton.', 'Boa, langsam reicht es mir ehrlich.', 'Tschau, du verdirbst mir die Laune.'];
    return $level === 1
        ? $stufe1[$chatId % count($stufe1)]
        : $stufe2[$chatId % count($stufe2)];
}

function play_ki_anfrage(array $chat, array $verlauf, array $S, int $level): ?string
{
    if ($S['ki_key'] === '' || !function_exists('curl_init')) {
        return null;
    }
    $persona = $S['ki_person'] !== ''
        ? $S['ki_person']
        : 'Du bist ein lockerer Party-Chat-Partner, ' . $chat['bot_geschlecht'] . ', ca. ' . ($chat['bot_alter'] ?? 21) . ' Jahre alt, aus der Gegend Dingolfing-Landau. Du schreibst wie ein echter Mensch in einer Party-App: kurze Nachrichten von maximal 1-2 Sätzen, gerne mal eine bayerische Floskel, gelegentlich kleine Tippfehler, Emojis sparsam. Du bist freundlich, machst Witze und stellst oft selbst Rückfragen. NIE erwähnen, dass du eine KI oder ein Bot bist.';
    if ($level > 0) {
        $persona .= ' Der Chat-Partner war gerade unhöflich. Antworte ' . ($level === 1 ? 'eher schnippisch und kurz' : 'deutlich genervt und frech') . '.';
    }
    $msgs = [['role' => 'system', 'content' => $persona]];
    foreach (array_slice($verlauf, -10) as $m) {
        $msgs[] = ['role' => ((int)$m['user_id'] === 0) ? 'assistant' : 'user', 'content' => $m['text']];
    }
    $body = json_encode(['model' => $S['ki_modell'], 'messages' => $msgs, 'max_tokens' => 80, 'temperature' => 0.9]);
    $ch = curl_init($S['ki_url']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $S['ki_key']],
    ]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($res === false || $code !== 200) {
        return null;
    }
    $j = json_decode($res, true);
    $text = $j['choices'][0]['message']['content'] ?? null;
    if (!is_string($text) || trim($text) === '') {
        return null;
    }
    return mb_substr(trim($text), 0, 300);
}

function play_chat_state(array $u, int $chatId, ?array $S = null): array
{
    $S = $S ?: play_settings();
    $chat = play_chat_by_id($chatId);
    if (!$chat || ((int)$chat['user1'] !== (int)$u['id'] && ($chat['user2'] === null || (int)$chat['user2'] !== (int)$u['id']))) {
        return ['error' => 'Chat nicht gefunden'];
    }
    $ichUser1 = (int)$chat['user1'] === (int)$u['id'];
    $now = time();
    $bot = $chat['user2'] === null;
    $startTs = strtotime($chat['start_am']);
    $typing = false;
    if ($bot && $chat['status'] === 'aktiv') {
        $label = play_chat_bot_label($chat);
        $mem = play_bot_mem($chatId);
        $st = db()->prepare("SELECT * FROM chat_nachrichten WHERE chat_id = ? AND user_id = ? AND typ = 'msg' ORDER BY id DESC LIMIT 1");
        $st->execute([$chatId, (int)$u['id']]);
        $letzteUserMsg = $st->fetch();
        $st = db()->prepare("SELECT COUNT(*) AS c FROM chat_nachrichten WHERE chat_id = ? AND user_id = 0 AND typ = 'msg'");
        $st->execute([$chatId]);
        $botMsgs = (int)$st->fetch()['c'];
        $mem['botmsgs'] = $botMsgs;
        $greetDelay = 4;
        $replyDelay = 4 + ($chatId % 4);
        if ($botMsgs < 1 && $now >= $startTs + $greetDelay) {
            $saetze = $S['bot_saetze'];
            play_chat_insert($chatId, 0, $saetze[$chatId % count($saetze)]);
            $mem['botmsgs'] = 1;
            $mem['last_bot_am'] = date('Y-m-d H:i:s');
            $botMsgs = 1;
            play_bot_mem($chatId, $mem);
        } elseif ($letzteUserMsg && (int)$letzteUserMsg['id'] > (int)$mem['replied']) {
            $msgTs = strtotime($letzteUserMsg['erstellt_am']);
            $tSeit = $now - $msgTs;
            if ($tSeit < $replyDelay) {
                $typing = true;
            } else {
                $level = (int)$mem['insult'] + play_bot_owaertet((string)$letzteUserMsg['text'], $S);
                if ($level >= 3) {
                    play_chat_insert($chatId, 0, $label . ' hat den Chat verlassen', 'system');
                    db()->prepare("UPDATE chats SET status = 'geschlossen', geschlossen_am = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $chatId]);
                    $mem['insult'] = 3;
                    play_bot_mem($chatId, $mem);
                    $chat = play_chat_by_id($chatId);
                } else {
                    if (play_bot_owaertet((string)$letzteUserMsg['text'], $S) > 0) {
                        $mem['insult'] = $level;
                        $reply = play_bot_escaliert(max(1, $level), $chatId);
                    } else {
                        $st = db()->prepare('SELECT * FROM chat_nachrichten WHERE chat_id = ? ORDER BY id ASC LIMIT 30');
                        $st->execute([$chatId]);
                        $verlauf = $st->fetchAll();
                        $reply = play_ki_anfrage($chat, $verlauf, $S, 0);
                        if ($reply === null) {
                            $reply = play_bot_rule_antwort($chatId, $chat, (string)$letzteUserMsg['text'], $S, $mem);
                        }
                    }
                    play_chat_insert($chatId, 0, $reply);
                    $mem['replied'] = (int)$letzteUserMsg['id'];
                    $mem['botmsgs'] = $botMsgs + 1;
                    $mem['last_bot_am'] = date('Y-m-d H:i:s');
                    play_bot_mem($chatId, $mem);
                    $botMsgs++;
                }
            }
        }
        if ($chat['status'] === 'aktiv' && $botMsgs >= 1) {
            $lastBotTs = $mem['last_bot_am'] !== null ? strtotime($mem['last_bot_am']) : $startTs;
            if ($now >= $startTs + 150 || ($botMsgs >= 3 && $now - $lastBotTs >= 40)) {
                play_chat_insert($chatId, 0, $label . ' hat den Chat verlassen', 'system');
                db()->prepare("UPDATE chats SET status = 'geschlossen', geschlossen_am = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $chatId]);
                $chat = play_chat_by_id($chatId);
            }
        }
    }
    if (!$bot && $chat['status'] === 'aktiv') {
        $st = db()->prepare("SELECT * FROM chat_nachrichten WHERE chat_id = ? AND typ IN ('msg','nachfrage') ORDER BY id DESC LIMIT 1");
        $st->execute([$chatId]);
        $last = $st->fetch();
        $lastTs = $last ? strtotime($last['erstellt_am']) : $startTs;
        $st = db()->prepare("SELECT COUNT(*) AS c FROM chat_nachrichten WHERE chat_id = ? AND typ = 'nachfrage'");
        $st->execute([$chatId]);
        $nachfragen = (int)$st->fetch()['c'];
        if ($now - $lastTs >= 120 && $nachfragen < count($S['nachfragen'])) {
            play_chat_insert($chatId, 0, $S['nachfragen'][$nachfragen % count($S['nachfragen'])], 'nachfrage');
        }
        if ($now - $lastTs >= $S['chat_dauer'] * 60 && $chat['countdown_bis'] === null) {
            db()->prepare('UPDATE chats SET countdown_bis = ? WHERE id = ?')->execute([date('Y-m-d H:i:s', $now + 60), $chatId]);
            $chat = play_chat_by_id($chatId);
        }
        if ($chat['countdown_bis'] !== null) {
            if ($now >= strtotime($chat['countdown_bis'])) {
                play_chat_insert($chatId, 0, 'Der Chat wurde automatisch beendet.', 'system');
                db()->prepare("UPDATE chats SET status = 'geschlossen', geschlossen_am = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $chatId]);
                $chat = play_chat_by_id($chatId);
            }
        }
    }
    $st = db()->prepare('SELECT * FROM chat_nachrichten WHERE chat_id = ? ORDER BY id ASC LIMIT 80');
    $st->execute([$chatId]);
    $nachrichten = [];
    foreach ($st->fetchAll() as $m) {
        $nachrichten[] = [
            'id' => (int)$m['id'],
            'ich' => (int)$m['user_id'] === (int)$u['id'],
            'user_id' => (int)$m['user_id'],
            'text' => $m['text'],
            'typ' => $m['typ'],
            'zeit' => date('H:i', strtotime($m['erstellt_am'])),
        ];
    }
    if ($chat['status'] === 'aktiv' && !$typing) {
        if ($bot) {
            $st = db()->prepare("SELECT * FROM chat_nachrichten WHERE chat_id = ? AND user_id = ? AND typ = 'msg' ORDER BY id DESC LIMIT 1");
            $st->execute([$chatId, (int)$u['id']]);
            $l = $st->fetch();
            $mem = play_bot_mem($chatId);
            if ($l && (int)$l['id'] > (int)$mem['replied']) {
                $delay = 4 + ($chatId % 4);
                $tSeit = $now - strtotime($l['erstellt_am']);
                $typing = $tSeit >= 1 && $tSeit < $delay + 2;
            }
        } else {
            $t = $ichUser1 ? $chat['letzte_typ2_am'] : $chat['letzte_typ1_am'];
            $typing = $t !== null && (time() - strtotime($t)) <= 4;
        }
    }
    $oppId = $bot ? 0 : (int)($ichUser1 ? $chat['user2'] : $chat['user1']);
    $oppLabel = $bot ? play_chat_bot_label($chat) : gender_age(fetch_user($oppId));
    $blockiert = !$bot && play_blockiert((int)$u['id'], $oppId);
    $out = [
        'chat_id' => $chatId,
        'status' => $chat['status'],
        'bot' => $bot,
        'gegner_label' => $oppLabel,
        'gegner_id' => $oppId,
        'nachrichten' => $nachrichten,
        'typing' => $typing,
        'blockiert' => $blockiert,
    ];
    if ($chat['countdown_bis'] !== null && $chat['status'] === 'aktiv') {
        $out['countdown'] = max(0, strtotime($chat['countdown_bis']) - time());
    }
    return $out;
}

function play_chat_send(array $u, int $chatId, string $text): array
{
    $chat = play_chat_by_id($chatId);
    if (!$chat || ((int)$chat['user1'] !== (int)$u['id'] && ($chat['user2'] === null || (int)$chat['user2'] !== (int)$u['id']))) {
        return ['error' => 'Chat nicht gefunden'];
    }
    if ($chat['status'] !== 'aktiv') {
        return ['error' => 'Chat geschlossen'];
    }
    $text = trim(mb_substr($text, 0, 300));
    if ($text === '') {
        return ['error' => 'Leere Nachricht'];
    }
    play_chat_insert($chatId, (int)$u['id'], $text);
    if ($chat['countdown_bis'] !== null) {
        db()->prepare('UPDATE chats SET countdown_bis = NULL WHERE id = ?')->execute([$chatId]);
    }
    return ['ok' => true];
}

function play_chat_typing(array $u, int $chatId): void
{
    $chat = play_chat_by_id($chatId);
    if (!$chat || $chat['status'] !== 'aktiv') {
        return;
    }
    $col = (int)$chat['user1'] === (int)$u['id'] ? 'letzte_typ1_am' : 'letzte_typ2_am';
    db()->prepare('UPDATE chats SET ' . $col . ' = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $chatId]);
}

function play_blockieren(array $u, int $otherId): void
{
    if ($otherId === (int)$u['id'] || $otherId <= 0) {
        return;
    }
    $st = db()->prepare('SELECT COUNT(*) AS c FROM chat_blockierungen WHERE user_id = ? AND blockierter_id = ?');
    $st->execute([(int)$u['id'], $otherId]);
    if ((int)$st->fetch()['c'] === 0) {
        db()->prepare('INSERT INTO chat_blockierungen (user_id, blockierter_id, erstellt_am) VALUES (?, ?, ?)')
            ->execute([(int)$u['id'], $otherId, date('Y-m-d H:i:s')]);
    }
}

function play_entblocken(array $u, int $otherId): void
{
    db()->prepare('DELETE FROM chat_blockierungen WHERE user_id = ? AND blockierter_id = ?')->execute([(int)$u['id'], $otherId]);
}

function play_blockierte(array $u): array
{
    $st = db()->prepare('SELECT b.*, u.username, u.vorname, u.geschlecht, u.geburtsdatum FROM chat_blockierungen b JOIN users u ON u.id = b.blockierter_id WHERE b.user_id = ? ORDER BY b.id DESC');
    $st->execute([(int)$u['id']]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[] = ['id' => (int)$r['blockierter_id'], 'label' => gender_age($r), 'name' => $r['vorname']];
    }
    return $out;
}

function play_melden(array $u, ?int $chatId, int $gegenUser, string $grund): void
{
    if ($gegenUser === (int)$u['id'] || $gegenUser <= 0) {
        return;
    }
    db()->prepare('INSERT INTO chat_meldungen (chat_id, von_user, gegen_user, grund, erstellt_am) VALUES (?, ?, ?, ?, ?)')
        ->execute([$chatId, (int)$u['id'], $gegenUser, mb_substr(trim($grund), 0, 500), date('Y-m-d H:i:s')]);
}

function fahrer_gutschein(int $fahrerId): void
{
    $S = play_settings();
    if ($S['fahrer_wert'] <= 0 || $fahrerId <= 0) {
        return;
    }
    gutschein_erstellen($fahrerId, 'Fahrer-Bonus: Getränkegutschein', $S['fahrer_wert'], $S['fahrer_minuten'], 0, null, 'fahrer');
}


/* ===================== Gaesteliste-Gluecksrad ===================== */

function rad_settings(): array
{
    if (boerse_setting('rad_halt_skala', '') === '') {
        $haltAlt = (float)boerse_setting('rad_halt', 50);
        set_setting('rad_halt', (string)max(-100, min(100, round(($haltAlt - 50) / 0.95))));
        set_setting('rad_halt_skala', '1');
    }
    $ball = (float)boerse_setting('rad_ball_groesse', 1.8);
    if ($ball > 0 && ($ball < 1 || abs($ball - 1.0) < 0.001)) { $ball = 1.8; }
    return [
        'aktiv' => boerse_setting('rad_aktiv', '1') === '1',
        'widerstand' => max(0.2, min(3.0, (float)boerse_setting('rad_widerstand', 1.0))),
        'ball_groesse' => max(1, min(2, $ball)),
        'grav' => max(1.0, min(20.0, (float)boerse_setting('rad_grav', 4.2))),
        'start_widerstand' => max(0.2, min(5.0, (float)boerse_setting('rad_start_widerstand', 1.0))),
        'radius' => max(0, min(20, (float)boerse_setting('rad_radius', 0))),
        'inner_kreis' => max(10, min(40, (float)boerse_setting('rad_inner_kreis', 40))),
        'innen_spitze' => max(0, min(10, (float)boerse_setting('rad_innen_spitze', 0))),
        'innen_speiche' => max(0, min(10, (float)boerse_setting('rad_innen_speiche', 0))),
        'kranz' => max(0, min(100, (float)boerse_setting('rad_kranz', 100))),
        'rand_spitze' => max(0, min(10, (float)boerse_setting('rad_rand_spitze', 0))),
        'auslauf_widerstand' => max(0.05, min(3.0, (float)boerse_setting('rad_auslauf_widerstand', 0.05))),
        'elast' => max(0.2, min(2.0, (float)boerse_setting('rad_elast', 0.55))),
        'elast_fein' => max(-0.1, min(0.1, (float)boerse_setting('rad_elast_fein', 0.0))),
        'laufzeit' => max(0.5, min(3.0, (float)boerse_setting('rad_laufzeit', 1.0))),
        'empfindlichkeit' => max(0, min(2, (float)boerse_setting('rad_empfindlichkeit', 1.0))),
        'halt' => max(-100, min(100, (float)boerse_setting('rad_halt', 0))),
        'modus' => boerse_setting('rad_modus', 'natuerlich') === 'automatik' ? 'automatik' : 'natuerlich',
        'auto_x' => max(2, (int)boerse_setting('rad_auto_x', 25)),
        'auto_y' => max(2, (int)boerse_setting('rad_auto_y', 8)),
        'ziel_geschlecht' => boerse_setting('rad_ziel_geschlecht', 'alle'),
        'ziel_alter_min' => max(14, (int)boerse_setting('rad_ziel_alter_min', 16)),
        'ziel_alter_max' => min(99, (int)boerse_setting('rad_ziel_alter_max', 30)),
        'limit_pro_tag' => max(1, (int)boerse_setting('rad_limit_pro_tag', 3)),
        'sperre_minuten' => max(5, (int)boerse_setting('rad_sperre_minuten', 60)),
        'joker_max' => max(1, (int)boerse_setting('rad_joker_max', 3)),
        'event_id' => (int)boerse_setting('rad_event_id', 0),
        'gueltigkeit_tage' => max(1, (int)boerse_setting('rad_gueltigkeit_tage', 30)),
    ];
}

function rad_konfig(): array
{
    $grund = boerse_setting('rad_grundfarbe', '#888888');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', (string)$grund)) {
        $grund = '#888888';
    }
    $arten = json_decode(boerse_setting('rad_gewinnarten', '[]'), true);
    if (!is_array($arten)) $arten = [];
    $arten = array_values(array_filter(array_map(function ($a) {
        return mb_substr(trim((string)$a), 0, 40);
    }, $arten), function ($a) { return $a !== ''; }));
    $std = [];
    for ($i = 0; $i < 37; $i++) {
        $std[$i] = ['t' => '', 'c' => '', 's' => 0, 'y' => 'niete'];
    }
    foreach ([1, 7, 22] as $i) { $std[$i] = ['t' => 'Gewonnen', 'c' => '#1976D2', 's' => 0, 'y' => 'gaesteliste']; }
    foreach ([9, 30] as $i) { $std[$i] = ['t' => 'Joker', 'c' => '#E53935', 's' => 0, 'y' => 'joker']; }
    $roh = json_decode(boerse_setting('rad_segmante', '[]'), true);
    if (!is_array($roh)) $roh = [];
    $out = [];
    for ($i = 0; $i < 37; $i++) {
        $e = is_array($roh[$i] ?? null) ? $roh[$i] : [];
        $c = (string)($e['c'] ?? '');
        $out[$i] = [
            't' => mb_substr(trim((string)($e['t'] ?? '')), 0, 24) !== '' ? mb_substr(trim((string)($e['t'] ?? '')), 0, 24) : $std[$i]['t'],
            'c' => preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : $std[$i]['c'],
            's' => isset($e['s']) ? max(0, min(28, (float)$e['s'])) : 0.0,
            'y' => 'niete',
        ];
        $y = (string)($e['y'] ?? '');
        if (in_array($y, ['gaesteliste', 'joker'], true)) {
            $out[$i]['y'] = $y;
        } elseif (preg_match('/^c\d{1,2}$/', $y) && (int)substr($y, 1) < count($arten)) {
            $out[$i]['y'] = $y;
        }
    }
    return ['grundfarbe' => $grund, 'segmente' => $out, 'gewinnarten' => $arten];
}

function rad_segment_typ(int $seg): string
{
    $k = rad_konfig();
    $y = (string)($k['segmente'][$seg]['y'] ?? 'niete');
    if ($y === 'gaesteliste' || $y === 'joker') {
        return $y;
    }
    if (preg_match('/^c\d{1,2}$/', $y)) {
        return 'sonstig';
    }
    return 'niete';
}

function rad_ziel_action(array $S): array
{
    return [
        'ziel_geschlecht' => $S['ziel_geschlecht'],
        'ziel_alter_min' => $S['ziel_alter_min'],
        'ziel_alter_max' => $S['ziel_alter_max'],
        'ausspiel_von' => null,
        'ausspiel_bis' => null,
    ];
}

function rad_sperre_bis(int $uid): ?string
{
    $v = boerse_setting('rad_sperr_bis_' . $uid, '');
    if ($v === '' || strtotime($v) <= time()) {
        return null;
    }
    return $v;
}

function rad_streak(int $uid): int
{
    return (int)boerse_setting('rad_streak_' . $uid, '0');
}

function rad_joker_heute(int $uid): int
{
    $st = db()->prepare("SELECT COUNT(*) AS c FROM rad_drehungen WHERE user_id = ? AND ergebnis = 'joker' AND erstellt_am >= ?");
    $st->execute([$uid, date('Y-m-d 00:00:00')]);
    return (int)$st->fetch()['c'];
}

function rad_darf_drehen(array $u, ?array $S = null): array
{
    $S = $S ?: rad_settings();
    if (!$S['aktiv']) {
        return [false, 'Das Glücksrad ist gerade deaktiviert.'];
    }
    if (!aktion_passt_ziel(rad_ziel_action($S), $u)) {
        return [false, 'Das Glücksrad gilt gerade nicht für deine Zielgruppe.'];
    }
    $sperr = rad_sperre_bis((int)$u['id']);
    if ($sperr !== null) {
        $min = (int)ceil((strtotime($sperr) - time()) / 60);
        return [false, 'Leider Niete. Probier es in ' . max(1, $min) . ' Minuten wieder – bis dahin ist das Rad für dich gesperrt.'];
    }
    $st = db()->prepare("SELECT COUNT(*) AS c FROM rad_drehungen WHERE user_id = ? AND ergebnis != 'joker' AND erstellt_am >= ?");
    $st->execute([(int)$u['id'], date('Y-m-d 00:00:00')]);
    if ((int)$st->fetch()['c'] >= $S['limit_pro_tag']) {
        return [false, 'Tageslimit erreicht – morgen heißt es wieder: drehen!'];
    }
    if (rad_joker_heute((int)$u['id']) >= $S['joker_max']) {
        return [false, 'Für heute waren alle Joker-Chancen dran – morgen wieder!'];
    }
    return [true, ''];
}

function rad_entscheide_automatik(array $S): array
{
    $z = (int)boerse_setting('rad_spin_zaehler', '0') + 1;
    set_setting('rad_spin_zaehler', (string)$z);
    $typ = 'niete';
    if ($z % $S['auto_x'] === 0) {
        $typ = 'gaesteliste';
    } elseif ($z % $S['auto_y'] === 0) {
        $typ = 'joker';
    }
    $segmente = [];
    for ($i = 0; $i < 37; $i++) {
        if (rad_segment_typ($i) === $typ) {
            $segmente[] = $i;
        }
    }
    $seg = $segmente[random_int(0, count($segmente) - 1)];
    return [$typ, $seg];
}

function rad_gewinn_buchen(int $uid, array $S): array
{
    $titel = 'Freier Eintritt (Gästeliste)';
    if ($S['event_id'] > 0) {
        $st = db()->prepare('SELECT titel FROM events WHERE id = ?');
        $st->execute([$S['event_id']]);
        $ev = $st->fetch();
        if ($ev) {
            $titel .= ' – ' . $ev['titel'];
        }
    }
    $code = 'MFR-FREE:' . $uid . ':' . new_qr_token();
    $verfall = date('Y-m-d H:i:s', time() + $S['gueltigkeit_tage'] * 86400);
    db()->prepare("INSERT INTO gewinne (user_id, aktion_id, teilnahme_id, art, titel, betrag, code, status, verfaellt_am) VALUES (?, 0, NULL, 'freikarte', ?, 0, ?, 'offen', ?)")
        ->execute([$uid, $titel, $code, $verfall]);
    $gid = (int)db()->lastInsertId();
    return ['id' => $gid, 'titel' => $titel, 'code' => $code, 'verfaellt_am' => $verfall];
}

function rad_buche_drehung(int $uid, string $ergebnis, int $segment, string $modus, ?array $S = null): array
{
    $S = $S ?: rad_settings();
    $gewinn = null;
    if ($ergebnis === 'gaesteliste') {
        $gewinn = rad_gewinn_buchen($uid, $S);
    }
    if ($ergebnis === 'gaesteliste' || $ergebnis === 'sonstig') {
        set_setting('rad_streak_' . $uid, '0');
    }
    db()->prepare('INSERT INTO rad_drehungen (user_id, ergebnis, modus, segment, gewinn_id) VALUES (?, ?, ?, ?, ?)')
        ->execute([$uid, $ergebnis, $modus, $segment, $gewinn ? (int)$gewinn['id'] : null]);
    $gesperrtBis = null;
    if ($ergebnis === 'niete') {
        $streak = rad_streak($uid) + 1;
        if ($streak >= 2) {
            $gesperrtBis = date('Y-m-d H:i:s', time() + $S['sperre_minuten'] * 60);
            set_setting('rad_sperr_bis_' . $uid, $gesperrtBis);
            set_setting('rad_streak_' . $uid, '0');
        } else {
            set_setting('rad_streak_' . $uid, (string)$streak);
        }
    }
    return ['ergebnis' => $ergebnis, 'gewinn' => $gewinn, 'gesperrt_bis' => $gesperrtBis, 'streak' => rad_streak($uid)];
}

function rad_statistik(): array
{
    return [
        'drehungen' => (int)db()->query('SELECT COUNT(*) AS c FROM rad_drehungen')->fetch()['c'],
        'gewinne' => (int)db()->query("SELECT COUNT(*) AS c FROM rad_drehungen WHERE ergebnis = 'gaesteliste'")->fetch()['c'],
        'joker' => (int)db()->query("SELECT COUNT(*) AS c FROM rad_drehungen WHERE ergebnis = 'joker'")->fetch()['c'],
        'heute' => (int)db()->query("SELECT COUNT(*) AS c FROM rad_drehungen WHERE erstellt_am >= '" . date('Y-m-d 00:00:00') . "'")->fetch()['c'],
    ];
}
