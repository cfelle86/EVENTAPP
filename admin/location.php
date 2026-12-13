<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Event-Location';
$base = '../';
$u = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? 'Eventlocation');
    $lat = (float)$_POST['lat'];
    $lng = (float)$_POST['lng'];
    set_setting('event_name', $name);
    set_setting('event_lat', (string)$lat);
    set_setting('event_lng', (string)$lng);
    set_flash('Standort gespeichert: ' . $name . ' (' . $lat . ', ' . $lng . ')');
    header('Location: location.php');
    exit;
}

$loc = event_location();

include __DIR__ . '/../header.php';
?>

<h1>📍 Event-Location festlegen</h1>
<p class="muted">Klicke in die Karte, um den Standort deines Clubs zu setzen. Der Standort ist Referenzpunkt für alle Fahrtstreifen und den 15-km-Umkreis.</p>

<div class="card admin-map">
    <div id="map"></div>
    <form method="post" action="location.php" style="margin-top:16px">
        <div class="fldrow3">
            <div><label class="fld">Name der Location</label><input type="text" name="name" id="f-name" value="<?= h($loc['name']) ?>" required></div>
            <div><label class="fld">Breite (lat)</label><input type="text" name="lat" id="f-lat" value="<?= h($loc['lat']) ?>" required></div>
            <div><label class="fld">Länge (lng)</label><input type="text" name="lng" id="f-lng" value="<?= h($loc['lng']) ?>" required></div>
        </div>
        <button class="btn" type="submit">Standort speichern</button>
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
