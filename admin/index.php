<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Admin';
$base = '../';
$u = require_admin();

$stats = [
    'nutzer' => (int)db()->query('SELECT COUNT(*) AS c FROM users')->fetch()['c'],
    'events' => (int)db()->query('SELECT COUNT(*) AS c FROM events')->fetch()['c'],
    'angebote' => (int)db()->query('SELECT COUNT(*) AS c FROM ride_offers WHERE aktiv = 1')->fetch()['c'],
    'gesuche' => (int)db()->query("SELECT COUNT(*) AS c FROM ride_requests WHERE status = 'offen'")->fetch()['c'],
    'fahrten' => (int)db()->query("SELECT COUNT(*) AS c FROM rides WHERE status IN ('reserviert','unterwegs')")->fetch()['c'],
    'guthaben' => (float)db()->query('SELECT COALESCE(SUM(guthaben), 0) AS c FROM users')->fetch()['c'],
];

include __DIR__ . '/../header.php';
?>

<h1>⚙️ Admin-Backend</h1>
<p class="muted">Eingeloggt als <?= h($u['username']) ?></p>

<div class="grid">
    <?php foreach ([
        ['👥', 'Gästekartei', 'Benutzerdatenbank: alle Angaben in einer Zeile', 'gaeste.php'],
        ['📍', 'Event-Location', 'Club-Standort auf der Karte festlegen', 'location.php'],
        ['🎉', 'Events verwalten', 'Nächste Events pflegen', 'events.php'],
        ['🗺️', 'Fahrten & Gesuche', 'Gelbe Streifen & Gesuche löschen', 'fahrten.php'],
        ['📷', 'QR scannen (Theke)', 'Bezahlung per Besucher-QR & Freikarten', 'scan.php'],
        ['🎯', 'Aktionen & Spiele', 'Gewinnspiele für Zielgruppen (Quiz, Rad, Rubbellos)', 'aktionen.php'],
        ['🎵', 'DJ-Chart-Game', 'Song-Pool, Runden starten & Auszahlung', 'charts.php'],
        ['📈', 'Börsencrash', 'Getränke-Kurse, Mechanik & Marktereignisse', 'boerse.php'],
        ['📊', 'Umsatz-Analyse', 'Verkäufe, Check-ins & Umfrage-Trends', 'umsatz.php'],
        ['⚡', 'Trend-Umfragen', 'Einmalige Gästefragen & Ausspielung', 'umfragen.php'],
        ['📊', 'Statistiken', 'Teilnahmen, Auszahlungsquote, Geschlecht & Alter', 'statistik.php'],
        ['🎟️', 'Tickets & Preise', 'Ticket-Typen, Bedingungen & Zielgruppen', 'tickets.php'],
        ['🚕', 'Partytaxi & 50/50', 'Korridore, Touren, Abrechnung & Erstattung', 'taxi.php'],
        ['🚧', 'Personenschranke & Störungen', 'Ausgangs-Scans, Noch-im-Haus & Hotspots', 'schranke.php'],
        ['🎂', 'Geburtstags-Paket', 'Popup, Freunde einladen & Gruppen-Check-in', 'geburtstag.php'],
        ['⭐', 'Bonus-System', 'Punkte, Rangliste, Geschenke & Gold-Card', 'bonus.php'],
        ['💘', 'Herzblatt / Single-Party', 'Sticker-Nummern, Beamer-Nachrichten & Moderation', 'herzblatt.php'],
        ['🎮', 'Playroom', 'Spiele, Gewinnhöhe, Bot-Quoten, Chat & Meldungen', 'playroom.php'],
        ['🎟', 'Gästeliste-Glücksrad', 'Widerstand, Automatik x/y, Zielgruppen & Gewinne', 'gaesteliste.php'],
        ['🍹', 'Getränkekarte', 'Getränke verwalten, Massen-Preise, Börsen-Basis', 'getraenke.php'],
        ['🚫', 'Sperren', 'Störenfriede identifizieren & sperren', 'sperren.php'],
        ['📒', 'Transaktionen', 'Alle Kontobewegungen', 'transactions.php'],
    ] as $item): ?>
        <div class="card">
            <h3><?= $item[0] ?> <?= $item[1] ?></h3>
            <p class="muted"><?= $item[2] ?></p>
            <a class="btn" href="<?= $item[3] ?>">Öffnen</a>
        </div>
    <?php endforeach; ?>
</div>

<div class="card">
    <h2>Übersicht</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Nutzer</th><th>Events</th><th>Aktive Angebote</th><th>Offene Gesuche</th><th>Laufende Fahrten</th><th>Guthaben gesamt</th></tr>
            <tr>
                <td><?= $stats['nutzer'] ?></td>
                <td><?= $stats['events'] ?></td>
                <td><?= $stats['angebote'] ?></td>
                <td><?= $stats['gesuche'] ?></td>
                <td><?= $stats['fahrten'] ?></td>
                <td><strong><?= money($stats['guthaben']) ?></strong></td>
            </tr>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
