<?php
require_once __DIR__ . '/../lib.php';

$pageTitle = 'Tickets & Preise';
$base = '../';
$u = require_admin();

$events = db()->query('SELECT * FROM events ORDER BY datum ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_typ') {
        $f = [
            'event_id' => ($_POST['event_id'] ?? '') !== '' ? (int)$_POST['event_id'] : null,
            'name' => trim($_POST['name'] ?? ''),
            'preis' => max(0, min(500, (float)($_POST['preis'] ?? 8))),
            'einlass_bis' => ($_POST['einlass_bis'] ?? '') !== '' ? substr((string)$_POST['einlass_bis'], 0, 5) : null,
            'ziel_geschlecht' => in_array($_POST['ziel_geschlecht'] ?? '', ['alle', 'W', 'M', 'D'], true) ? $_POST['ziel_geschlecht'] : 'alle',
            'ziel_alter_min' => max(14, min(99, (int)($_POST['ziel_alter_min'] ?? 14))),
            'ziel_alter_max' => max(14, min(99, (int)($_POST['ziel_alter_max'] ?? 99))),
            'aktiv' => 1,
        ];
        if ($f['name'] === '') {
            set_flash('Name fehlt.', 'error');
        } else {
            db()->prepare('INSERT INTO ticket_typen (event_id, name, preis, einlass_bis, ziel_geschlecht, ziel_alter_min, ziel_alter_max, aktiv) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
                ->execute([$f['event_id'], $f['name'], $f['preis'], $f['einlass_bis'], $f['ziel_geschlecht'], $f['ziel_alter_min'], $f['ziel_alter_max']]);
            set_flash('Ticket-Typ angelegt: ' . $f['name']);
        }
    } elseif ($action === 'toggle_typ') {
        db()->prepare('UPDATE ticket_typen SET aktiv = 1 - aktiv WHERE id = ?')->execute([(int)$_POST['id']]);
    } elseif ($action === 'delete_typ') {
        db()->prepare('DELETE FROM ticket_typen WHERE id = ?')->execute([(int)$_POST['id']]);
        set_flash('Ticket-Typ gelöscht.');
    } elseif ($action === 'save_modus') {
        set_setting('ticket_nachkauf', ($_POST['nachkauf'] ?? 'guthaben') === 'kasse' ? 'kasse' : 'guthaben');
        set_flash('Nachkauf-Einstellung gespeichert.');
    }
    header('Location: tickets.php');
    exit;
}

$typen = db()->query('SELECT t.*, e.titel AS event_titel FROM ticket_typen t LEFT JOIN events e ON e.id = t.event_id ORDER BY t.event_id IS NULL DESC, t.preis ASC')->fetchAll();
$nachkauf = ticket_nachkauf_modus();

include __DIR__ . '/../header.php';
?>

<h1>🎟️ Tickets & Preisangebote</h1>
<p class="muted">Lege pro Event Ticket-Typen an (z. B. Early Bird 5 €, Standard 8 €, Last Chance 10 € oder ein kostenloses Free Ticket) – mit Bedingungen und Zielgruppen. Nutzer-Seite: <a href="../tickets.php">tickets.php</a>.</p>

<div class="card">
    <h2>Neuen Ticket-Typ anlegen</h2>
    <form method="post">
        <input type="hidden" name="action" value="save_typ">
        <div class="form-row">
            <label>Event <select name="event_id">
                <option value="">Alle Events (global)</option>
                <?php foreach ($events as $e): ?>
                    <option value="<?= (int)$e['id'] ?>"><?= h($e['titel']) ?> (<?= h(date('d.m.Y', strtotime((string)$e['datum']))) ?>)</option>
                <?php endforeach; ?>
            </select></label>
            <label>Name <input type="text" name="name" required maxlength="60" placeholder="Early Bird / Standard / Free Ticket"></label>
            <label>Preis in € (0 = kostenlos) <input type="number" name="preis" step="0.5" min="0" max="500" value="8"></label>
            <label>Einlass nur bis (HH:MM, leer = ohne Bedingung) <input type="time" name="einlass_bis"></label>
        </div>
        <div class="form-row">
            <label>Zielgruppe Geschlecht <select name="ziel_geschlecht">
                <option value="alle">Alle</option>
                <option value="W">Weiblich</option>
                <option value="M">Männlich</option>
                <option value="D">Divers</option>
            </select></label>
            <label>Alter von <input type="number" name="ziel_alter_min" min="14" max="99" value="14"></label>
            <label>Alter bis <input type="number" name="ziel_alter_max" min="14" max="99" value="99"></label>
        </div>
        <button class="btn" type="submit">+ Ticket-Typ anlegen</button>
    </form>
</div>

<div class="card">
    <h2>Angelegte Ticket-Typen</h2>
    <div class="table-wrap">
        <table class="list">
            <tr><th>Event</th><th>Name</th><th>Preis</th><th>Einlass bis</th><th>Zielgruppe</th><th>Status</th><th></th></tr>
            <?php foreach ($typen as $t): ?>
                <tr>
                    <td><?= h($t['event_titel'] ?? 'alle Events') ?></td>
                    <td><strong><?= h($t['name']) ?></strong></td>
                    <td><?= (float)$t['preis'] > 0 ? money((float)$t['preis']) : 'kostenlos' ?></td>
                    <td><?= $t['einlass_bis'] ? h($t['einlass_bis']) . ' Uhr' : '–' ?></td>
                    <td class="muted"><?= h($t['ziel_geschlecht']) ?> <?= (int)$t['ziel_alter_min'] ?>–<?= (int)$t['ziel_alter_max'] ?></td>
                    <td><?= (int)$t['aktiv'] ? 'aktiv' : 'inaktiv' ?></td>
                    <td>
                        <form method="post" style="display:inline"><input type="hidden" name="action" value="toggle_typ"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn small ghost" type="submit"><?= (int)$t['aktiv'] ? 'Deaktivieren' : 'Aktivieren' ?></button></form>
                        <form method="post" style="display:inline"><input type="hidden" name="action" value="delete_typ"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn small ghost" type="submit">Löschen</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$typen): ?><tr><td colspan="7" class="muted">Noch keine Ticket-Typen angelegt.</td></tr><?php endif; ?>
        </table>
    </div>
</div>

<div class="card">
    <h2>Bedingung bei späterem Erscheinen</h2>
    <p class="muted">Hat ein Ticket eine Einlass-bis-Zeit (z. B. 22:00) und der Besucher kommt später, wird die <strong>Differenz zum teuersten aktiven Ticket-Typ des Events</strong> (in seiner Zielgruppe) fällig. Wie wird nachgekauft?</p>
    <form method="post">
        <input type="hidden" name="action" value="save_modus">
        <label class="fld">Nachkauf-Modus <select name="nachkauf">
            <option value="guthaben" <?= $nachkauf === 'guthaben' ? 'selected' : '' ?>>Automatisch vom Party-Guthaben abziehen</option>
            <option value="kasse" <?= $nachkauf === 'kasse' ? 'selected' : '' ?>>Differenz wird an der Kasse bezahlt</option>
        </select></label>
        <button class="btn" type="submit">Speichern</button>
    </form>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
