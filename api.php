<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');

function json_out(array $data): void
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$u = current_user();
if (!$u) {
    json_out(['ok' => false, 'error' => 'Nicht eingeloggt.']);
}
if (sperre_aktiv($u)) {
    json_out(['ok' => false, 'error' => 'Dein Konto ist gesperrt.']);
}

$action = $_REQUEST['action'] ?? '';
$db = db();
$loc = event_location();
$meId = (int)$u['id'];

switch ($action) {

    case 'map': {
        $me = [
            'id' => $meId,
            'genderAge' => gender_age($u),
            'guthaben' => (float)$u['guthaben'],
            'lat' => $u['lat'] !== null ? (float)$u['lat'] : null,
            'lng' => $u['lng'] !== null ? (float)$u['lng'] : null,
            'telefon' => $u['handynummer'],
        ];

        $offersOut = [];
        $st = $db->query('SELECT * FROM ride_offers WHERE aktiv = 1 ORDER BY id DESC');
        foreach ($st->fetchAll() as $o) {
            $owner = fetch_user((int)$o['user_id']);
            if (!$owner) {
                continue;
            }
            $bidsOut = [];
            $stB = $db->prepare('SELECT b.*, u.geschlecht, u.geburtsdatum FROM bids b JOIN users u ON u.id = b.bidder_id WHERE b.offer_id = ? ORDER BY b.betrag DESC, b.id ASC');
            $stB->execute([(int)$o['id']]);
            foreach ($stB->fetchAll() as $b) {
                $bidsOut[] = [
                    'id' => (int)$b['id'],
                    'mine' => (int)$b['bidder_id'] === $meId,
                    'genderAge' => $b['geschlecht'] . age($b['geburtsdatum']),
                    'betrag' => (float)$b['betrag'],
                    'status' => $b['status'],
                ];
            }
            $offersOut[] = [
                'id' => (int)$o['id'],
                'mine' => (int)$o['user_id'] === $meId,
                'genderAge' => gender_age($owner),
                'richtung' => $o['richtung'],
                'hinFlexibel' => (bool)(int)$o['hin_flexibel'],
                'hinVon' => $o['hin_von'],
                'hinBis' => $o['hin_bis'],
                'zurueckFlexibel' => (bool)(int)$o['zurueck_flexibel'],
                'zurueckVon' => $o['zurueck_von'],
                'zurueckBis' => $o['zurueck_bis'],
                'breiteKm' => (float)$o['breite_km'],
                'lat' => (float)$o['lat'],
                'lng' => (float)$o['lng'],
                'bids' => $bidsOut,
            ];
        }

        $requestsOut = [];
        $st = $db->query("SELECT r.*, u.geschlecht, u.geburtsdatum FROM ride_requests r JOIN users u ON u.id = r.user_id WHERE r.status = 'offen' ORDER BY r.id DESC");
        foreach ($st->fetchAll() as $r) {
            $gruppen = [];
            if (!empty($r['gruppen'])) {
                $decoded = json_decode((string)$r['gruppen'], true);
                if (is_array($decoded)) {
                    foreach ($decoded as $g) {
                        if (isset($g['g'], $g['alter'])) {
                            $gruppen[] = ['g' => $g['g'], 'alter' => (int)$g['alter']];
                        }
                    }
                }
            }
            $requestsOut[] = [
                'id' => (int)$r['id'],
                'mine' => (int)$r['user_id'] === $meId,
                'genderAge' => $r['geschlecht'] . age($r['geburtsdatum']),
                'personenzahl' => (int)$r['personenzahl'],
                'gruppen' => $gruppen,
                'gebot' => (float)$r['gebot'],
                'lat' => (float)$r['lat'],
                'lng' => (float)$r['lng'],
            ];
        }

        $rideOut = null;
        $stR = $db->prepare("SELECT * FROM rides WHERE (fahrer_id = ? OR mitfahrer_id = ?) AND status IN ('reserviert', 'unterwegs') ORDER BY id DESC LIMIT 1");
        $stR->execute([$meId, $meId]);
        if ($ride = $stR->fetch()) {
            $role = (int)$ride['fahrer_id'] === $meId ? 'fahrer' : 'mitfahrer';
            $other = fetch_user((int)($role === 'fahrer' ? $ride['mitfahrer_id'] : $ride['fahrer_id']));
            $rideOut = [
                'id' => (int)$ride['id'],
                'role' => $role,
                'status' => $ride['status'],
                'betrag' => (float)$ride['betrag'],
                'counterpart' => $other ? gender_age($other) : '?',
                'counterpartTel' => $other ? $other['handynummer'] : '',
                'pickupLat' => $ride['pickup_lat'] !== null ? (float)$ride['pickup_lat'] : null,
                'pickupLng' => $ride['pickup_lng'] !== null ? (float)$ride['pickup_lng'] : null,
                'scan1Zeit' => $ride['scan1_zeit'],
                'scan1Warnung' => (bool)(int)$ride['scan1_warnung'],
                'code' => 'MFR-RIDE:' . $ride['id'] . ':' . $ride['qr_token'],
                'fee' => NO_SHOW_FEE,
            ];
        }

        json_out(['ok' => true, 'data' => [
            'event' => ['name' => $loc['name'], 'lat' => $loc['lat'], 'lng' => $loc['lng']],
            'me' => $me,
            'offers' => $offersOut,
            'requests' => $requestsOut,
            'ride' => $rideOut,
        ]]);
    }

    case 'create_offer': {
        $richtung = $_POST['richtung'] ?? 'hin_zurueck';
        if (!in_array($richtung, ['hin_zurueck', 'nur_hin', 'nur_zurueck'], true)) {
            json_out(['ok' => false, 'error' => 'Ungültige Richtung.']);
        }
        $breite = (float)($_POST['breite_km'] ?? DEFAULT_CORRIDOR_KM);
        if ($breite < 0.5 || $breite > MAX_CORRIDOR_KM) {
            json_out(['ok' => false, 'error' => 'Streifenbreite muss zwischen 0,5 und ' . MAX_CORRIDOR_KM . ' km liegen.']);
        }
        $lat = (float)($_POST['lat'] ?? 0);
        $lng = (float)($_POST['lng'] ?? 0);
        if ($lat == 0 && $lng == 0) {
            json_out(['ok' => false, 'error' => 'Wohnort auf der Karte setzen.']);
        }
        $tf = static function (string $key): ?array {
            $flex = !empty($_POST[$key . '_flexibel']);
            if ($flex) {
                return [1, null, null];
            }
            $von = $_POST[$key . '_von'] ?? '';
            $bis = $_POST[$key . '_bis'] ?? '';
            if ($von === '' || $bis === '') {
                return [0, null, null];
            }
            return [0, $von, $bis];
        };
        [$hinFlex, $hinVon, $hinBis] = $tf('hin');
        [$zuFlex, $zuVon, $zuBis] = $tf('zurueck');

        $db->prepare('UPDATE users SET lat = ?, lng = ? WHERE id = ?')->execute([$lat, $lng, $meId]);
        $db->prepare(
            'INSERT INTO ride_offers (user_id, richtung, hin_flexibel, hin_von, hin_bis, zurueck_flexibel, zurueck_von, zurueck_bis, breite_km, lat, lng)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$meId, $richtung, $hinFlex, $hinVon, $hinBis, $zuFlex, $zuVon, $zuBis, $breite, $lat, $lng]);

        $matched = 0;
        $st = $db->prepare("SELECT r.*, u.username FROM ride_requests r JOIN users u ON u.id = r.user_id WHERE r.status = 'offen' AND r.user_id != ?");
        $st->execute([$meId]);
        foreach ($st->fetchAll() as $req) {
            if (point_in_corridor((float)$req['lat'], (float)$req['lng'], $lat, $lng, $loc['lat'], $loc['lng'], $breite)) {
                notify((int)$req['user_id'], 'match', '🔔 Neues Fahrtangebot von ' . gender_age($u) . ' fällt in deinen Wohnort (Richtung ' . richtung_text($richtung) . '). Dein Gesuch könnte passen!', 'radar.php');
                $matched++;
            }
        }
        json_out(['ok' => true, 'matched' => $matched]);
    }

    case 'create_request': {
        $lat = (float)($_POST['lat'] ?? 0);
        $lng = (float)($_POST['lng'] ?? 0);
        $personen = max(1, min(8, (int)($_POST['personenzahl'] ?? 1)));
        $gebot = max(0, min(100, (float)($_POST['gebot'] ?? 0)));
        if ($lat == 0 && $lng == 0) {
            json_out(['ok' => false, 'error' => 'Abholort auf der Karte setzen.']);
        }
        $db->prepare('UPDATE users SET lat = ?, lng = ? WHERE id = ?')->execute([$lat, $lng, $meId]);

        $gruppen = [];
        $raw = trim($_POST['gruppen'] ?? '');
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $g) {
                    $gg = strtoupper((string)($g['g'] ?? ''));
                    if (!in_array($gg, ['M', 'W', 'D'], true)) {
                        continue;
                    }
                    $alter = (int)($g['alter'] ?? 0);
                    if ($alter < 10 || $alter > 99) {
                        continue;
                    }
                    $gruppen[] = ['g' => $gg, 'alter' => $alter];
                }
            }
        }
        if (count($gruppen) > 7) {
            $gruppen = array_slice($gruppen, 0, 7);
        }

        $db->prepare('INSERT INTO ride_requests (user_id, personenzahl, gebot, gruppen, lat, lng) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$meId, $personen, $gebot, $gruppen ? json_encode($gruppen, JSON_UNESCAPED_UNICODE) : null, $lat, $lng]);

        $matched = 0;
        $st = $db->query('SELECT * FROM ride_offers WHERE aktiv = 1');
        foreach ($st->fetchAll() as $o) {
            if ((int)$o['user_id'] === $meId) {
                continue;
            }
            if (point_in_corridor($lat, $lng, (float)$o['lat'], (float)$o['lng'], $loc['lat'], $loc['lng'], (float)$o['breite_km'])) {
                notify((int)$o['user_id'], 'match', '🔔 Neues Mitfahr-Gesuch (' . gender_age($u) . ', ' . $personen . ' Pers., ' . money($gebot) . ') liegt im gelben Streifen deiner Fahrt!', 'radar.php');
                $matched++;
            }
        }
        json_out(['ok' => true, 'matched' => $matched]);
    }

    case 'place_bid': {
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $betrag = (float)($_POST['betrag'] ?? 0);
        $st = $db->prepare('SELECT * FROM ride_offers WHERE id = ? AND aktiv = 1');
        $st->execute([$offerId]);
        $offer = $st->fetch();
        if (!$offer) {
            json_out(['ok' => false, 'error' => 'Fahrtangebot nicht gefunden.']);
        }
        if ((int)$offer['user_id'] === $meId) {
            json_out(['ok' => false, 'error' => 'Eigenes Angebot kann nicht geboten werden.']);
        }
        if ($betrag < 2 || $betrag > 100) {
            json_out(['ok' => false, 'error' => 'Gebot muss zwischen 2 und 100 € liegen.']);
        }
        $st = $db->prepare("SELECT * FROM bids WHERE offer_id = ? AND bidder_id = ? AND status = 'offen'");
        $st->execute([$offerId, $meId]);
        $own = $st->fetch();
        if ($own) {
            if ($betrag <= (float)$own['betrag']) {
                json_out(['ok' => false, 'error' => 'Dein Gebot liegt bereits bei ' . money((float)$own['betrag']) . '. Nur Erhöhungen möglich.']);
            }
            $db->prepare('UPDATE bids SET betrag = ? WHERE id = ?')->execute([$betrag, (int)$own['id']]);
        } else {
            $db->prepare('INSERT INTO bids (offer_id, bidder_id, betrag) VALUES (?, ?, ?)')->execute([$offerId, $meId, $betrag]);
        }
        notify((int)$offer['user_id'], 'gebot', '💬 Neues Gebot von ' . gender_age($u) . ': ' . money($betrag) . ' für deine Fahrt.', 'radar.php');
        json_out(['ok' => true]);
    }

    case 'delete_offer': {
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $st = $db->prepare('SELECT * FROM ride_offers WHERE id = ?');
        $st->execute([$offerId]);
        $offer = $st->fetch();
        if (!$offer) {
            json_out(['ok' => false, 'error' => 'Angebot nicht gefunden.']);
        }
        if ((int)$offer['user_id'] !== $meId) {
            json_out(['ok' => false, 'error' => 'Nicht dein Angebot.']);
        }
        $st = $db->prepare("SELECT COUNT(*) AS c FROM rides WHERE offer_id = ? AND status IN ('reserviert', 'unterwegs')");
        $st->execute([$offerId]);
        if ((int)$st->fetch()['c'] > 0) {
            json_out(['ok' => false, 'error' => 'Für dieses Angebot läuft noch eine Fahrt – Löschen nicht möglich.']);
        }
        $db->prepare("DELETE FROM bids WHERE offer_id = ? AND status = 'offen'")->execute([$offerId]);
        $db->prepare('DELETE FROM ride_offers WHERE id = ?')->execute([$offerId]);
        json_out(['ok' => true]);
    }

    case 'accept_bid': {
        $bidId = (int)($_POST['bid_id'] ?? 0);
        $st = $db->prepare('SELECT b.*, o.id AS oid, o.user_id AS fahrer_id FROM bids b JOIN ride_offers o ON o.id = b.offer_id WHERE b.id = ?');
        $st->execute([$bidId]);
        $bid = $st->fetch();
        if (!$bid || (int)$bid['fahrer_id'] !== $meId) {
            json_out(['ok' => false, 'error' => 'Gebot gehört nicht zu deinem Angebot.']);
        }
        if ($bid['status'] !== 'offen') {
            json_out(['ok' => false, 'error' => 'Gebot ist nicht mehr verfügbar.']);
        }
        $bidder = fetch_user((int)$bid['bidder_id']);
        if (!$bidder || $bidder['lat'] === null || $bidder['lng'] === null) {
            json_out(['ok' => false, 'error' => 'Der Bieter hat keinen Wohnort auf der Karte gesetzt.']);
        }
        if ((float)$bidder['guthaben'] < (float)$bid['betrag']) {
            json_out(['ok' => false, 'error' => 'Guthaben des Bieters reicht nicht mehr aus.']);
        }
        $betrag = (float)$bid['betrag'];
        adjust_balance((int)$bidder['id'], -$betrag, 'mitfahrt_reserviert', 'Reservierung für Fahrt von ' . $u['vorname'] . ' (wird nach Scan freigegeben)');
        $db->prepare('INSERT INTO rides (offer_id, fahrer_id, mitfahrer_id, betrag, pickup_lat, pickup_lng, qr_token) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([(int)$bid['offer_id'], $meId, (int)$bidder['id'], $betrag, (float)$bidder['lat'], (float)$bidder['lng'], new_qr_token()]);
        $db->prepare("UPDATE bids SET status = 'angenommen' WHERE id = ?")->execute([$bidId]);
        $db->prepare("UPDATE bids SET status = 'abgelehnt' WHERE offer_id = ? AND id != ? AND status = 'offen'")->execute([(int)$bid['offer_id'], $bidId]);
        $db->prepare('UPDATE ride_offers SET aktiv = 0 WHERE id = ?')->execute([(int)$bid['offer_id']]);
        notify((int)$bidder['id'], 'ride', '✅ ' . gender_age($u) . ' hat dein Gebot (' . money($betrag) . ') angenommen! ' . money($betrag) . ' sind reserviert. Zeige dem Fahrer deinen QR-Code beim Einstieg.', 'qr.php');
        json_out(['ok' => true]);
    }

    case 'accept_request': {
        $reqId = (int)($_POST['request_id'] ?? 0);
        $st = $db->prepare("SELECT * FROM ride_requests WHERE id = ? AND status = 'offen'");
        $st->execute([$reqId]);
        $req = $st->fetch();
        if (!$req) {
            json_out(['ok' => false, 'error' => 'Gesuch nicht gefunden oder bereits erfüllt.']);
        }
        if ((int)$req['user_id'] === $meId) {
            json_out(['ok' => false, 'error' => 'Eigenes Gesuch kann nicht angenommen werden.']);
        }
        $suchender = fetch_user((int)$req['user_id']);
        if (!$suchender) {
            json_out(['ok' => false, 'error' => 'Nutzer nicht gefunden.']);
        }
        $gebot = (float)$req['gebot'];
        if ((float)$suchender['guthaben'] < $gebot) {
            json_out(['ok' => false, 'error' => 'Guthaben des Gesuchenden reicht nicht aus.']);
        }
        adjust_balance((int)$suchender['id'], -$gebot, 'mitfahrt_reserviert', 'Reservierung für Mitfahrt mit ' . $u['vorname']);
        $db->prepare('INSERT INTO rides (request_id, fahrer_id, mitfahrer_id, betrag, pickup_lat, pickup_lng, qr_token) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$reqId, $meId, (int)$suchender['id'], $gebot, (float)$req['lat'], (float)$req['lng'], new_qr_token()]);
        $db->prepare("UPDATE ride_requests SET status = 'erfuellt' WHERE id = ?")->execute([$reqId]);
        notify((int)$suchender['id'], 'ride', '✅ ' . gender_age($u) . ' nimmt dein Gesuch an! ' . money($gebot) . ' sind reserviert. Zeige dem Fahrer deinen QR-Code beim Einstieg.', 'qr.php');
        json_out(['ok' => true]);
    }

    case 'delete_request': {
        $reqId = (int)($_POST['request_id'] ?? 0);
        $db->prepare("DELETE FROM ride_requests WHERE id = ? AND user_id = ? AND status = 'offen'")->execute([$reqId, $meId]);
        json_out(['ok' => true]);
    }

    case 'ride_action': {
        $rideId = (int)($_POST['ride_id'] ?? 0);
        $typ = $_POST['typ'] ?? '';
        $st = $db->prepare('SELECT * FROM rides WHERE id = ?');
        $st->execute([$rideId]);
        $ride = $st->fetch();
        if (!$ride || ((int)$ride['fahrer_id'] !== $meId && (int)$ride['mitfahrer_id'] !== $meId)) {
            json_out(['ok' => false, 'error' => 'Fahrt nicht gefunden.']);
        }
        $istFahrer = (int)$ride['fahrer_id'] === $meId;
        $betrag = (float)$ride['betrag'];
        $fee = NO_SHOW_FEE;
        $code = trim($_POST['code'] ?? '');
        $expected = 'MFR-RIDE:' . $ride['id'] . ':' . $ride['qr_token'];

        if ($typ === 'scan1') {
            if (!$istFahrer) {
                json_out(['ok' => false, 'error' => 'Nur der Fahrer kann den Einstieg scannen.']);
            }
            if ($ride['status'] !== 'reserviert') {
                json_out(['ok' => false, 'error' => 'Fahrt ist nicht im Status reserviert.']);
            }
            if (!hash_equals($expected, $code)) {
                json_out(['ok' => false, 'error' => 'QR-Code passt nicht zu dieser Fahrt.']);
            }
            $scanLat = isset($_POST['scan_lat']) && $_POST['scan_lat'] !== '' ? (float)$_POST['scan_lat'] : null;
            $scanLng = isset($_POST['scan_lng']) && $_POST['scan_lng'] !== '' ? (float)$_POST['scan_lng'] : null;
            $warn = 0;
            if ($scanLat !== null && $ride['pickup_lat'] !== null) {
                $dist = haversine_km($scanLat, (float)$scanLng, (float)$ride['pickup_lat'], (float)$ride['pickup_lng']);
                if ($dist > GPS_TOLERANCE_KM) {
                    $warn = 1;
                }
            }
            $now = date('Y-m-d H:i:s');
            $db->prepare("UPDATE rides SET status = 'unterwegs', scan1_zeit = ?, scan1_lat = ?, scan1_lng = ?, scan1_warnung = ? WHERE id = ?")
                ->execute([$now, $scanLat, $scanLng, $warn, $rideId]);
            notify((int)$ride['mitfahrer_id'], 'ride', '🚗 Der Fahrer hat dich abgeholt (Scan 1). Gute Fahrt!', 'radar.php');
            json_out(['ok' => true, 'warn' => (bool)$warn]);
        }

        if ($typ === 'scan2') {
            if (!$istFahrer && !(int)$u['is_admin']) {
                json_out(['ok' => false, 'error' => 'Nur der Fahrer (oder Admin) kann die Ankunft bestätigen.']);
            }
            if ($ride['status'] !== 'unterwegs') {
                json_out(['ok' => false, 'error' => 'Erst Scan 1 (Einstieg) erforderlich.']);
            }
            if (!hash_equals($expected, $code)) {
                json_out(['ok' => false, 'error' => 'QR-Code passt nicht zu dieser Fahrt.']);
            }
            $db->prepare("UPDATE rides SET status = 'abgeschlossen', scan2_zeit = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $rideId]);
            adjust_balance((int)$ride['fahrer_id'], $betrag, 'mitfahrt_verdienst', 'Verdienst Mitfahrt #' . $rideId . ' (nach Scan 2)');
            notify((int)$ride['fahrer_id'], 'ride', '💰 Ankunft bestätigt – ' . money($betrag) . ' wurden deinem Guthaben gutgeschrieben.', 'guthaben.php');
            notify((int)$ride['mitfahrer_id'], 'ride', '🏁 Fahrt abgeschlossen. Danke fürs Mitfahren!', 'radar.php');
            json_out(['ok' => true]);
        }

        if ($typ === 'no_show_fahrer') {
            if ($istFahrer || $ride['status'] !== 'reserviert') {
                json_out(['ok' => false, 'error' => 'Meldung nicht möglich.']);
            }
            $db->prepare("UPDATE rides SET status = 'no_show_fahrer' WHERE id = ?")->execute([$rideId]);
            adjust_balance((int)$ride['mitfahrer_id'], $betrag, 'rueckzahlung', 'Volle Rückerstattung – Fahrer nicht erschienen (Fahrt #' . $rideId . ')');
            $fahrer = fetch_user((int)$ride['fahrer_id']);
            if ($fahrer && (float)$fahrer['guthaben'] >= $fee) {
                adjust_balance((int)$ride['fahrer_id'], -$fee, 'no_show_gebuehr', 'Ausgleichsgebühr No-Show (Fahrt #' . $rideId . ')');
                adjust_balance((int)$ride['mitfahrer_id'], $fee, 'entschaedigung', 'Entschädigung für ausgefallene Fahrt #' . $rideId);
            }
            notify((int)$ride['fahrer_id'], 'no_show', '⚠️ No-Show gemeldet: Fahrt #' . $rideId . ' wurde storniert. ' . money($fee) . ' Ausgleichsgebühr wurden ggf. abgebucht.', 'radar.php');
            notify((int)$ride['mitfahrer_id'], 'ride', '↩️ ' . money($betrag) . ' wurden dir zurückerstattet (Fahrer nicht erschienen).', 'guthaben.php');
            json_out(['ok' => true]);
        }

        if ($typ === 'no_show_mitfahrer') {
            if (!$istFahrer || $ride['status'] !== 'reserviert') {
                json_out(['ok' => false, 'error' => 'Meldung nicht möglich.']);
            }
            $db->prepare("UPDATE rides SET status = 'no_show_mitfahrer' WHERE id = ?")->execute([$rideId]);
            $rest = max(0, $betrag - $fee);
            adjust_balance((int)$ride['mitfahrer_id'], $rest, 'rueckzahlung', 'Rückerstattung abzgl. Ausgleichsgebühr (Fahrt #' . $rideId . ')');
            adjust_balance((int)$ride['fahrer_id'], min($fee, $betrag), 'entschaedigung', 'Entschädigung – Mitfahrer nicht erschienen (Fahrt #' . $rideId . ')');
            notify((int)$ride['mitfahrer_id'], 'no_show', '⚠️ No-Show gemeldet: Fahrt #' . $rideId . ' storniert. Abzüglich ' . money($fee) . ' Ausgleichsgebühr wurden ' . money($rest) . ' zurückerstattet.', 'guthaben.php');
            notify((int)$ride['fahrer_id'], 'ride', '💳 ' . money(min($fee, $betrag)) . ' Entschädigung erhalten (Mitfahrer nicht erschienen).', 'guthaben.php');
            json_out(['ok' => true]);
        }

        if ($typ === 'cancel') {
            if ($istFahrer || $ride['status'] !== 'reserviert') {
                json_out(['ok' => false, 'error' => 'Storno nur vor dem Einstieg möglich.']);
            }
            $db->prepare("UPDATE rides SET status = 'abgebrochen' WHERE id = ?")->execute([$rideId]);
            adjust_balance((int)$ride['mitfahrer_id'], $betrag, 'rueckzahlung', 'Storno durch Mitfahrer (Fahrt #' . $rideId . ')');
            notify((int)$ride['fahrer_id'], 'ride', '❌ Der Mitfahrer hat die Fahrt #' . $rideId . ' abgesagt. Betrag wurde zurückgebucht.', 'radar.php');
            json_out(['ok' => true]);
        }

        json_out(['ok' => false, 'error' => 'Unbekannte Aktion.']);
    }

    default:
        json_out(['ok' => false, 'error' => 'Unbekannte Aktion.']);
}
