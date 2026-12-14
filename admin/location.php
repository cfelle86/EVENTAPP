<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Event-Location';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_location') {
        $name = trim($_POST['name'] ?? 'Eventlocation');
        $lat = (float)$_POST['lat'];
        $lng = (float)$_POST['lng'];
        set_setting('event_name', $name);
        set_setting('event_lat', (string)$lat);
        set_setting('event_lng', (string)$lng);
        set_flash('Standort gespeichert: ' . $name . ' (' . $lat . ', ' . $lng . ')');
    } elseif ($action === 'save_radar') {
        $sek = max(0, min(10, (float)($_POST['sekunden'] ?? 4)));
        $deck = max(0, min(100, (float)($_POST['deckkraft'] ?? 60)));
        $dim = max(0, min(100, (float)($_POST['dimmung'] ?? 50)));
        set_setting('radar_intro_sekunden', (string)$sek);
        set_setting('radar_intro_deckkraft', (string)$deck);
        set_setting('radar_intro_dimmung', (string)$dim);
        set_flash('Radar-Animation gespeichert: ' . $sek . ' s Dauer, ' . $deck . ' % Intensität, ' . $dim . ' % Dimmung.');
    }
    header('Location: location.php');
    exit;
}

$loc = event_location();
$stR = db()->prepare("SELECT skey, svalue FROM settings WHERE skey IN (?, ?, ?)");
$stR->execute(['radar_intro_sekunden', 'radar_intro_deckkraft', 'radar_intro_dimmung']);
$iset = [];
foreach ($stR->fetchAll() as $row) {
    $iset[$row['skey']] = $row['svalue'];
}
$introSekunden = (float)($iset['radar_intro_sekunden'] ?? 4);
$introDeckkraft = (float)($iset['radar_intro_deckkraft'] ?? 60);
$introDimmung = (float)($iset['radar_intro_dimmung'] ?? 50);

include __DIR__ . '/../header.php';
?>

<h1>📍 Event-Location festlegen</h1>
<p class="muted">Klicke in die Karte, um den Standort deines Clubs zu setzen. Der Standort ist Referenzpunkt für alle Fahrtstreifen und den 15-km-Umkreis.</p>

<div class="card admin-map">
    <div id="map"></div>
    <form method="post" action="location.php" style="margin-top:16px">
        <input type="hidden" name="action" value="save_location">
        <div class="fldrow3">
            <div><label class="fld">Name der Location</label><input type="text" name="name" id="f-name" value="<?= h($loc['name']) ?>" required></div>
            <div><label class="fld">Breite (lat)</label><input type="text" name="lat" id="f-lat" value="<?= h($loc['lat']) ?>" required></div>
            <div><label class="fld">Länge (lng)</label><input type="text" name="lng" id="f-lng" value="<?= h($loc['lng']) ?>" required></div>
        </div>
        <button class="btn" type="submit">Standort speichern</button>
    </form>
</div>

<div class="card">
    <h2>📡 Radar-Intro-Animation</h2>
    <p class="muted">Beim ersten Öffnen des Radars pro Sitzung dreht sich ein Radarstrahl vom Event-Standort aus und deckt die Gesuch-Pins auf (mit Ping-Effekt). Die Karte selbst bleibt normal, nur die Figuren sind versteckt, bis der Strahl sie überstreicht. 0 Sekunden = Animation aus. Die Intensität regelt, wie kräftig der Strahl leuchtet.</p>
    <form method="post" action="location.php">
        <input type="hidden" name="action" value="save_radar">
        <div class="fldrow3">
            <div><label class="fld">Dauer in Sekunden (0–10)</label><input type="number" name="sekunden" min="0" max="10" step="0.5" value="<?= h($introSekunden) ?>"></div>
            <div><label class="fld">Strahl-Intensität in % (0–100)</label><input type="number" name="deckkraft" min="0" max="100" step="5" value="<?= h($introDeckkraft) ?>"></div>
            <div><label class="fld">Dimmung der Karte in % (0–100)</label><input type="number" name="dimmung" min="0" max="100" step="5" value="<?= h($introDimmung) ?>"></div>
        </div>
        <button class="btn" type="submit">Radar-Animation speichern</button>
    </form>
</div>

<script>
const EV = <?= json_encode(['lat' => $loc['lat'], 'lng' => $loc['lng']]) ?>;
const map = L.map('map').setView([EV.lat, EV.lng], 12);
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
let marker = L.marker([EV.lat, EV.lng], { draggable: true }).addTo(map);
let circle = L.circle([EV.lat, EV.lng], { radius: 15000, color: '#7c4dff', weight: 1, fillOpacity: 0.05 }).addTo(map);
function sync(latlng) {
    document.getElementById('f-lat').value = latlng.lat.toFixed(6);
    document.getElementById('f-lng').value = latlng.lng.toFixed(6);
    marker.setLatLng(latlng);
    circle.setLatLng(latlng);
}
map.on('click', e => sync(e.latlng));
marker.on('dragend', () => sync(marker.getLatLng()));
</script>

<?php include __DIR__ . '/../footer.php'; ?>
