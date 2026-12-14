<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'QR scannen';
$base = '../';
$u = require_admin();

$lookup = null;
$lookupType = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $code = trim($_POST['code'] ?? '');
    $parts = explode(':', $code);

    if ($action === 'einloesen') {
        $gid = (int)$_POST['gewinn_id'];
        $st = db()->prepare("SELECT * FROM gewinne WHERE id = ? AND status = 'offen'");
        $st->execute([$gid]);
        $g = $st->fetch();
        if ($g) {
            db()->prepare("UPDATE gewinne SET status = 'eingeloest' WHERE id = ?")->execute([$gid]);
            $target = fetch_user((int)$g['user_id']);
            set_flash('✅ Freikarte von ' . ($target ? $target['vorname'] : 'Nutzer #' . $g['user_id']) . ' eingelöst. Guten Appetit bzw. gutes Spiel!');
        } else {
            set_flash('Freikarte nicht (mehr) gültig – evtl. bereits eingelöst oder abgelaufen.', 'error');
        }
        header('Location: scan.php');
        exit;
    } elseif ($action === 'lookup' && count($parts) === 3 && in_array($parts[0], ['MFR-PAY', 'MFR-RIDE', 'MFR-FREE', 'MFR-TICKET', 'MFR-OUT', 'MFR-GIFT', 'MFR-GOLD', 'MFR-VCHR', 'MFR-ORDER'], true)) {
        if ($parts[0] === 'MFR-PAY') {
            $st = db()->prepare('SELECT * FROM users WHERE id = ?');
            $st->execute([(int)$parts[1]]);
            $user = $st->fetch();
            if ($user && hash_equals($user['qr_token'], $parts[2])) {
                $lookup = ['type' => 'pay', 'user' => $user];
                $lookupType = 'pay';
            } else {
                set_flash('Unbekannter Zahlungs-QR-Code.', 'error');
            }
        } else {
            $st = db()->prepare('SELECT * FROM rides WHERE id = ?');
            $st->execute([(int)$parts[1]]);
            $ride = $st->fetch();
            if ($ride && hash_equals($ride['qr_token'], $parts[2])) {
                $lookup = ['type' => 'ride', 'ride' => $ride];
                $lookupType = 'ride';
            } else {
                set_flash('Unbekannter Fahrten-QR-Code.', 'error');
            }
        }
    } elseif ($action === 'charge') {
        $uid = (int)$_POST['user_id'];
        $betrag = (float)$_POST['betrag'];
        $target = fetch_user($uid);
        if (!$target) {
            set_flash('Nutzer nicht gefunden.', 'error');
        } elseif ($betrag <= 0) {
            set_flash('Betrag muss größer 0 sein.', 'error');
        } elseif ((float)$target['guthaben'] < $betrag) {
            set_flash('Guthaben reicht nicht aus (' . money((float)$target['guthaben']) . ').', 'error');
        } else {
            $neu = adjust_balance($uid, -$betrag, 'bar_zahlung', 'Theken-Zahlung (QR-Scan durch Kasse)');
            bonus_umsatz($uid, $betrag);
            set_flash('✅ ' . money($betrag) . ' abgebucht für ' . $target['vorname'] . '. Neues Guthaben: ' . money($neu));
        }
        header('Location: scan.php');
        exit;
    } elseif ($action === 'complete_ride') {
        $rideId = (int)$_POST['ride_id'];
        $st = db()->prepare('SELECT * FROM rides WHERE id = ?');
        $st->execute([$rideId]);
        $ride = $st->fetch();
        if ($ride && $ride['status'] === 'unterwegs') {
            db()->prepare("UPDATE rides SET status = 'abgeschlossen', scan2_zeit = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $rideId]);
            adjust_balance((int)$ride['fahrer_id'], (float)$ride['betrag'], 'mitfahrt_verdienst', 'Verdienst Mitfahrt #' . $rideId . ' (Scan an der Location)');
            fahrer_gutschein((int)$ride['fahrer_id']);
            set_flash('Fahrt #' . $rideId . ' abgeschlossen – Fahrer-Guthaben aktualisiert. 🎁 Fahrer-Bonus-Gutschein erhalten.');
        } else {
            set_flash('Fahrt nicht im passenden Status.', 'error');
        }
        header('Location: scan.php');
        exit;
    } elseif ($action === 'lookup' && count($parts) === 3 && $parts[0] === 'MFR-FREE') {
        $st = db()->prepare("SELECT g.*, a.titel AS aktion_titel FROM gewinne g LEFT JOIN aktionen a ON a.id = g.aktion_id WHERE g.user_id = ? AND g.code = ? AND g.status = 'offen'");
        $st->execute([(int)$parts[1], $code]);
        $g = $st->fetch();
        if ($g) {
            if ($g['verfaellt_am'] && $g['verfaellt_am'] <= date('Y-m-d H:i:s')) {
                gewinne_settle((int)$g['user_id']);
                set_flash('Diese Freikarte ist abgelaufen (' . $g['verfaellt_am'] . ').', 'error');
            } else {
                $lookup = ['type' => 'free', 'gewinn' => $g];
                $lookupType = 'free';
            }
        } else {
            set_flash('Unbekannter oder bereits eingelöster Freikarten-QR-Code.', 'error');
        }
    } elseif ($action === 'lookup' && count($parts) === 3 && $parts[0] === 'MFR-BDAY') {
        $st = db()->prepare("SELECT p.*, u.vorname AS kind_vorname, u.username AS kind_username, e.titel AS event_titel
            FROM geburtstag_pakete p JOIN users u ON u.id = p.user_id LEFT JOIN events e ON e.id = p.event_id
            WHERE p.id = ?");
        $st->execute([(int)$parts[1]]);
        $pk = $st->fetch();
        if ($pk && !hash_equals((string)$pk['qr_token'], $parts[2])) {
            $pk = false;
        }
        if ($pk && in_array($pk['status'], ['offen', 'bestaetigt'], true)) {
            if ($pk['gueltig_bis'] && $pk['gueltig_bis'] < date('Y-m-d H:i:s')) {
                set_flash('Dieses Geburtstags-Paket ist abgelaufen.', 'error');
            } else {
                $lookup = ['type' => 'bday', 'paket' => $pk];
                $lookupType = 'bday';
            }
        } else {
            set_flash('Geburtstags-Paket nicht gefunden oder bereits abgewickelt.', 'error');
        }
    } elseif ($action === 'bday_checkin') {
        $pid = (int)$_POST['paket_id'];
        $anwesend = max(0, (int)($_POST['anwesend'] ?? 0));
        $st = db()->prepare("SELECT p.*, u.vorname AS kind_vorname FROM geburtstag_pakete p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.status IN ('offen','bestaetigt')");
        $st->execute([$pid]);
        $pk = $st->fetch();
        if (!$pk) {
            set_flash('Paket nicht (mehr) aktiv.', 'error');
        } else {
            $S = geburtstag_settings();
            $gaeste = geburtstag_gaeste($pid);
            $zusagen = count(array_filter($gaeste, fn($g) => $g['status'] === 'angenommen'));
            db()->prepare("UPDATE geburtstag_pakete SET status = 'eingeloest' WHERE id = ?")->execute([$pid]);
            db()->prepare("UPDATE geburtstag_gaeste SET status = 'eingeloest' WHERE paket_id = ? AND status = 'angenommen'")->execute([$pid]);
            if ($anwesend >= $S['checkin_min']) {
                if ((int)$pk['event_id'] > 0) {
                    bonus_checkin((int)$pk['user_id'], (int)$pk['event_id']);
                    foreach ($gaeste as $g) {
                        if ($g['status'] === 'angenommen') bonus_checkin((int)$g['user_id'], (int)$pk['event_id']);
                    }
                }
                $geschenkTxt = $S['geschenk_aktiv'] ? ' Geschenk aushändigen: ' . $S['geschenk'] : '';
                set_flash('✅ Paket von ' . $pk['kind_vorname'] . ' eingecheckt: ' . $anwesend . ' Freunde anwesend (Mindestzahl ' . $S['checkin_min'] . ') – Gruppe ist KOSTENLOS drin.' . $geschenkTxt);
                notify((int)$pk['user_id'], 'geburtstag', '🎉 Eingecheckt! Ihr seid komplett kostenlos drin.' . ($S['geschenk_aktiv'] ? ' Geschenk: ' . $S['geschenk'] : ''));
            } elseif ($S['nicht_erfuellt'] === 'gueltig') {
                set_flash('⚠️ Nur ' . $anwesend . ' von mind. ' . $S['checkin_min'] . ' Freunden anwesend. Modus "gueltig": Tickets bleiben gültig, aber KEIN Geschenk.');
                notify((int)$pk['user_id'], 'geburtstag', '⚠️ Mindestzahl nicht erreicht – eure Tickets gelten, aber ohne Geschenk.');
            } else {
                set_flash('⚠️ Nur ' . $anwesend . ' von mind. ' . $S['checkin_min'] . ' Freunden anwesend. Modus "zahlen": Nur ' . $pk['kind_vorname'] . ' ist frei – alle anderen bitte normal an der Kasse kassieren.');
                notify((int)$pk['user_id'], 'geburtstag', '⚠️ Mindestzahl nicht erreicht – nur du bist frei, deine Freunde zahlen normal.');
            }
        }
        header('Location: scan.php');
        exit;
    } elseif ($action === 'lookup' && count($parts) === 3 && $parts[0] === 'MFR-TICKET') {
        $st = db()->prepare("SELECT t.*, tt.name AS typ_name, tt.einlass_bis, tt.event_id AS typ_event_id, e.titel AS event_titel
            FROM tickets t LEFT JOIN ticket_typen tt ON tt.id = t.typ_id LEFT JOIN events e ON e.id = t.event_id
            WHERE t.id = ?");
        $st->execute([(int)$parts[1]]);
        $tk = $st->fetch();
        if (!$tk || !hash_equals((string)$tk['qr_token'], $parts[2])) {
            $tk = false;
        }
        if ($tk && $tk['status'] === 'gueltig') {
            $lookup = ['type' => 'ticket', 'ticket' => $tk];
            $lookupType = 'ticket';
        } else {
            set_flash('Ticket nicht gefunden oder bereits eingelöst.', 'error');
        }
    } elseif ($action === 'einloesen_ticket') {
        $tid = (int)$_POST['ticket_id'];
        $st = db()->prepare("SELECT t.*, tt.name AS typ_name, tt.einlass_bis, tt.event_id AS typ_event_id FROM tickets t LEFT JOIN ticket_typen tt ON tt.id = t.typ_id WHERE t.id = ? AND t.status = 'gueltig'");
        $st->execute([$tid]);
        $tk = $st->fetch();
        if (!$tk) {
            set_flash('Ticket nicht (mehr) gültig.', 'error');
        } else {
            $user = fetch_user((int)$tk['user_id']);
            $hinweis = '';
            $spaet = $tk['einlass_bis'] && date('H:i') > (string)$tk['einlass_bis'];
            if ($spaet) {
                $differenz = round(ticket_hoechstpreis($tk['typ_event_id'] !== null ? (int)$tk['typ_event_id'] : null, $user) - (float)$tk['preis_bezahlt'], 2);
                if ($differenz > 0) {
                    if (ticket_nachkauf_modus() === 'guthaben' && $user && (float)$user['guthaben'] >= $differenz) {
                        adjust_balance((int)$tk['user_id'], -$differenz, 'ticket_nachkauf', 'Differenz nach Einlass-Bedingung (Ticket #' . $tid . ')');
                        $hinweis = ' Spät-Einlass: Differenz ' . money($differenz) . ' wurde vom Guthaben abgezogen.';
                    } else {
                        $hinweis = ' ⚠️ Spät-Einlass: Differenz von ' . money($differenz) . ' wird ' . (ticket_nachkauf_modus() === 'kasse' ? 'an der Kasse bezahlt' : 'vom Guthaben abgezogen (Guthaben reicht nicht – bitte an der Kasse kassieren)') . '.';
                    }
                }
            }
            db()->prepare("UPDATE tickets SET status = 'eingeloest', checkin_am = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $tid]);
            bonus_checkin((int)$tk['user_id'], $tk['typ_event_id'] !== null ? (int)$tk['typ_event_id'] : 0);
            set_flash('✅ Ticket "' . ($tk['typ_name'] ?? 'Ticket') . '" von ' . ($user ? $user['vorname'] : 'Nutzer #' . $tk['user_id']) . ' eingelöst. Eintritt gewähren.' . $hinweis);
        }
        header('Location: scan.php');
        exit;
    } elseif ($action === 'lookup' && count($parts) === 3 && $parts[0] === 'MFR-OUT') {
        $st = db()->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([(int)$parts[1]]);
        $user = $st->fetch();
        if ($user && hash_equals((string)$user['qr_token'], $parts[2])) {
            $lookup = ['type' => 'ausgang', 'user' => $user];
            $lookupType = 'ausgang';
        } else {
            set_flash('Unbekannter Ausgangs-QR-Code.', 'error');
        }
    } elseif ($action === 'lookup' && count($parts) === 3 && $parts[0] === 'MFR-GOLD') {
        $st = db()->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([(int)$parts[1]]);
        $goldUser = $st->fetch();
        if ($goldUser && hash_equals((string)$goldUser['qr_token'], $parts[2]) && gold_aktiv($goldUser)) {
            $lookup = ['type' => 'gold', 'user' => $goldUser];
            $lookupType = 'gold';
        } else {
            set_flash('Kein aktiver Gold-Status (Code unbekannt oder abgelaufen).', 'error');
        }
    } elseif ($action === 'lookup' && count($parts) === 3 && $parts[0] === 'MFR-GIFT') {
        $st = db()->prepare('SELECT g.*, u.vorname, u.username FROM bonus_geschenke g JOIN users u ON u.id = g.user_id WHERE g.id = ? AND g.status IN (\'bereit\',\'geoeffnet\')');
        $st->execute([(int)$parts[1]]);
        $gift = $st->fetch();
        if ($gift && hash_equals((string)$gift['qr_token'], $parts[2])) {
            $lookup = ['type' => 'gift', 'gift' => $gift];
            $lookupType = 'gift';
        } else {
            set_flash('Unbekannter oder bereits eingelöster Geschenk-QR-Code.', 'error');
        }
    } elseif ($action === 'einloesen_geschenk') {
        $st = db()->prepare("SELECT * FROM bonus_geschenke WHERE id = ? AND status = 'geoeffnet'");
        $st->execute([(int)$_POST['gift_id']]);
        $gift = $st->fetch();
        if ($gift) {
            db()->prepare("UPDATE bonus_geschenke SET status = 'eingeloest' WHERE id = ?")->execute([(int)$gift['id']]);
            $gUser = fetch_user((int)$gift['user_id']);
            set_flash('🎁 Geschenk "' . $gift['titel'] . '" von ' . ($gUser ? $gUser['vorname'] : 'Nutzer #' . $gift['user_id']) . ' eingelöst – Gegenstand/Wert ausgeben.');
        } else {
            set_flash('Geschenk nicht gefunden oder schon eingelöst.', 'error');
        }
        header('Location: scan.php');
        exit;
    } elseif ($action === 'lookup' && count($parts) === 3 && $parts[0] === 'MFR-VCHR') {
        $st = db()->prepare('SELECT * FROM gutscheine WHERE id = ?');
        $st->execute([(int)$parts[1]]);
        $vchr = $st->fetch();
        if ($vchr && hash_equals((string)$vchr['qr_token'], $parts[2]) && $vchr['status'] === 'aktiv') {
            $lookup = ['type' => 'vchr', 'vchr' => $vchr];
            $lookupType = 'vchr';
        } else {
            set_flash('Gutschein unbekannt, abgelaufen oder schon eingelöst.', 'error');
        }
    } elseif ($action === 'lookup' && count($parts) === 3 && $parts[0] === 'MFR-ORDER') {
        $st = db()->prepare('SELECT * FROM bestellungen WHERE id = ?');
        $st->execute([(int)$parts[1]]);
        $order = $st->fetch();
        if ($order && hash_equals((string)$order['code_token'], $parts[2])) {
            $lookup = ['type' => 'order', 'order' => $order];
            $lookupType = 'order';
        } else {
            set_flash('Bestellung unbekannt.', 'error');
        }
    } elseif ($action === 'einloesen_vchr') {
        $st = db()->prepare("SELECT * FROM gutscheine WHERE id = ? AND status = 'aktiv'");
        $st->execute([(int)$_POST['vchr_id']]);
        $vchr = $st->fetch();
        if ($vchr) {
            db()->prepare("UPDATE gutscheine SET status = 'eingeloest' WHERE id = ?")->execute([(int)$vchr['id']]);
            $vUser = fetch_user((int)$vchr['user_id']);
            set_flash('✓ Gutschein "' . $vchr['titel'] . '" (' . money((float)$vchr['wert']) . ') von ' . ($vUser ? $vUser['vorname'] : 'Nutzer #' . $vchr['user_id']) . ' eingelöst – Getränke ausgeben.');
        } else {
            set_flash('Gutschein nicht gefunden oder nicht mehr aktiv.', 'error');
        }
        header('Location: scan.php');
        exit;
    } elseif ($action === 'order_ok') {
        $st = db()->prepare('SELECT * FROM bestellungen WHERE id = ?');
        $st->execute([(int)$_POST['order_id']]);
        $order = $st->fetch();
        if ($order) {
            if ($order['zahlungsart'] === 'guthaben') {
                db()->prepare("UPDATE bestellungen SET status = 'abgeholt' WHERE id = ?")->execute([(int)$order['id']]);
                set_flash('🍺 Getränke ausgeben – Bestellung war schon per Guthaben bezahlt (' . money((float)$order['summe']) . ').');
            } else {
                db()->prepare("UPDATE bestellungen SET status = 'abgerechnet', bezahlt_am = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), (int)$order['id']]);
                set_flash('💳 Kartenzahlung erfasst: ' . money((float)$order['summe']) . ' – Getränke ausgeben.');
            }
        } else {
            set_flash('Bestellung nicht gefunden.', 'error');
        }
        header('Location: scan.php');
        exit;
    } elseif ($action === 'checkout') {
        $uid = (int)$_POST['user_id'];
        if (checkout_erfassen($uid)) {
            $target = fetch_user($uid);
            set_flash('🚪 Ausgang erfasst: ' . ($target ? h(gender_age($target)) . ' ' . h($target['vorname'] . ' ' . $target['nachname']) : 'Nutzer #' . $uid) . ' ist gegangen.');
        } else {
            set_flash('Nutzer nicht gefunden.', 'error');
        }
        header('Location: scan.php');
        exit;
    } else {
        set_flash('Code konnte nicht gelesen werden. Format: MFR-PAY:id:token', 'error');
    }
}

include __DIR__ . '/../header.php';
?>

<h1>📷 Theken-Kasse: QR scannen</h1>
<p class="muted">USB-Barcode-Scanner oder manuelle Eingabe. Der Cursor steht automatisch im Eingabefeld.</p>

<div class="card" style="max-width:560px">
    <form method="post" action="scan.php">
        <input type="hidden" name="action" value="lookup">
        <label class="fld">QR-Code Inhalt</label>
        <input type="text" name="code" id="qr-input" placeholder="MFR-PAY:…" autofocus required
               style="font-family:monospace;font-size:1.1rem">
        <div style="height:10px"></div>
        <button class="btn" type="submit">Code prüfen</button>
    </form>
</div>

<?php if ($lookupType === 'pay' && $lookup): ?>
    <div class="card" style="max-width:560px">
        <h2>💳 Zahlung</h2>
        <p><strong><?= h(gender_age($lookup['user'])) ?> <?= h($lookup['user']['vorname'] . ' ' . $lookup['user']['nachname']) ?></strong>
            (<?= h($lookup['user']['username']) ?>)</p>
        <p>Aktuelles Guthaben: <strong><?= money((float)$lookup['user']['guthaben']) ?></strong></p>
        <form method="post" action="scan.php">
            <input type="hidden" name="action" value="charge">
            <input type="hidden" name="user_id" value="<?= (int)$lookup['user']['id'] ?>">
            <label class="fld">Betrag (€)</label>
            <input type="number" name="betrag" step="0.50" min="0.50" value="" required autofocus>
            <div style="height:10px"></div>
            <button class="btn ok" type="submit">Abbuchung durchführen</button>
        </form>
    </div>
<?php elseif ($lookupType === 'free' && $lookup): ?>
    <div class="card" style="max-width:560px">
        <h2>🎟️ Freikarte einlösen</h2>
        <p class="muted">Aktion: <strong><?= h($lookup['gewinn']['aktion_titel'] ?? 'Aktion') ?></strong>
            <?= $lookup['gewinn']['verfaellt_am'] ? '· gültig bis ' . h($lookup['gewinn']['verfaellt_am']) : '' ?></p>
        <form method="post" action="scan.php">
            <input type="hidden" name="action" value="einloesen">
            <input type="hidden" name="gewinn_id" value="<?= (int)$lookup['gewinn']['id'] ?>">
            <button class="btn ok" type="submit">✅ Freikarte bestätigen (Eintritt gewähren)</button>
        </form>
    </div>
<?php elseif ($lookupType === 'bday' && $lookup): ?>
    <div class="card" style="max-width:640px">
        <h2>🎂 Geburtstags-Paket: <?= h($lookup['paket']['kind_vorname']) ?> (<?= h($lookup['paket']['kind_username']) ?>)</h2>
        <p class="muted">Event: <?= h((string)$lookup['paket']['event_titel']) ?: '–' ?> · gültig bis <?= h(date('d.m.Y', strtotime((string)$lookup['paket']['gueltig_bis']))) ?></p>
        <?php $bdayGaeste = geburtstag_gaeste((int)$lookup['paket']['id']); $bdayZusagen = array_filter($bdayGaeste, fn($g) => $g['status'] === 'angenommen'); ?>
        <div class="table-wrap">
            <table class="list">
                <tr><th>Freund</th><th>App-Name</th><th>Status</th></tr>
                <?php foreach ($bdayGaeste as $bg): ?>
                    <tr>
                        <td><?= h($bg['vorname']) ?> (<?= h(gender_age($bg)) ?>)</td>
                        <td class="muted"><?= h($bg['username']) ?></td>
                        <td><?= $bg['status'] === 'angenommen' ? '✅ Zusage' : ($bg['status'] === 'abgelehnt' ? '❌ Abgesagt' : '⏳ offen') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$bdayGaeste): ?><tr><td colspan="3" class="muted">Noch keine Einladungen.</td></tr><?php endif; ?>
            </table>
        </div>
        <p class="muted">Zusagen: <strong><?= count($bdayZusagen) ?></strong> · Mindestzahl zum Gratis-Paket: <strong><?= (int)geburtstag_settings()['checkin_min'] ?></strong> (Modus sonst: <?= geburtstag_settings()['nicht_erfuellt'] === 'zahlen' ? 'alle zahlen, nur Geburtstagskind frei' : 'Tickets gültig, kein Geschenk' ?><?= geburtstag_settings()['geschenk_aktiv'] ? ' · Geschenk: ' . h(geburtstag_settings()['geschenk']) : '' ?>)</p>
        <form method="post" action="scan.php">
            <input type="hidden" name="action" value="bday_checkin">
            <input type="hidden" name="paket_id" value="<?= (int)$lookup['paket']['id'] ?>">
            <label class="fld">Wie viele Freunde sind JETZT tatsächlich zusammen mit dem Geburtstagskind anwesend?</label>
            <input type="number" name="anwesend" min="0" max="50" value="<?= count($bdayZusagen) ?>" required>
            <div style="height:10px"></div>
            <button class="btn ok" type="submit">✅ Gruppe zusammen einchecken</button>
        </form>
    </div>
<?php elseif ($lookupType === 'ticket' && $lookup): ?>
    <div class="card" style="max-width:560px">
        <h2>🎟️ Ticket einlösen</h2>
        <p><strong><?= h($lookup['ticket']['typ_name'] ?? 'Ticket') ?></strong>
            <?= $lookup['ticket']['event_titel'] ? '· ' . h($lookup['ticket']['event_titel']) : '' ?></p>
        <?php
            $tkUser = fetch_user((int)$lookup['ticket']['user_id']);
            $tkSpaet = $lookup['ticket']['einlass_bis'] && date('H:i') > (string)$lookup['ticket']['einlass_bis'];
            $tkDiff = 0.0;
            if ($tkSpaet) {
                $tkDiff = round(ticket_hoechstpreis($lookup['ticket']['typ_event_id'] !== null ? (int)$lookup['ticket']['typ_event_id'] : null, $tkUser) - (float)$lookup['ticket']['preis_bezahlt'], 2);
            }
        ?>
        <p class="muted">
            Bezahlt: <?= (float)$lookup['ticket']['preis_bezahlt'] > 0 ? money((float)$lookup['ticket']['preis_bezahlt']) : 'kostenlos' ?>
            <?= $lookup['ticket']['einlass_bis'] ? '· Bedingung: Einlass bis ' . h($lookup['ticket']['einlass_bis']) . ' Uhr' : '' ?>
        </p>
        <?php if ($tkSpaet): ?>
            <p class="warn">⏰ Spät-Einlass! <?= $tkDiff > 0 ? 'Differenz: <strong>' . money($tkDiff) . '</strong> – ' . (ticket_nachkauf_modus() === 'guthaben' ? 'wird beim Einlösen automatisch vom Guthaben abgezogen.' : 'wird an der Kasse bezahlt.') : 'Keine Differenz fällig.' ?></p>
        <?php endif; ?>
        <form method="post" action="scan.php">
            <input type="hidden" name="action" value="einloesen_ticket">
            <input type="hidden" name="ticket_id" value="<?= (int)$lookup['ticket']['id'] ?>">
            <button class="btn ok" type="submit">✅ Ticket bestätigen (Eintritt gewähren)</button>
        </form>
    </div>
<?php elseif ($lookupType === 'gold' && $lookup): ?>
    <div class="card" style="max-width:560px">
        <h2>👑 Gold-Mitglied</h2>
        <p><strong><?= h(gender_age($lookup['user'])) ?> <?= h($lookup['user']['vorname'] . ' ' . $lookup['user']['nachname']) ?></strong>
            (<?= h($lookup['user']['username']) ?>)</p>
        <p class="muted">Gold-Card gültig noch <strong><?= gold_tage_rest($lookup['user']) ?> Tage</strong> (bis <?= h(date('d.m.Y', strtotime((string)$lookup['user']['gold_bis']))) ?>).</p>
        <p class="ok">✅ Freier Einlass gewähren.</p>
    </div>
<?php elseif ($lookupType === 'vchr' && $lookup): ?>
    <div class="card" style="max-width:560px">
        <h2>🎟️ Getränkegutschein einlösen</h2>
        <p><strong><?= h($lookup['vchr']['titel']) ?></strong> · Wert: <?= money((float)$lookup['vchr']['wert']) ?></p>
        <?php $vUser = fetch_user((int)$lookup['vchr']['user_id']); ?>
        <p class="muted">Für <?= $vUser ? h(gender_age($vUser)) . ' ' . h($vUser['vorname']) : 'Nutzer #' . (int)$lookup['vchr']['user_id'] ?>
            · läuft ab <?= h(date('d.m.Y H:i', strtotime((string)$lookup['vchr']['laeuft_ab']))) ?> · Quelle: <?= h($lookup['vchr']['quelle']) ?></p>
        <form method="post" action="scan.php">
            <input type="hidden" name="action" value="einloesen_vchr">
            <input type="hidden" name="vchr_id" value="<?= (int)$lookup['vchr']['id'] ?>">
            <button class="btn ok" type="submit">✅ Gutschein einlösen – Getränke ausgeben</button>
        </form>
    </div>
<?php elseif ($lookupType === 'order' && $lookup): ?>
    <?php
        $o = $lookup['order'];
        $stPos = db()->prepare('SELECT * FROM bestellung_positionen WHERE bestellung_id = ?');
        $stPos->execute([(int)$o['id']]);
        $positionen = $stPos->fetchAll();
        $oUser = fetch_user((int)$o['user_id']);
    ?>
    <div class="card" style="max-width:560px">
        <h2>🥤 Getränkebestellung #<?= (int)$o['id'] ?></h2>
        <p><?= $oUser ? h(gender_age($oUser)) . ' ' . h($oUser['vorname']) : 'Nutzer #' . (int)$o['user_id'] ?>
            · <?= $o['zahlungsart'] === 'guthaben' ? '💰 per Guthaben bezahlt' : '💳 EC-Karte an der Kasse' ?>
            · Trinkgeld: <?= money((float)$o['trinkgeld']) ?></p>
        <table class="tabelle">
            <tr><th>Getränk</th><th>Menge</th><th>Einzelpreis</th></tr>
            <?php foreach ($positionen as $po): ?>
            <tr><td><?= h($po['name']) ?></td><td><?= (int)$po['menge'] ?>×</td><td><?= money((float)$po['preis']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <p><strong>Summe: <?= money((float)$o['summe']) ?></strong>
            <?php if ($o['zahlungsart'] !== 'guthaben' && $o['status'] === 'offen'): ?>
                <span class="warn">· noch NICHT bezahlt</span>
            <?php endif; ?></p>
        <form method="post" action="scan.php">
            <input type="hidden" name="action" value="order_ok">
            <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
            <button class="btn ok" type="submit"><?= $o['zahlungsart'] === 'guthaben' ? '✅ Getränke ausgeben (bezahlt)' : '💳 Kartenzahlung erfasst – Getränke ausgeben' ?></button>
        </form>
    </div>
<?php elseif ($lookupType === 'gift' && $lookup): ?>
    <div class="card" style="max-width:560px">
        <h2>🎁 Bonus-Geschenk einlösen</h2>
        <p><strong><?= h($lookup['gift']['titel']) ?></strong> für <?= h($lookup['gift']['vorname']) ?> (<?= h($lookup['gift']['username']) ?>)</p>
        <p class="muted">Wert: <?= $lookup['gift']['wert_typ'] === 'guthaben' ? money((float)$lookup['gift']['wert']) . ' (Guthaben wurde bereits gutgeschrieben)' : 'Sachwert/Prämie' ?>
            <?= $lookup['gift']['geoeffnet_am'] ? '· geöffnet am ' . h($lookup['gift']['geoeffnet_am']) : '' ?></p>
        <form method="post" action="scan.php">
            <input type="hidden" name="action" value="einloesen_geschenk">
            <input type="hidden" name="gift_id" value="<?= (int)$lookup['gift']['id'] ?>">
            <button class="btn ok" type="submit">✅ Geschenk ausgeben (einlösen)</button>
        </form>
    </div>
<?php elseif ($lookupType === 'ausgang' && $lookup): ?>
    <div class="card" style="max-width:560px">
        <h2>🚪 Ausgang / Check-out</h2>
        <p><strong><?= h(gender_age($lookup['user'])) ?> <?= h($lookup['user']['vorname'] . ' ' . $lookup['user']['nachname']) ?></strong>
            (<?= h($lookup['user']['username']) ?>)</p>
        <?php
            $coHeute = db()->prepare('SELECT COUNT(*) AS c FROM checkouts WHERE user_id = ? AND erstellt_am >= ?');
            $coHeute->execute([(int)$lookup['user']['id'], date('Y-m-d 00:00:00')]);
            $coCount = (int)$coHeute->fetch()['c'];
        ?>
        <?php if ($coCount > 0): ?>
            <p class="warn">⚠️ Diese Person wurde heute bereits <?= $coCount ?>× als gegangen erfasst.</p>
        <?php endif; ?>
        <form method="post" action="scan.php">
            <input type="hidden" name="action" value="checkout">
            <input type="hidden" name="user_id" value="<?= (int)$lookup['user']['id'] ?>">
            <button class="btn ok" type="submit">✅ Ausgang bestätigen – Person ist raus</button>
        </form>
    </div>
<?php elseif ($lookupType === 'ride' && $lookup): ?>
    <div class="card" style="max-width:560px">
        <h2>🚗 Fahrt #<?= (int)$lookup['ride']['id'] ?></h2>
        <p class="muted">Status: <strong><?= h($lookup['ride']['status']) ?></strong> · Betrag: <?= money((float)$lookup['ride']['betrag']) ?></p>
        <?php if ($lookup['ride']['status'] === 'unterwegs'): ?>
            <form method="post" action="scan.php">
                <input type="hidden" name="action" value="complete_ride">
                <input type="hidden" name="ride_id" value="<?= (int)$lookup['ride']['id'] ?>">
                <button class="btn ok" type="submit">Ankunft bestätigen (Scan 2) – Fahrer auszahlen</button>
            </form>
        <?php else: ?>
            <p class="muted">Scan 2 (Auszahlung) erst nach Einstieg (Scan 1) möglich.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<script>document.getElementById('qr-input')?.focus();</script>

<?php include __DIR__ . '/../footer.php'; ?>
