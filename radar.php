<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Mitfahr-Radar';
$activePage = 'radar';
$u = require_login();
$loc = event_location();
$times = time_options();

$radarKeys = ['radar_stil', 'radar_dauer', 'radar_umdrehungen', 'radar_abdunkeln', 'radar_schweif', 'radar_intensitaet', 'radar_dimmung', 'radar_ping', 'radar_zielliste', 'radar_scramble', 'radar_pin_stil', 'radar_gegenlaeufer', 'radar_ring_speed', 'radar_ringe', 'radar_farbe1', 'radar_farbe2', 'radar_farbe3'];
$radarDefaults = ['radar_stil' => '1', 'radar_dauer' => '4', 'radar_umdrehungen' => '1', 'radar_abdunkeln' => '70', 'radar_schweif' => '80', 'radar_intensitaet' => '60', 'radar_dimmung' => '50', 'radar_ping' => '1', 'radar_zielliste' => '1', 'radar_scramble' => '1', 'radar_pin_stil' => 'a', 'radar_gegenlaeufer' => '8', 'radar_ring_speed' => '1', 'radar_ringe' => '3', 'radar_farbe1' => '#39ff8e', 'radar_farbe2' => '#39ff8e', 'radar_farbe3' => '#39ff8e'];
$ph = implode(', ', array_fill(0, count($radarKeys), '?'));
$introSt = db()->prepare("SELECT skey, svalue FROM settings WHERE skey IN ($ph)");
$introSt->execute($radarKeys);
$iset = $radarDefaults;
foreach ($introSt->fetchAll() as $row) {
    $iset[$row['skey']] = $row['svalue'];
}
$R = [
    'stil' => max(1, min(3, (int)$iset['radar_stil'])),
    'dauer' => max(0, min(10, (float)$iset['radar_dauer'])),
    'umdrehungen' => max(1, min(5, (int)$iset['radar_umdrehungen'])),
    'abdunkeln' => max(0, min(100, (float)$iset['radar_abdunkeln'])),
    'schweif' => max(10, min(360, (float)$iset['radar_schweif'])),
    'intensitaet' => max(0, min(100, (float)$iset['radar_intensitaet'])),
    'dimmung' => max(0, min(100, (float)$iset['radar_dimmung'])),
    'ping' => max(0, min(5, (int)$iset['radar_ping'])),
    'zielliste' => (int)$iset['radar_zielliste'],
    'scramble' => (int)$iset['radar_scramble'],
    'pinStil' => in_array($iset['radar_pin_stil'], ['a', 'b', 'c', 'd', 'e', 'f'], true) ? $iset['radar_pin_stil'] : 'a',
    'gegenlaeufer' => max(4, min(16, (int)$iset['radar_gegenlaeufer'])),
    'ringSpeed' => max(0.25, min(3, (float)$iset['radar_ring_speed'])),
    'ringe' => max(2, min(4, (int)$iset['radar_ringe'])),
    'farbe' => in_array($iset['radar_stil'], ['2', '3'], true) ? $iset['radar_farbe' . (int)$iset['radar_stil']] : $iset['radar_farbe1'],
];
$showIntro = false;
if ($R['dauer'] > 0 && empty($_SESSION['radar_intro_gezeigt'])) {
    $_SESSION['radar_intro_gezeigt'] = 1;
    $showIntro = true;
}

function time_select(string $name): void
{
    echo '<select name="' . h($name) . '" style="width:auto">';
    foreach (time_options() as $t) {
        echo '<option value="' . h($t) . '">' . h($t) . '</option>';
    }
    echo '</select>';
}

include __DIR__ . '/header.php';
?>

<div class="map-layout">
    <div id="map"></div>
    <div class="sidepanel">
        <div id="ride-card"></div>
        <div class="card">
            <button class="btn" id="btn-offer" style="width:100%;margin-bottom:8px">🚗 Fahrt anbieten</button>
            <button class="btn ghost" id="btn-request" style="width:100%">🙋 Mitfahr-Gesuch</button>
        </div>
        <div class="card">
            <h2>🚗 Fahrtangebote <span class="muted" id="offers-count"></span></h2>
            <div id="offers-list"></div>
        </div>
        <div class="card">
            <h2>🙋 Mitfahr-Gesuche</h2>
            <div id="requests-list"></div>
        </div>
        <div class="card">
            <h3>Legende</h3>
            <div class="legend">
                <span><span class="dot" style="background:var(--corridor)"></span>Fahrtstreifen (gelb)</span>
                <span><span class="dot" style="background:#2980ff"></span>M-Gesuch</span>
                <span><span class="dot" style="background:#ff2d9e"></span>W-Gesuch</span>
                <span><span class="dot" style="background:#8e44ad"></span>D-Gesuch</span>
                <span><span class="dot" style="background:#ff2d78"></span>Eventlocation</span>
            </div>
            <p class="muted" style="margin-top:8px">Angaben anonymisiert: nur Geschlecht + Alter (z. B. W24). Kontaktdaten werden erst nach Annahme geteilt.</p>
        </div>
    </div>
</div>

<div class="modal-overlay" id="offer-modal">
    <div class="modal">
        <span class="close" data-close="offer-modal">✕</span>
        <h2>🚗 Fahrt anbieten</h2>
        <label class="fld">Richtung</label>
        <select id="o-richtung" style="margin-bottom:12px">
            <option value="hin_zurueck">Hin & zurück</option>
            <option value="nur_hin">Nur hin</option>
            <option value="nur_zurueck">Nur zurück</option>
        </select>
        <div class="fldrow" id="hin-row">
            <div>
                <label class="fld"><input type="checkbox" id="o-hin-flex" style="width:auto"> Hinfahrt flexibel</label>
                <div style="display:flex;gap:8px"><?php time_select('hin_von'); ?><span style="align-self:center">–</span><?php time_select('hin_bis'); ?></div>
            </div>
        </div>
        <div class="fldrow" id="zurueck-row">
            <div>
                <label class="fld"><input type="checkbox" id="o-zurueck-flex" style="width:auto"> Rückfahrt flexibel</label>
                <div style="display:flex;gap:8px"><?php time_select('zurueck_von'); ?><span style="align-self:center">–</span><?php time_select('zurueck_bis'); ?></div>
            </div>
        </div>
        <label class="fld">🟡 Streifenbreite links & rechts der Luftlinie (Wohnort → Location)</label>
        <div class="slider-row">
            <input type="range" id="o-breite" min="0.5" max="<?= MAX_CORRIDOR_KM ?>" step="0.5" value="<?= DEFAULT_CORRIDOR_KM ?>">
            <span class="val" id="o-breite-val"><?= number_format(DEFAULT_CORRIDOR_KM, 1, ',', '.') ?> km</span>
        </div>
        <label class="fld">🏠 Wohnort-Marker auf der Karte verschieben (wird gespeichert)</label>
        <div style="height:16px"></div>
        <button class="btn" id="o-save" style="width:100%">Fahrt speichern</button>
    </div>
</div>

<div class="modal-overlay" id="request-modal">
    <div class="modal">
        <span class="close" data-close="request-modal">✕</span>
        <h2>🙋 Mitfahr-Gesuch</h2>
        <label class="fld">📍 Abholort: Marker verschieben oder in die Karte klicken</label>
        <div class="fldrow">
            <div><label class="fld">Personen gesamt (du + Freunde)</label>
                <select id="r-personen">
                    <?php for ($i = 1; $i <= 8; $i++): ?><option value="<?= $i ?>"><?= $i ?></option><?php endfor; ?>
                </select>
            </div>
            <div><label class="fld">Gebot für die Fahrt (€)</label><input type="number" id="r-gebot" min="0" max="100" step="1" value="5"></div>
        </div>
        <label class="fld">Deine Begleiter (Freunde) – erscheinen anonymisiert als Pin-Kette</label>
        <div id="r-gruppen"></div>
        <div style="height:8px"></div>
        <div style="height:8px"></div>
        <button class="btn" id="r-save" style="width:100%">Gesuch speichern</button>
    </div>
</div>

<div class="modal-overlay" id="bid-modal">
    <div class="modal">
        <span class="close" data-close="bid-modal">✕</span>
        <div id="bid-modal-content"></div>
    </div>
</div>

<script src="radar-intro.js?v=<?= filemtime(__DIR__ . '/radar-intro.js') ?>"></script>
<script>
const EV = <?= json_encode(['name' => $loc['name'], 'lat' => $loc['lat'], 'lng' => $loc['lng']]) ?>;
const INTRO = {
    aktiv: <?= $showIntro ? 'true' : 'false' ?>,
    stil: <?= json_encode($R['stil']) ?>,
    dauer: <?= json_encode($R['dauer']) ?>,
    umdrehungen: <?= json_encode($R['umdrehungen']) ?>,
    abdunkeln: <?= json_encode($R['abdunkeln']) ?>,
    schweif: <?= json_encode($R['schweif']) ?>,
    intensitaet: <?= json_encode($R['intensitaet']) ?>,
    dimmung: <?= json_encode($R['dimmung']) ?>,
    ping: <?= json_encode($R['ping']) ?>,
    zielliste: <?= $R['zielliste'] ? 'true' : 'false' ?>,
    scramble: <?= $R['scramble'] ? 'true' : 'false' ?>,
    pinStil: <?= json_encode($R['pinStil']) ?>,
    gegenlaeufer: <?= json_encode($R['gegenlaeufer']) ?>,
    ringSpeed: <?= json_encode($R['ringSpeed']) ?>,
    ringe: <?= json_encode($R['ringe']) ?>,
    farbe: <?= json_encode($R['farbe']) ?>
};
const times = <?= json_encode($times) ?>;

const map = L.map('map').setView([EV.lat, EV.lng], 11);
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
const layers = L.layerGroup().addTo(map);

let DATA = null;
let homeMarker = null, pickupMarker = null;
let currentOfferId = null, currentRequestId = null;

function toast(msg, err) {
    const d = document.createElement('div');
    d.className = 'flash ' + (err ? 'error' : 'ok');
    d.style.position = 'fixed';
    d.style.top = '70px';
    d.style.right = '20px';
    d.style.zIndex = '5000';
    d.style.maxWidth = '340px';
    d.textContent = msg;
    document.body.appendChild(d);
    setTimeout(() => d.remove(), 5000);
}

function destPoint(lat, lng, brng, distKm) {
    const R = 6371, d = distKm / R, b = brng * Math.PI / 180;
    const p1 = lat * Math.PI / 180, l1 = lng * Math.PI / 180;
    const p2 = Math.asin(Math.sin(p1) * Math.cos(d) + Math.cos(p1) * Math.sin(d) * Math.cos(b));
    const l2 = l1 + Math.atan2(Math.sin(b) * Math.sin(d) * Math.cos(p1), Math.cos(d) - Math.sin(p1) * Math.sin(p2));
    return [p2 * 180 / Math.PI, l2 * 180 / Math.PI];
}
function bearing(lat1, lng1, lat2, lng2) {
    const p1 = lat1 * Math.PI / 180, p2 = lat2 * Math.PI / 180, dl = (lng2 - lng1) * Math.PI / 180;
    const y = Math.sin(dl) * Math.cos(p2), x = Math.cos(p1) * Math.sin(p2) - Math.sin(p1) * Math.cos(p2) * Math.cos(dl);
    return (Math.atan2(y, x) * 180 / Math.PI + 360) % 360;
}
function corridorPoly(lat, lng, widthKm) {
    const b = bearing(lat, lng, EV.lat, EV.lng);
    const p1 = destPoint(lat, lng, b - 90, widthKm), p2 = destPoint(lat, lng, b + 90, widthKm);
    const p3 = destPoint(EV.lat, EV.lng, b + 90, widthKm), p4 = destPoint(EV.lat, EV.lng, b - 90, widthKm);
    return [p1, p2, p3, p4];
}
function euro(n) { return n.toFixed(2).replace('.', ',') + ' €'; }
function richtungTxt(r) { return { hin_zurueck: 'Hin & zurück', nur_hin: 'Nur hin', nur_zurueck: 'Nur zurück' }[r] || r; }
function zeitenTxt(o) {
    const parts = [];
    if (o.richtung !== 'nur_zurueck') parts.push('Hin: ' + (o.hinFlexibel ? 'flexibel' : ((o.hinVon || '?') + '–' + (o.hinBis || '?'))));
    if (o.richtung !== 'nur_hin') parts.push('Zurück: ' + (o.zurueckFlexibel ? 'flexibel' : ((o.zurueckVon || '?') + '–' + (o.zurueckBis || '?'))));
    return parts.join(' · ');
}

async function api(params) {
    const r = await fetch('api.php', { method: 'POST', body: new URLSearchParams(params) });
    return r.json();
}

let introStarted = false, introActive = false, introHandle = null;
const introPending = {};
let listCount = 0;

function distKm(a, b) {
    const R = 6371, toR = x => x * Math.PI / 180;
    const dLat = toR(b.lat - a.lat), dLng = toR(b.lng - a.lng);
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(toR(a.lat)) * Math.cos(toR(b.lat)) * Math.sin(dLng / 2) ** 2;
    return 2 * R * Math.asin(Math.sqrt(h));
}

function listText(r) {
    const n = membersOf(r).length;
    const d = Math.round(distKm({ lat: r.lat, lng: r.lng }, { lat: EV.lat, lng: EV.lng }));
    return r.genderAge + ' \u00b7 ' + euro(r.gebot) + (n > 1 ? ' \u00b7 ' + n + ' Pers.' : '') + ' \u00b7 ' + d + ' km';
}

function addListEntry(r) {
    let box = document.getElementById('radar-list');
    if (!box || listCount >= 8) return;
    const letter = String.fromCharCode(65 + listCount++);
    const item = document.createElement('div');
    item.className = 'radar-item';
    const label = document.createElement('span');
    label.className = 'radar-letter';
    label.textContent = letter;
    const txt = document.createElement('span');
    item.appendChild(label);
    item.appendChild(txt);
    box.appendChild(item);
    const text = listText(r);
    if (!INTRO.scramble) { txt.textContent = text; return; }
    const pool = '0123456789ABCDEFXKWNMRZ';
    let step = 0;
    const total = Math.max(8, text.length * 2);
    const iv = setInterval(() => {
        step++;
        const solved = Math.floor((step / total) * text.length);
        let out = '';
        for (let i = 0; i < text.length; i++) {
            out += i < solved ? text[i] : pool[Math.floor(Math.random() * pool.length)];
        }
        txt.textContent = out;
        txt.style.opacity = step >= total ? '1' : String(0.45 + 0.55 * (solved / text.length));
        if (step >= total) { txt.textContent = text; clearInterval(iv); }
    }, 45);
}

function revealReq(id) {
    const r = (DATA.requests || []).find(x => String(x.id) === String(id));
    if (r && INTRO.zielliste) addListEntry(r);
}

function startIntro() {
    if (INTRO.aktiv && !introStarted) {
        introStarted = true;
        introActive = true;
        if (INTRO.zielliste) {
            const box = document.createElement('div');
            box.id = 'radar-list';
            map.getContainer().appendChild(box);
        }
        introHandle = startRadarIntro(map, {
            stil: INTRO.stil,
            dauer: INTRO.dauer,
            umdrehungen: INTRO.umdrehungen,
            schweif: INTRO.schweif,
            intensitaet: INTRO.intensitaet,
            abdunkeln: INTRO.abdunkeln,
            dimmung: INTRO.dimmung,
            pingDurchgaenge: INTRO.ping,
            farbe: INTRO.farbe,
            gegenlaeufer: INTRO.gegenlaeufer,
            ringSpeed: INTRO.ringSpeed,
            ringe: INTRO.ringe,
            pending: introPending,
            onReveal: revealReq,
            onEnd: () => {
                introActive = false;
                const box = document.getElementById('radar-list');
                if (box) { box.classList.add('fadeout'); setTimeout(() => box.remove(), 800); }
            }
        });
    }
}

async function loadData() {
    const r = await fetch('api.php?action=map');
    const j = await r.json();
    if (j.ok) {
        DATA = j.data;
        render();
        startIntro();
    }
}

function render() {
    layers.clearLayers();
    L.marker([EV.lat, EV.lng], {
        icon: L.divIcon({ className: '', html: '<div class="pin" style="background:#ff2d78">🎪 ' + EV.name + '</div>', iconSize: [150, 26], iconAnchor: [75, 13] })
    }).addTo(layers);

    if (DATA.me.lat !== null && !homeMarker) {
        homeMarker = L.marker([DATA.me.lat, DATA.me.lng], { draggable: true }).addTo(map);
    }

    (DATA.offers || []).forEach(o => {
        const poly = L.polygon(corridorPoly(o.lat, o.lng, o.breiteKm), {
            color: o.mine ? '#ffe066' : '#fff3b0',
            weight: 0,
            fillColor: '#ffe066',
            fillOpacity: o.mine ? 0.55 : 0.28
        }).addTo(layers);
        poly.bindTooltip('🚗 ' + o.genderAge + ' · ' + richtungTxt(o.richtung) + ' · Streifen ' + o.breiteKm + ' km' + (o.bids.length ? ' · ' + o.bids.length + ' Gebot(s)' : ''));
        poly.on('click', () => openBidModal(o.id));
        if (o.mine && homeMarker) { homeMarker.setLatLng([o.lat, o.lng]); }
    });

    (DATA.requests || []).forEach(r => {
        const m = L.marker([r.lat, r.lng], { icon: reqIcon(r) }).addTo(layers);
        m.bindTooltip('Mitfahr-Gesuch: ' + gruppenText(r) + (r.mine ? ' (deins)' : ''));
        m.on('click', () => openRequest(r.id));
        if (INTRO.aktiv && introActive) {
            const el = document.querySelector('.req-' + r.id);
            const p = introPending[r.id];
            if (el) {
                if (p && p.done) { el.classList.add('revealed'); }
                else { el.classList.add('veiled'); el.style.opacity = ''; }
            }
            if (!p) { introPending[r.id] = { lat: r.lat, lng: r.lng, done: false, passCount: 0 }; }
        }
    });

    renderRideCard();
    renderOffersList();
    renderRequestsList();
}

function renderRideCard() {
    const el = document.getElementById('ride-card');
    const ride = DATA.ride;
    if (!ride) { el.innerHTML = ''; return; }
    let html = '<div class="card"><h2>🚗 Meine Fahrt</h2>'
        + '<div class="ride-status ' + ride.status + '">' + ride.status.replace('_', ' ') + '</div>'
        + '<p class="muted">Betrag: <strong>' + euro(ride.betrag) + '</strong> · Gegenpart: <strong>' + ride.counterpart + '</strong>'
        + (ride.status !== 'reserviert' ? ' · Tel: ' + ride.counterpartTel : '') + '</p>';
    if (ride.role === 'mitfahrer') {
        html += '<p class="muted">Zeige deinen Fahrten-QR dem Fahrer: <a href="qr.php">QR öffnen</a></p>';
        if (ride.status === 'reserviert') {
            html += '<button class="btn danger" style="width:100%;margin-bottom:6px" onclick="rideAction(\'cancel\')">Fahrt absagen</button>';
            html += '<button class="btn ghost" style="width:100%" onclick="rideAction(\'no_show_fahrer\')">Fahrer nicht erschienen (No-Show)</button>';
        }
    } else {
        if (ride.status === 'reserviert') {
            html += '<button class="btn ok" style="width:100%;margin-bottom:6px" onclick="doScan1()">✅ Scan 1: Einstieg bestätigen</button>';
            html += '<button class="btn ghost" style="width:100%" onclick="rideAction(\'no_show_mitfahrer\')">Mitfahrer nicht erschienen (No-Show)</button>';
        } else if (ride.status === 'unterwegs') {
            html += '<button class="btn ok" style="width:100%;margin-bottom:6px" onclick="doScan2()">🏁 Scan 2: Ankunft bestätigen</button>';
        }
        if (ride.scan1Warnung) {
            html += '<div class="hint">⚠️ Scan 1 wurde weiter als 0,3 km vom Abholort entfernt protokolliert (zur Prüfung im Admin).</div>';
        }
    }
    html += '<p class="muted" style="margin-top:8px">Bei No-Show werden ' + euro(ride.fee) + ' Ausgleichsgebühr fällig (Regelwerk siehe README).</p></div>';
    el.innerHTML = html;
}

function renderOffersList() {
    const el = document.getElementById('offers-list');
    const offers = DATA.offers || [];
    document.getElementById('offers-count').textContent = offers.length ? '(' + offers.length + ')' : '';
    if (!offers.length) { el.innerHTML = '<p class="muted">Noch keine Angebote – biete die erste Fahrt an!</p>'; return; }
    offers.forEach(o => {
        const d = document.createElement('div');
        d.className = 'notif';
        d.style.cursor = 'pointer';
        d.innerHTML = '<div><strong>' + o.genderAge + '</strong> · ' + richtungTxt(o.richtung)
            + '<br><span class="muted">' + zeitenTxt(o) + ' · Streifen ' + o.breiteKm + ' km'
            + (o.bids.length ? ' · 💬 ' + o.bids.length + ' Gebot(s), max. ' + euro(Math.max(...o.bids.map(b => b.betrag))) : '') + '</span></div>';
        d.onclick = () => openBidModal(o.id);
        el.appendChild(d);
    });
}

function renderRequestsList() {
    const el = document.getElementById('requests-list');
    const reqs = DATA.requests || [];
    if (!reqs.length) { el.innerHTML = '<p class="muted">Keine offenen Gesuche.</p>'; return; }
    reqs.forEach(r => {
        const d = document.createElement('div');
        d.className = 'notif';
        d.innerHTML = '<div><strong>' + gruppenText(r) + '</strong> · 💶 <strong>' + euro(r.gebot) + '</strong>'
            + '<br><span class="muted">Abholort als Pin-Kette auf der Karte' + (r.mine ? ' (dein Gesuch)' : '') + '</span></div>';
        const b = document.createElement('button');
        b.className = 'btn small';
        b.textContent = r.mine ? 'Stornieren' : 'Mitnehmen';
        b.onclick = async (e) => {
            e.stopPropagation();
            if (r.mine) {
                if (!confirm('Gesuch löschen?')) return;
                const j = await api({ action: 'delete_request', request_id: r.id });
                if (j.ok) loadData(); else toast(j.error, true);
            } else {
                if (!confirm('Gesuch von ' + r.genderAge + ' für ' + euro(r.gebot) + ' annehmen? Der Betrag wird vom Guthaben reserviert.')) return;
                const j = await api({ action: 'accept_request', request_id: r.id });
                if (j.ok) { toast('Gesuch angenommen!'); loadData(); } else toast(j.error, true);
            }
        };
        d.appendChild(b);
        el.appendChild(d);
    });
}

function membersOf(r) {
    const list = [{ g: r.genderAge[0], alter: r.genderAge.slice(1) }];
    (r.gruppen || []).forEach(m => list.push(m));
    return list;
}
function bodyIcon(g) { return g === 'W' ? '🚺' : (g === 'M' ? '🚹' : '🧍'); }
function emojiIcon(g) { return g === 'W' ? '👩' : (g === 'M' ? '👨' : '🧑'); }
function figSvg(g) {
    if (g === 'W') {
        return '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="4" r="2.4"/><path d="M12 7.2 L9.6 9 L6.8 20.5 L9.2 20.5 L10 23 L11.4 23 L12 20.9 L12.6 23 L14 23 L14.8 20.5 L17.2 20.5 L14.4 9 Z"/></svg>';
    }
    if (g === 'M') {
        return '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="4" r="2.4"/><path d="M9.4 7.5 L14.6 7.5 L14.6 14 L13.8 14 L13.8 21 L12.4 21 L12.4 14.5 L11.6 14.5 L11.6 21 L10.2 21 L10.2 14 L9.4 14 Z"/></svg>';
    }
    return '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="4" r="2.4"/><rect x="9" y="7.5" width="6" height="6.5" rx="1.5"/><rect x="10.2" y="15" width="3.6" height="6.5" rx="1.2"/></svg>';
}
function bodyHtml(m) {
    const g = m.g.toLowerCase(), s = INTRO.pinStil;
    if (s === 'b' || s === 'c' || s === 'd' || s === 'f') {
        return '<span class="body pv-' + s + ' body-' + g + '">' + figSvg(m.g) + '</span>';
    }
    if (s === 'e') {
        return '<span class="body pv-e body-' + g + '">' + emojiIcon(m.g) + '</span>';
    }
    return '<span class="body pv-a body-' + g + '">' + bodyIcon(m.g) + '</span>';
}
function reqIcon(r) {
    const members = membersOf(r);
    const bodies = members.map(m => bodyHtml(m)).join('');
    const w = Math.max(members.length * 30, 90) + 14;
    const html = '<div class="req-pin req-' + r.id + '"><div class="money">💶 ' + euro(r.gebot) + '</div><div class="chain">' + bodies + '</div></div>';
    return L.divIcon({ className: '', html: html, iconSize: [w, 54], iconAnchor: [w / 2, 48] });
}
function gruppenText(r) {
    const members = membersOf(r);
    return members.map(m => m.g + m.alter).join(' + ') + ' (' + members.length + ' Pers.)';
}

function openRequest(id) {
    const r = (DATA.requests || []).find(x => x.id === id);
    if (!r) return;
    const c = document.getElementById('bid-modal-content');
    let html = '<h2>🙋 Mitfahr-Gesuch</h2>'
        + '<p><strong>' + gruppenText(r) + '</strong> · 💶 bietet <strong>' + euro(r.gebot) + '</strong></p>'
        + '<p class="muted">Abholpunkt ist auf der Karte markiert. Angaben anonymisiert: nur Geschlecht + Alter.</p>';
    if (r.mine) {
        html += '<button class="btn danger" style="width:100%" onclick="deleteRequest(' + r.id + ')">Gesuch stornieren</button>';
    } else {
        html += '<button class="btn ok" style="width:100%" onclick="takeRequest(' + r.id + ')">Mitnehmen (' + euro(r.gebot) + ')</button>'
            + '<p class="muted" style="margin-top:8px">Bei Annahme wird ' + euro(r.gebot) + ' vom Guthaben des Gesuchenden reserviert und dir nach Scan 2 gutgeschrieben.</p>';
    }
    c.innerHTML = html;
    openModal('bid-modal');
}

async function deleteRequest(id) {
    if (!confirm('Gesuch löschen?')) return;
    const j = await api({ action: 'delete_request', request_id: id });
    if (j.ok) { closeModals(); loadData(); } else toast(j.error, true);
}

async function takeRequest(id) {
    if (!confirm('Gesuch annehmen? Der Betrag wird vom Guthaben des Gesuchenden reserviert.')) return;
    const j = await api({ action: 'accept_request', request_id: id });
    if (j.ok) { toast('Gesuch angenommen!'); closeModals(); loadData(); } else toast(j.error, true);
}

function renderGruppen() {
    const n = parseInt(document.getElementById('r-personen').value, 10);
    const box = document.getElementById('r-gruppen');
    box.innerHTML = '';
    for (let i = 2; i <= n; i++) {
        const row = document.createElement('div');
        row.className = 'fldrow';
        row.style.marginBottom = '6px';
        row.innerHTML = '<div><label class="fld">Person ' + i + ' · Geschlecht</label>'
            + '<select class="rg-g" data-i="' + i + '"><option value="W">Weiblich</option><option value="M">Männlich</option><option value="D">Divers</option></select></div>'
            + '<div><label class="fld">Alter</label><input type="number" class="rg-a" data-i="' + i + '" min="10" max="99" placeholder="z. B. 19"></div>';
        box.appendChild(row);
    }
}
document.getElementById('r-personen').addEventListener('change', renderGruppen);

function openBidModal(offerId) {
    const o = (DATA.offers || []).find(x => x.id === offerId);
    if (!o) return;
    currentOfferId = offerId;
    const c = document.getElementById('bid-modal-content');
    let html = '<h2>🚗 Fahrt: ' + richtungTxt(o.richtung) + '</h2>'
        + '<p class="muted">Fahrer: <strong>' + o.genderAge + '</strong> · ' + zeitenTxt(o) + ' · Streifen ' + o.breiteKm + ' km</p>';
    if (o.mine) {
        html += '<h3>💬 Gebote (' + o.bids.length + ')</h3>';
        if (!o.bids.length) html += '<p class="muted">Noch keine Gebote.</p>';
        o.bids.forEach(b => {
            html += '<div class="notif"><div><strong>' + b.genderAge + '</strong> bietet <strong>' + euro(b.betrag) + '</strong>'
                + (b.status !== 'offen' ? ' <span class="chip">' + b.status + '</span>' : '') + '</div>';
            if (b.status === 'offen') html += '<button class="btn small" onclick="acceptBid(' + b.id + ')">Annehmen</button>';
            html += '</div>';
        });
        html += '<p class="muted">Bei Annahme wird das Gebot vom Guthaben des Bieters reserviert und nach Scan 2 dir gutgeschrieben.</p>';
        html += '<div style="height:10px"></div><button class="btn danger" style="width:100%" onclick="deleteOffer(' + o.id + ')">🗑 Angebot & gelben Streifen löschen</button>';
    } else {
        const mine = o.bids.find(b => b.mine);
        html += '<p>Dein Guthaben: <strong>' + euro(DATA.me.guthaben) + '</strong>'
            + (mine ? ' · Dein Gebot: <strong>' + euro(mine.betrag) + '</strong>' : '') + '</p>';
        html += '<label class="fld">Trinkgeld-Gebot (Erhöhen jederzeit möglich)</label><div class="bidbtns">';
        for (let i = 2; i <= 15; i++) {
            html += '<button class="btn small" onclick="placeBid(' + i + ')" ' + (i > DATA.me.guthaben ? 'disabled' : '') + '>' + i + ' €</button>';
        }
        html += '</div><p class="muted">Gebote ab 2 €. Höheres Gebot ersetzt dein altes. Nach Annahme wird der Betrag reserviert; kein Scan = Rückerstattung (abzgl. Ausgleichsgebühr).</p>';
    }
    c.innerHTML = html;
    openModal('bid-modal');
}

async function deleteOffer(id) {
    if (!confirm('Angebot wirklich löschen? Der gelbe Streifen verschwindet von der Karte, offene Gebote werden entfernt.')) return;
    const j = await api({ action: 'delete_offer', offer_id: id });
    if (j.ok) { toast('Angebot gelöscht.'); closeModals(); loadData(); } else toast(j.error, true);
}

async function placeBid(amount) {
    const j = await api({ action: 'place_bid', offer_id: currentOfferId, betrag: amount });
    if (j.ok) { toast('Gebot über ' + euro(amount) + ' abgegeben!'); closeModals(); loadData(); }
    else toast(j.error, true);
}

async function acceptBid(bidId) {
    if (!confirm('Gebot annehmen? Betrag wird vom Bieter-Guthaben reserviert.')) return;
    const j = await api({ action: 'accept_bid', bid_id: bidId });
    if (j.ok) { toast('Gebot angenommen!'); closeModals(); loadData(); }
    else toast(j.error, true);
}

async function rideAction(typ) {
    const msgs = {
        cancel: 'Fahrt wirklich absagen? Du bekommst den vollen Betrag zurück.',
        no_show_fahrer: 'Fahrer als No-Show melden? Du bekommst den Betrag zurück, ggf. plus Ausgleichsgebühr vom Fahrer.',
        no_show_mitfahrer: 'Mitfahrer als No-Show melden? Du erhältst die Ausgleichsgebühr, der Rest wird erstattet.'
    };
    if (!confirm(msgs[typ])) return;
    const j = await api({ action: 'ride_action', ride_id: DATA.ride.id, typ });
    if (j.ok) { toast('Erledigt.'); loadData(); } else toast(j.error, true);
}

async function doScan1() {
    const code = prompt('QR-Code des Mitfahrers scannen (Code einlesen oder eingeben):', DATA.ride.code ? '' : '');
    if (!code) return;
    const pos = await new Promise(res => {
        if (!navigator.geolocation) return res(null);
        navigator.geolocation.getCurrentPosition(p => res(p.coords), () => res(null), { timeout: 5000 });
    });
    const j = await api({
        action: 'ride_action', ride_id: DATA.ride.id, typ: 'scan1', code: code.trim(),
        scan_lat: pos ? pos.latitude : '', scan_lng: pos ? pos.longitude : ''
    });
    if (j.ok) { toast(j.warn ? 'Scan ok – ABER: Position deutlich entfernt vom Abholort (wurde protokolliert).' : 'Einstieg bestätigt (Scan 1).'); loadData(); }
    else toast(j.error, true);
}

async function doScan2() {
    const code = prompt('QR-Code des Mitfahrers für die Ankunftsbestätigung (Scan 2):', '');
    if (!code) return;
    const j = await api({ action: 'ride_action', ride_id: DATA.ride.id, typ: 'scan2', code: code.trim() });
    if (j.ok) { toast('Ankunft bestätigt – Guthaben erhalten!'); loadData(); }
    else toast(j.error, true);
}

function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModals() { document.querySelectorAll('.modal-overlay').forEach(m => m.classList.remove('open')); }
document.querySelectorAll('[data-close]').forEach(el => el.onclick = closeModals);
document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if (e.target === m) closeModals(); }));

document.getElementById('btn-offer').onclick = () => {
    if (!homeMarker) {
        const p = DATA.me.lat !== null ? [DATA.me.lat, DATA.me.lng] : [EV.lat, EV.lng];
        homeMarker = L.marker(p, { draggable: true }).addTo(map);
        map.setView(p, 12);
    }
    openModal('offer-modal');
    setTimeout(() => map.invalidateSize(), 100);
};

document.getElementById('btn-request').onclick = () => {
    const p = DATA.me.lat !== null ? [DATA.me.lat, DATA.me.lng] : [EV.lat, EV.lng];
    if (!pickupMarker) pickupMarker = L.marker(p, { draggable: true }).addTo(map);
    currentRequestId = null;
    renderGruppen();
    openModal('request-modal');
    setTimeout(() => map.invalidateSize(), 100);
};

map.on('click', e => {
    if (document.getElementById('request-modal').classList.contains('open')) {
        if (!pickupMarker) pickupMarker = L.marker(e.latlng, { draggable: true }).addTo(map);
        else pickupMarker.setLatLng(e.latlng);
    } else if (document.getElementById('offer-modal').classList.contains('open')) {
        if (!homeMarker) homeMarker = L.marker(e.latlng, { draggable: true }).addTo(map);
        else homeMarker.setLatLng(e.latlng);
    }
});

document.getElementById('o-breite').oninput = function () {
    document.getElementById('o-breite-val').textContent = parseFloat(this.value).toFixed(1).replace('.', ',') + ' km';
};
document.getElementById('o-richtung').onchange = function () {
    document.getElementById('hin-row').style.display = this.value === 'nur_zurueck' ? 'none' : '';
    document.getElementById('zurueck-row').style.display = this.value === 'nur_hin' ? 'none' : '';
};

document.getElementById('o-save').onclick = async () => {
    const p = homeMarker ? homeMarker.getLatLng() : null;
    if (!p) return toast('Bitte Wohnort-Marker setzen.', true);
    const j = await api({
        action: 'create_offer',
        richtung: document.getElementById('o-richtung').value,
        hin_flexibel: document.getElementById('o-hin-flex').checked ? 1 : 0,
        hin_von: document.querySelector('[name=hin_von]').value,
        hin_bis: document.querySelector('[name=hin_bis]').value,
        zurueck_flexibel: document.getElementById('o-zurueck-flex').checked ? 1 : 0,
        zurueck_von: document.querySelector('[name=zurueck_von]').value,
        zurueck_bis: document.querySelector('[name=zurueck_bis]').value,
        breite_km: document.getElementById('o-breite').value,
        lat: p.lat, lng: p.lng
    });
    if (j.ok) {
        closeModals();
        toast(j.matched > 0 ? 'Fahrt gespeichert! ' + j.matched + ' Gesuch(e) passt/passen in deinen Streifen – Nutzer wurden benachrichtigt.' : 'Fahrt gespeichert!');
        loadData();
    } else toast(j.error, true);
};

document.getElementById('r-save').onclick = async () => {
    const p = pickupMarker ? pickupMarker.getLatLng() : null;
    if (!p) return toast('Bitte Abholort setzen.', true);
    const gruppen = [];
    document.querySelectorAll('.rg-g').forEach(sel => {
        const i = sel.dataset.i;
        const a = document.querySelector('.rg-a[data-i="' + i + '"]');
        if (a && a.value !== '') gruppen.push({ g: sel.value, alter: parseInt(a.value, 10) });
    });
    const j = await api({
        action: 'create_request',
        lat: p.lat, lng: p.lng,
        personenzahl: document.getElementById('r-personen').value,
        gebot: document.getElementById('r-gebot').value,
        gruppen: JSON.stringify(gruppen)
    });
    if (j.ok) {
        closeModals();
        toast(j.matched > 0 ? 'Gesuch gespeichert! Es liegt bereits im Streifen von ' + j.matched + ' Fahrt(en) – Fahrer wurden benachrichtigt.' : 'Gesuch gespeichert!');
        loadData();
    } else toast(j.error, true);
};

loadData();
setInterval(loadData, 20000);
</script>

<?php include __DIR__ . '/footer.php'; ?>
