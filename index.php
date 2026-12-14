<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Start';
$activePage = 'index';
$u = current_user();
$loc = event_location();
$events = db()->query('SELECT * FROM events ORDER BY datum ASC LIMIT 6')->fetchAll();
$notifs = [];
if ($u) {
    $st = db()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 12');
    $st->execute([(int)$u['id']]);
    $notifs = $st->fetchAll();
}
include __DIR__ . '/header.php';
?>

<section class="hero">
    <h1>🎉 Willkommen im <?= h(APP_NAME) ?></h1>
    <p>Deine Party-App: Events entdecken, Tickets kaufen, an der Theke per QR bezahlen und Mitfahrten über den Radar organisieren.</p>
    <?php if (!$u): ?>
        <p style="margin-top:12px"><a class="btn" href="login.php">Jetzt einloggen</a> <a class="btn ghost" href="register.php">Konto erstellen</a></p>
    <?php endif; ?>
</section>

<?php if ($u):
    $aktion = aktion_fuer_user($u);
    if ($aktion) aktion_view_speichern((int)$aktion['id'], (int)$u['id']);
    $chartRunde = charts_offene_runde();
    $boerseAktiv = (int)db()->query('SELECT COUNT(*) AS c FROM boerse_drinks WHERE aktiv = 1')->fetch()['c'];
    $Sgeb = geburtstag_settings();
    $bdayHeute = $Sgeb['aktiv'] && hat_geburtstag_heute($u) && !geburtstag_paket_offen((int)$u['id']) && empty($_COOKIE['bday_dismissed']);
?>
<?php if ($aktion): ?>
    <div class="card aktion-tile center">
        <h2>🎯 Aktion für dich: <?= h($aktion['titel']) ?></h2>
        <p><?= h($aktion['beschreibung'] ?: 'Jetzt mitspielen und Party-Guthaben gewinnen!') ?></p>
        <p>💰 Gewinn bis zu <strong><?= money((float)$aktion['preis']) ?></strong><?= (int)$aktion['freikarte_quote'] > 0 ? ' · oder eine 🎟️ Freikarte' : '' ?></p>
        <a class="btn" href="spiel.php?id=<?= (int)$aktion['id'] ?>">Jetzt mitspielen</a>
    </div>
<?php endif; ?>
<?php endif; ?>

<?php if ($u && $chartRunde): ?>
    <div class="card aktion-tile center">
        <h2>🎵 Welcher Song kommt als nächstes?</h2>
        <p class="muted">Der DJ zeigt <?= count(array_filter($chartRunde['songs_list'])) ?> Songs – tipp richtig und gewinn Party-Guthaben!</p>
        <a class="btn" href="charts.php">Zum DJ-Chart-Game</a>
    </div>
<?php endif; ?>

<?php if ($u && $boerseAktiv > 0): ?>
    <div class="card aktion-tile center">
        <h2>📈 Börsencrash</h2>
        <p class="muted">Getränke-Kurse steigen und crashen live – kauf schlau oder warte auf den Crash!</p>
        <a class="btn" href="boerse.php">Zur Getränke-Börse</a>
    </div>
<?php endif; ?>

<?php if ($u):
    $naechstesEvent = $events ? $events[0] : null;
    $ticketTypen = $naechstesEvent ? ticket_typen_fuer_event((int)$naechstesEvent['id'], $u) : [];
?>
<?php if ($naechstesEvent && $ticketTypen): ?>
    <div class="card aktion-tile center">
        <h2>🎟️ Ticket-Angebote: <?= h($naechstesEvent['titel']) ?></h2>
        <p class="muted"><?= implode(' · ', array_map(fn($t) => h($t['name']) . ' ' . ((float)$t['preis'] > 0 ? money((float)$t['preis']) : 'kostenlos') . ($t['einlass_bis'] ? ' (bis ' . h($t['einlass_bis']) . ' Uhr)' : ''), $ticketTypen)) ?></p>
        <a class="btn" href="tickets.php">Tickets ansehen & kaufen</a>
    </div>
<?php endif; ?>
<?php endif; ?>

<?php if ($bdayHeute): ?>
    <div class="bday-overlay" id="bday-overlay">
        <div class="bday-karte center">
            <div class="bday-emoji">🎂🎉</div>
            <h2>Alles Gute zum Geburtstag, <?= h($u['vorname']) ?>!</h2>
            <p>Du hast ein <strong>Gratis-Party-Paket für <?= (int)$Sgeb['personen'] ?> Freunde</strong> gewonnen!</p>
            <p class="muted">Gültig bis <?= h(date('d.m.Y', strtotime(geburtstag_gueltig_bis($Sgeb)))) ?>.
                Lade deine Freunde über die Suchfunktion (VORNAMETTMMJJJJ) hinzu und checkt zusammen ein.
               <?= $Sgeb['geschenk_aktiv'] ? ' Bei genug Leuten gibt’s obendrauf: ' . h($Sgeb['geschenk']) . '.' : '' ?></p>
            <a class="btn" href="geburtstag.php">🎟️ Jetzt Paket buchen</a>
            <button class="btn ghost" id="bday-spater" type="button">Später</button>
        </div>
    </div>
    <script>
    (function () {
        var x = document.getElementById('bday-spater');
        if (x) x.onclick = function () {
            document.getElementById('bday-overlay').remove();
            document.cookie = 'bday_dismissed=1; path=/; max-age=86400';
        };
    })();
    </script>
<?php endif; ?>

<?php if ($u && $notifs): ?>
    <div class="card">
        <h2>🔔 Benachrichtigungen</h2>
        <?php foreach ($notifs as $n): ?>
            <div class="notif <?= (int)$n['gelesen'] ? '' : 'unread' ?>">
                <div><?= h($n['text']) ?></div>
                <div class="time"><?= h(substr((string)$n['created_at'], 5, 11)) ?></div>
            </div>
        <?php endforeach; ?>
        <form method="post" action="api_notif.php">
            <button class="btn small ghost" type="submit">Alle als gelesen markieren</button>
        </form>
    </div>
<?php endif; ?>

<div class="card">
    <h2>📍 Nächste Events</h2>
    <p class="muted">Location: <strong><?= h($loc['name']) ?></strong></p>
    <div class="grid">
        <?php if (!$events): ?>
            <p class="muted">Noch keine Events angelegt.</p>
        <?php endif; ?>
        <?php foreach ($events as $e): ?>
            <div class="card event-card">
                <span class="date"><?= h(date('d.m.Y', strtotime($e['datum']))) ?></span>
                <h3><?= h($e['titel']) ?></h3>
                <p><?= h($e['beschreibung']) ?></p>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="grid">
    <div class="card">
        <h3>💳 An der Theke bezahlen</h3>
        <p class="muted">QR-Code generieren, an der Kasse scannen lassen, Guthaben wird direkt abgebucht.</p>
    </div>
    <div class="card">
        <h3>🗺️ Mitfahr-Radar</h3>
        <p class="muted">Fahrten anbieten oder Gesuche einstellen – das Radar zeigt automatisch, wer auf deinem Weg wohnt.</p>
    </div>
    <div class="card">
        <h3>💰 Guthaben</h3>
        <p class="muted">Party-Guthaben aufladen per PayPal, Stripe oder Überweisung und flexibel nutzen.</p>
    </div>
    <?php if (taxi_settings()['aktiv']): ?>
    <a class="card" href="taxi.php" style="text-decoration:none;color:inherit">
        <h3>🚕 Partytaxi & 50/50</h3>
        <p class="muted">Gemeinsam im Taxi/Bus-Shuttle zur Party und zurück – 30-Minuten-Korridore wählen, Route wird automatisch geplant. Landkreis: 50 % Erstattung mit 50/50-Taxi.</p>
    </a>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/footer.php'; ?>
