<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Event-Location';
$base = '../';
$u = require_admin();

$radarKeys = ['radar_stil', 'radar_dauer', 'radar_umdrehungen', 'radar_abdunkeln', 'radar_schweif', 'radar_intensitaet', 'radar_dimmung', 'radar_ping', 'radar_zielliste', 'radar_scramble', 'radar_pin_stil', 'radar_gegenlaeufer', 'radar_ring_speed', 'radar_ringe', 'radar_farbe1', 'radar_farbe2', 'radar_farbe3'];
$radarDefaults = ['radar_stil' => '1', 'radar_dauer' => '4', 'radar_umdrehungen' => '1', 'radar_abdunkeln' => '70', 'radar_schweif' => '80', 'radar_intensitaet' => '60', 'radar_dimmung' => '50', 'radar_ping' => '1', 'radar_zielliste' => '1', 'radar_scramble' => '1', 'radar_pin_stil' => 'a', 'radar_gegenlaeufer' => '8', 'radar_ring_speed' => '1', 'radar_ringe' => '3', 'radar_farbe1' => '#39ff8e', 'radar_farbe2' => '#39ff8e', 'radar_farbe3' => '#39ff8e'];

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
        foreach ($radarKeys as $k) {
            if (in_array($k, ['radar_zielliste', 'radar_scramble'], true)) {
                set_setting($k, isset($_POST[$k]) ? '1' : '0');
                continue;
            }
            if (!isset($_POST[$k])) continue;
            $v = trim((string)$_POST[$k]);
            if (in_array($k, ['radar_stil'], true)) $v = (string)max(1, min(3, (int)$v));
            if (in_array($k, ['radar_dauer'], true)) $v = (string)max(0, min(10, (float)$v));
            if (in_array($k, ['radar_umdrehungen'], true)) $v = (string)max(1, min(5, (int)$v));
            if (in_array($k, ['radar_abdunkeln', 'radar_intensitaet', 'radar_dimmung'], true)) $v = (string)max(0, min(100, (float)$v));
            if (in_array($k, ['radar_schweif'], true)) $v = (string)max(10, min(360, (float)$v));
            if (in_array($k, ['radar_ping'], true)) $v = (string)max(0, min(5, (int)$v));
            if (in_array($k, ['radar_gegenlaeufer'], true)) $v = (string)max(4, min(16, (int)$v));
            if (in_array($k, ['radar_ring_speed'], true)) $v = (string)max(0.25, min(3, (float)$v));
            if (in_array($k, ['radar_ringe'], true)) $v = (string)max(2, min(4, (int)$v));
            if (in_array($k, ['radar_pin_stil'], true)) $v = in_array($v, ['a', 'b', 'c', 'd', 'e', 'f'], true) ? $v : 'a';
            if (strpos($k, 'radar_farbe') === 0 && !preg_match('/^#[0-9a-fA-F]{6}$/', $v)) continue;
            set_setting($k, $v);
        }
        set_flash('Radar-Animation gespeichert.');
    }
    header('Location: location.php');
    exit;
}

$loc = event_location();
$ph = implode(', ', array_fill(0, count($radarKeys), '?'));
$stR = db()->prepare("SELECT skey, svalue FROM settings WHERE skey IN ($ph)");
$stR->execute($radarKeys);
$S = $radarDefaults;
foreach ($stR->fetchAll() as $row) {
    $S[$row['skey']] = $row['svalue'];
}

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
    <p class="muted">Beim ersten Öffnen des Radars pro Sitzung dreht sich der Radarstrahl um die Kartenmitte und deckt die Gesuch-Pins auf. Wähle einen Stil – darunter erscheinen die passenden Einstellungen. Der Radar-Test spielt alles direkt auf der Karte oben ab, ohne zu speichern. 0 Sekunden Dauer = Animation aus.</p>
    <form method="post" action="location.php" id="radar-form">
        <input type="hidden" name="action" value="save_radar">

        <label class="fld">Radar-Stil</label>
        <div class="stil-cards">
            <label class="stil-card"><input type="radio" name="radar_stil" value="1" <?= $S['radar_stil'] === '1' ? 'checked' : '' ?>><span>📡<br>Klassisch<br><small>Nur Strahl + Schweif</small></span></label>
            <label class="stil-card"><input type="radio" name="radar_stil" value="2" <?= $S['radar_stil'] === '2' ? 'checked' : '' ?>><span>🧭<br>Außenring<br><small>Strahl + Gegenläufer</small></span></label>
            <label class="stil-card"><input type="radio" name="radar_stil" value="3" <?= $S['radar_stil'] === '3' ? 'checked' : '' ?>><span>🎆<br>Sonar-Party<br><small>Strahl + Leuchtringe</small></span></label>
        </div>

        <div class="fldrow3" style="margin-top:12px">
            <div><label class="fld">Dauer pro Umdrehung in Sek. (0–10)</label><input type="number" name="radar_dauer" min="0" max="10" step="0.5" value="<?= h($S['radar_dauer']) ?>"></div>
            <div><label class="fld">Umdrehungen (1–5)</label><input type="number" name="radar_umdrehungen" min="1" max="5" step="1" value="<?= h($S['radar_umdrehungen']) ?>"></div>
            <div><label class="fld">Schweif / Nachleuchten in ° (10–360)</label><input type="number" name="radar_schweif" min="10" max="360" step="5" value="<?= h($S['radar_schweif']) ?>"></div>
        </div>
        <div class="fldrow3">
            <div><label class="fld">Strahlen-Intensität in % (0–100)</label><input type="number" name="radar_intensitaet" min="0" max="100" step="5" value="<?= h($S['radar_intensitaet']) ?>"></div>
            <div><label class="fld">Abdunkeln der Pins zwischen Durchgängen in % (0–100)</label><input type="number" name="radar_abdunkeln" min="0" max="100" step="5" value="<?= h($S['radar_abdunkeln']) ?>"></div>
            <div><label class="fld">Ping-Durchgänge (0 = aus, 1–5)</label><input type="number" name="radar_ping" min="0" max="5" step="1" value="<?= h($S['radar_ping']) ?>"></div>
        </div>
        <div class="fldrow3">
            <div><label class="fld">Dimmung der Karte in % (0–100)</label><input type="number" name="radar_dimmung" min="0" max="100" step="5" value="<?= h($S['radar_dimmung']) ?>"></div>
            <div><label class="fld">Pin-Aussehen (immer M/W/D)</label>
                <select name="radar_pin_stil">
                    <?php
                    $pinStile = ['a' => 'A · Kreis-Ketten (aktuell)', 'b' => 'B · WC-Schild-Piktogramm', 'c' => 'C · Radar-Blip (Glow)', 'd' => 'D · Map-Pin (Stecknadel)', 'e' => 'E · Emoji-Gesichter', 'f' => 'F · Neon-Silhouetten'];
                    foreach ($pinStile as $k => $label) {
                        echo '<option value="' . $k . '"' . ($S['radar_pin_stil'] === $k ? ' selected' : '') . '>' . h($label) . '</option>';
                    }
                    ?>
                </select>
            </div>
            <div>
                <label class="fld">Optionen</label>
                <label style="display:block;margin:4px 0"><input type="checkbox" name="radar_zielliste" value="1" <?= $S['radar_zielliste'] === '1' ? 'checked' : '' ?> style="width:auto"> Zielliste links mittig (A · W24 · 8 € …)</label>
                <label style="display:block;margin:4px 0"><input type="checkbox" name="radar_scramble" value="1" <?= $S['radar_scramble'] === '1' ? 'checked' : '' ?> style="width:auto"> Scramble-Effekt der Zielliste</label>
            </div>
        </div>

        <div class="stil-block" data-stil="1" style="margin-top:12px">
            <div class="fldrow3">
                <div><label class="fld">Farbe Stil 1 (Strahl, Ping, Zielliste)</label><input type="color" name="radar_farbe1" value="<?= h($S['radar_farbe1']) ?>"></div>
            </div>
        </div>

        <div class="stil-block" data-stil="2" style="margin-top:12px;display:none">
            <div class="fldrow3">
                <div><label class="fld">Anzahl Gegenläufer auf dem Außenring (4–16)</label><input type="number" name="radar_gegenlaeufer" min="4" max="16" step="1" value="<?= h($S['radar_gegenlaeufer']) ?>"></div>
                <div><label class="fld">Farbe Stil 2 (Strahl, Ring, Gegenläufer)</label><input type="color" name="radar_farbe2" value="<?= h($S['radar_farbe2']) ?>"></div>
            </div>
        </div>

        <div class="stil-block" data-stil="3" style="margin-top:12px;display:none">
            <div class="fldrow3">
                <div><label class="fld">Anzahl Leuchtringe (2–4)</label><input type="number" name="radar_ringe" min="2" max="4" step="1" value="<?= h($S['radar_ringe']) ?>"></div>
                <div><label class="fld">Tempo der äußeren Bahnen (0,25×–3×)</label><input type="number" name="radar_ring_speed" min="0.25" max="3" step="0.25" value="<?= h($S['radar_ring_speed']) ?>"></div>
                <div><label class="fld">Farbe Stil 3 (Strahl, Ringe, Segmente)</label><input type="color" name="radar_farbe3" value="<?= h($S['radar_farbe3']) ?>"></div>
            </div>
        </div>

        <div style="height:10px"></div>
        <button class="btn" type="submit">Radar-Animation speichern</button>
        <button class="btn ghost" type="button" id="radar-test">📡 Radar-Test starten</button>
        <p class="muted">Der Test spielt die Animation direkt auf der Karte oben ab – mit den aktuell eingetragenen Werten, ohne zu speichern.</p>
    </form>
</div>

<script src="../radar-intro.js?v=<?= filemtime(__DIR__ . '/../radar-intro.js') ?>"></script>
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

function stilWechseln() {
    const stil = document.querySelector('[name=radar_stil]:checked').value;
    document.querySelectorAll('.stil-block').forEach(b => {
        b.style.display = b.dataset.stil === stil ? '' : 'none';
    });
}
document.querySelectorAll('[name=radar_stil]').forEach(r => r.addEventListener('change', stilWechseln));
stilWechseln();

function demoBodyHtml(g, pv) {
    const figSvg = function (g) {
        if (g === 'W') {
            return '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="4" r="2.4"/><path d="M12 7.2 L9.6 9 L6.8 20.5 L9.2 20.5 L10 23 L11.4 23 L12 20.9 L12.6 23 L14 23 L14.8 20.5 L17.2 20.5 L14.4 9 Z"/></svg>';
        }
        if (g === 'M') {
            return '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="4" r="2.4"/><path d="M9.4 7.5 L14.6 7.5 L14.6 14 L13.8 14 L13.8 21 L12.4 21 L12.4 14.5 L11.6 14.5 L11.6 21 L10.2 21 L10.2 14 L9.4 14 Z"/></svg>';
        }
        return '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="4" r="2.4"/><rect x="9" y="7.5" width="6" height="6.5" rx="1.5"/><rect x="10.2" y="15" width="3.6" height="6.5" rx="1.2"/></svg>';
    };
    const emojiIcon = function (g) { return g === 'W' ? '👩' : (g === 'M' ? '👨' : '🧑'); };
    const bodyIcon = function (g) { return g === 'W' ? '🚺' : (g === 'M' ? '🚹' : '🧍'); };
    const gl = g.toLowerCase();
    if (pv === 'b' || pv === 'c' || pv === 'd' || pv === 'f') return '<span class="body pv-' + pv + ' body-' + gl + '">' + figSvg(g) + '</span>';
    if (pv === 'e') return '<span class="body pv-e body-' + gl + '">' + emojiIcon(g) + '</span>';
    return '<span class="body pv-a body-' + gl + '">' + bodyIcon(g) + '</span>';
}

let testPins = [];
function demoPinsEntfernen() {
    testPins.forEach(function (m) { map.removeLayer(m); });
    testPins = [];
    map.getContainer().classList.remove('intro-live');
}
function demoPinsErstellen() {
    demoPinsEntfernen();
    const c = map.getCenter();
    const pv = (document.querySelector('[name=radar_pin_stil]') || { value: 'a' }).value;
    const geschlechter = ['W', 'M', 'D'];
    const pending = {};
    for (let i = 0; i < 6; i++) {
        const lat = c.lat + (Math.random() - 0.5) * 0.07;
        const lng = c.lng + (Math.random() - 0.5) * 0.1;
        const g = geschlechter[Math.floor(Math.random() * 3)];
        const betrag = 2 + Math.floor(Math.random() * 14);
        const w = 104;
        const html = '<div class="req-pin req-demo' + i + ' veiled"><div class="money">💶 ' + betrag + ' \u20ac</div><div class="chain">' + demoBodyHtml(g, pv) + '</div></div>';
        const m = L.marker([lat, lng], { icon: L.divIcon({ className: '', html: html, iconSize: [w, 54], iconAnchor: [w / 2, 48] }) }).addTo(map);
        testPins.push(m);
        pending['demo' + i] = { lat: lat, lng: lng, done: false, passCount: 0 };
    }
    map.getContainer().classList.add('intro-live');
    return pending;
}

let testHandle = null;
document.getElementById('radar-test').onclick = function () {
    if (typeof startRadarIntro !== 'function') {
        alert('radar-intro.js konnte nicht geladen werden. Bitte ALLE Dateien aus der aktuellen EVENTAPP.zip auf den Webspace kopieren und den Browser mit Strg+F5 neu laden.');
        return;
    }
    if (testHandle) { testHandle.end(); testHandle = null; this.textContent = '📡 Radar-Test starten'; return; }
    const val = (name, dflt) => {
        const el = document.querySelector('[name=' + name + ']');
        if (!el) return dflt;
        if (el.type === 'checkbox') return el.checked ? 1 : 0;
        const v = parseFloat(el.value);
        return isNaN(v) ? dflt : v;
    };
    const stilEl = document.querySelector('[name=radar_stil]:checked');
    const stil = String(stilEl ? Math.round(parseFloat(stilEl.value)) : 1);
    const dauer = val('radar_dauer', 4) > 0 ? val('radar_dauer', 4) : 4;
    const demoPending = demoPinsErstellen();
    testHandle = startRadarIntro(map, {
        stil: parseInt(stil, 10),
        dauer: dauer,
        umdrehungen: Math.max(1, Math.round(val('radar_umdrehungen', 1))),
        schweif: val('radar_schweif', 80),
        intensitaet: val('radar_intensitaet', 60),
        abdunkeln: val('radar_abdunkeln', 70),
        dimmung: val('radar_dimmung', 50),
        pingDurchgaenge: Math.max(0, Math.round(val('radar_ping', 1))),
        farbe: (document.querySelector('[name=radar_farbe' + stil + ']') || { value: '#39ff14' }).value,
        gegenlaeufer: Math.round(val('radar_gegenlaeufer', 8)),
        ringSpeed: val('radar_ring_speed', 1),
        ringe: Math.round(val('radar_ringe', 3)),
        pending: demoPending,
        onReveal: function () {},
        onEnd: function () {
            testHandle = null;
            demoPinsEntfernen();
            document.getElementById('radar-test').textContent = '📡 Radar-Test starten';
        }
    });
    this.textContent = '⏹ Radar-Test stoppen';
};
</script>

<?php include __DIR__ . '/../footer.php'; ?>
