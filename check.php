<?php
require_once __DIR__ . '/lib.php';

header('Content-Type: text/html; charset=utf-8');
echo '<h1>🔧 Mitfahr-Radar Diagnose</h1>';
echo '<p style="font-family:monospace;background:#f4f4f4;padding:4px 8px;display:inline-block">PHP-Version: ' . PHP_VERSION . '</p><br>';
echo '<p style="font-family:monospace;background:#fff3cd;padding:4px 8px;display:inline-block"><b>Skript-Stand: ' . (defined('APP_BUILD') ? APP_BUILD : 'UNBEKANNT (config.php ist alt!)') . '</b> &middot; db.php auf Server vom: ' . date('d.m.Y H:i:s', @filemtime(__DIR__ . '/db.php') ?: 0) . '</p>';

$radDateien = [
    'gaesteliste.php' => 'Glücksrad-Seite',
    'gaesteliste.js' => 'Glücksrad-Skript (Physik)',
    'api_gaesteliste.php' => 'Glücksrad-API',
    'admin/gaesteliste.php' => 'Glücksrad-Backend',
    'lib.php' => 'Bibliothek (Rad-Funktionen)',
    'db.php' => 'Datenbank-Schema',
    'quiz_fragen_300.php' => '300 Quizfragen',
    'api_spiel.php' => 'Aktions-API (Quiz-Fix)',
    'style.css' => 'Styles',
    'config.php' => 'Konfiguration',
];
echo '<h3>📄 Dateien auf dem Server</h3>';
echo '<table style="font-family:monospace;font-size:13px;border-collapse:collapse">';
foreach ($radDateien as $datei => $zweck) {
    $pfad = __DIR__ . '/' . $datei;
    if (is_file($pfad)) {
        $alter = date('d.m. H:i', (int)@filemtime($pfad));
        echo '<tr><td style="padding:2px 10px;color:#0a7a0a">✅ ' . htmlspecialchars($datei) . '</td><td style="color:#666">' . htmlspecialchars($zweck) . ' · Stand ' . $alter . '</td></tr>';
    } else {
        echo '<tr><td style="padding:2px 10px;color:#b00;font-weight:bold">❌ FEHLT: ' . htmlspecialchars($datei) . '</td><td style="color:#666">' . htmlspecialchars($zweck) . '</td></tr>';
    }
}
echo '</table>';

echo '<h3>🎡 Rad-Funktionen in lib.php</h3>';
foreach (['rad_settings', 'rad_darf_drehen', 'rad_buche_drehung', 'quiz_fragen_seed_300', 'play_settings'] as $fn) {
    echo is_callable($fn) || function_exists($fn)
        ? '<p style="font-family:monospace;color:#0a7a0a;margin:2px 0">✅ ' . $fn . '() vorhanden</p>'
        : '<p style="font-family:monospace;color:#b00;margin:2px 0">❌ ' . $fn . '() FEHLT – lib.php ist alt!</p>';
}

function diag(string $titel, callable $fn): void
{
    echo '<h3>' . htmlspecialchars($titel) . '</h3>';
    try {
        $r = $fn();
        echo '<p style="color:#0a7a0a;font-family:monospace">✅ OK' . ($r !== null && $r !== '' ? ' — ' . htmlspecialchars((string)$r) : '') . '</p>';
    } catch (Throwable $e) {
        echo '<p style="color:#b00;font-family:monospace;white-space:pre-wrap">❌ ' . get_class($e) . ': ' . htmlspecialchars($e->getMessage()) . "\n" . htmlspecialchars($e->getTraceAsString()) . '</p>';
    }
}

diag('Konfiguration laden (config.php)', function () {
    return 'APP_NAME=' . APP_NAME . ', DB_DRIVER=' . DB_DRIVER;
});

diag('Datenbank-Verbindung + Tabellen anlegen (db.php)', function () {
    $pdo = db();
    return 'Verbunden: ' . $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
});

diag('Tabellen vorhanden', function () {
    $erwartet = ['users', 'events', 'rides', 'ride_requests', 'settings', 'notifications', 'aktionen', 'spiel_teilnahmen', 'gewinne', 'charts_songs', 'charts_runden', 'charts_votes', 'boerse_drinks', 'boerse_history', 'ticket_typen', 'tickets', 'geburtstag_pakete', 'geburtstag_gaeste', 'stoerungen', 'checkouts', 'aktion_views', 'taxi_touren', 'taxi_buchungen', 'bonus_punkte', 'bonus_geschenke', 'herz_vorschlaege', 'herz_vorschlag_genutzt', 'herz_nachrichten', 'getraenke', 'bestellungen', 'bestellung_positionen', 'gutscheine', 'playroom_spiele', 'chats', 'chat_nachrichten', 'chat_blockierungen', 'chat_meldungen', 'rad_drehungen'];
    $fehlen = [];
    foreach ($erwartet as $t) {
        $st = db()->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?");
        $st->execute([$t]);
        if (!$st->fetch()) $fehlen[] = $t;
    }
    return $fehlen ? 'FEHLEN: ' . implode(', ', $fehlen) : 'Alle ' . count($erwartet) . ' Tabellen vorhanden';
});

diag('Wichtige Spalten vorhanden', function () {
    $checks = [
        ['users', 'taxi_5050'], ['users', 'sperre_bis'], ['users', 'lat'], ['users', 'lng'],
        ['tickets', 'checkin_am'], ['aktionen', 'ausspiel_prozent'], ['aktionen', 'wiederholungen'],
    ];
    $fehlen = [];
    foreach ($checks as [$t, $c]) {
        $st = db()->query("PRAGMA table_info($t)");
        $ok = false;
        foreach ($st->fetchAll() as $row) {
            if (strcasecmp((string)$row['name'], $c) === 0) { $ok = true; break; }
        }
        if (!$ok) $fehlen[] = "$t.$c";
    }
    return $fehlen ? 'FEHLEN: ' . implode(', ', $fehlen) : 'Alle Spalten vorhanden';
});

diag('Benutzer laden', function () {
    $n = (int)db()->query('SELECT COUNT(*) AS c FROM users')->fetch()['c'];
    $admin = db()->query('SELECT username FROM users WHERE is_admin = 1 LIMIT 1')->fetch();
    return $n . ' Benutzer, Admin: ' . ($admin['username'] ?? 'KEINER');
});

diag('Settings laden (set_setting/get_setting)', function () {
    $n = (int)db()->query('SELECT COUNT(*) AS c FROM settings')->fetch()['c'];
    return $n . ' Einstellungen gespeichert';
});

diag('Taxi-Einstellungen (taxi_settings)', function () {
    $S = taxi_settings();
    return 'aktiv=' . ($S['aktiv'] ? 'ja' : 'nein') . ', Korridore ' . $S['hin_von'] . '-' . $S['hin_bis'] . ' / ' . $S['rueck_von'] . '-' . $S['rueck_bis'] . ' Uhr, ' . $S['slot_min'] . ' Min.';
});

diag('data/ beschreibbar', function () {
    $pfad = __DIR__ . '/data';
    if (!is_dir($pfad)) return 'ORDNER FEHLT: data/';
    return is_writable($pfad) ? 'Ordner beschreibbar' : '⚠️ Ordner NICHT beschreibbar (Schreibrechte per FTP auf 755 oder 775 setzen!)';
});

diag('SQLite-Datei beschreibbar', function () {
    $pfad = __DIR__ . '/data/mitfahr-radar.sqlite';
    if (!file_exists($pfad)) return 'Datei existiert noch nicht (wird beim ersten Aufruf erstellt)';
    return is_writable($pfad) ? 'Datei beschreibbar' : '⚠️ Datei NICHT beschreibbar (Schreibrechte per FTP auf 664 oder 666 setzen!)';
});

diag('OSRM-Router erreichbar (Straßenkilometer)', function () {
    $ctx = stream_context_create(['http' => ['timeout' => 5]]);
    $raw = @file_get_contents('https://router.project-osrm.org/trip/v1/driving/12.48,48.62;12.49,48.63?roundtrip=true&source=first', false, $ctx);
    if ($raw === false) return '⚠️ Nicht erreichbar – System nutzt dann automatisch die Schätzung (Luftlinie × 1,3)';
    $d = json_decode($raw, true);
    return ($d['code'] ?? 'unbekannt') === 'Ok' ? 'Erreichbar, echte Routen möglich' : 'Antwort: ' . ($d['code'] ?? '?');
});

echo '<hr><p style="font-family:monospace;color:#555">Wenn hier alles ✅ ist, die Seite trotzdem Fehler 500 zeigt: Bitte lade testweise eine frische Kopie aller Dateien hoch und setze die Schreibrechte des Ordners <strong>data</strong> auf 755/775. Diese check.php danach löschen.</p>';
