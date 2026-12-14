<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Aktion';
$activePage = 'index';
$u = require_login();
gewinne_settle((int)$u['id']);

$a = null;
$id = (int)($_GET['id'] ?? 0);
if ($id > 0) {
    $st = db()->prepare('SELECT * FROM aktionen WHERE id = ? AND aktiv = 1');
    $st->execute([$id]);
    $a = $st->fetch() ?: null;
}
$typName = ['quiz' => '🧠 Schnellquiz', 'rad' => '🎡 Glücksrad', 'rubbellos' => '🎟️ Rubbellos'];

include __DIR__ . '/header.php';
?>

<?php if (!$a): ?>
    <div class="card">
        <h2>Aktion nicht gefunden</h2>
        <p class="muted">Diese Aktion existiert nicht oder ist nicht mehr aktiv.</p>
        <a class="btn" href="index.php">Zur Startseite</a>
    </div>
<?php elseif (!aktion_passt_ziel($a, $u)): ?>
    <div class="card">
        <h2><?= $typName[$a['typ']] ?>: <?= h($a['titel']) ?></h2>
        <p class="muted">Diese Aktion gilt nur für die Zielgruppe <?= h($a['ziel_geschlecht']) ?> <?= (int)$a['ziel_alter_min'] ?>–<?= (int)$a['ziel_alter_max'] ?>. Du bist leider nicht dabei. 🙈</p>
        <a class="btn" href="index.php">Zur Startseite</a>
    </div>
<?php else: ?>
<div class="card center" id="spiel-intro" style="max-width:640px;margin:0 auto">
    <h2><?= $typName[$a['typ']] ?>: <?= h($a['titel']) ?></h2>
    <?php if ($a['beschreibung']): ?><p class="muted"><?= h($a['beschreibung']) ?></p><?php endif; ?>
    <p>💰 Gewinn: <strong><?= money((float)$a['preis']) ?></strong>
        <?php if ((int)$a['freikarte_quote'] > 0): ?><span class="muted"> (<?= (int)$a['freikarte_quote'] ?> % Chance auf 🎟️ Freikarte statt Guthaben)</span><?php endif; ?>
    </p>
    <?php if ($a['typ'] === 'quiz'): ?>
        <p class="muted"> <?= (int)$a['fragen_anzahl'] ?> Fragen · <?= (int)$a['versuche'] ?> Versuch(e) · Thema: <?= h($a['thema']) ?> · Schwierigkeit: <?= h($a['schwierigkeit']) ?>. Nur wer alle Fragen richtig beantwortet, gewinnt!</p>
    <?php endif; ?>
    <?php if (!empty($a['gueltig_minuten']) || !empty($a['einloesbar_bis'])): ?>
        <p class="muted">⏳ Gewinn gültig:
            <?= !empty($a['gueltig_minuten']) ? (int)$a['gueltig_minuten'] . ' Minuten' : '' ?>
            <?= (!empty($a['gueltig_minuten']) && !empty($a['einloesbar_bis'])) ? ' / ' : '' ?>
            <?= !empty($a['einloesbar_bis']) ? 'einlösbar bis ' . h($a['einloesbar_bis']) . ' Uhr' : '' ?>.
            Nach Ablauf wird erspieltes Guthaben automatisch abgezogen – also schnell einlösen!</p>
    <?php endif; ?>
    <button class="btn" id="btn-start" style="margin-top:10px">▶ Mitspielen</button>
    <p class="muted" id="spiel-hinweis"></p>
</div>

<div class="card center" id="spiel-area" style="max-width:640px;margin:0 auto;display:none"></div>
<?php endif; ?>

<script>
const AKTION = <?= $a ? json_encode(['id' => (int)$a['id'], 'typ' => $a['typ'], 'preis' => (float)$a['preis'], 'fragenAnzahl' => (int)$a['fragen_anzahl']]) : 'null' ?>;
const intro = document.getElementById('spiel-intro');
const area = document.getElementById('spiel-area');
const hinweis = document.getElementById('spiel-hinweis');

async function api(params) {
    const r = await fetch('api_spiel.php', { method: 'POST', body: new URLSearchParams(params) });
    return r.json();
}
function euro(n) { return Number(n).toFixed(2).replace('.', ',') + ' €'; }

let tid = null, quiz = null, frageIdx = 0, werte = null;

function gewinnAnzeige(j) {
    let html = '<div class="gewinn-pop">🎉</div>';
    if (j.art === 'freikarte') {
        html += '<h2>🎟️ Freikarte gewonnen!</h2><p>Zeige die Freikarten-QR an der Kasse (Bezahlen-Seite).</p>';
    } else {
        html += '<h2>💰 ' + euro(j.betrag) + ' Gewinn!</h2><p>Das Guthaben ist schon auf deinem Konto' +
            (j.verfaellt ? ' – <strong class="warn">aber es läuft ab: ' + j.verfaellt + '</strong>' : '') + '. Löse es schnell an der Theke ein!</p>';
    }
    html += '<a class="btn" href="index.php">Zur Startseite</a> <a class="btn ghost" href="guthaben.php">Mein Guthaben</a>';
    area.innerHTML = html;
    area.style.display = '';
    if (intro) intro.style.display = 'none';
}

document.getElementById('btn-start')?.addEventListener('click', async () => {
    const j = await api({ action: 'start', aktion_id: AKTION.id });
    if (!j.ok) { hinweis.textContent = j.error; return; }
    tid = j.teilnahme_id;
    intro.style.display = 'none';
    area.style.display = '';
    if (j.typ === 'quiz') { quiz = j; frageIdx = 0; zeigeFrage(); }
    else if (j.typ === 'rad') { werte = j.werte; baueRad(); }
    else if (j.typ === 'rubbellos') { baueRubbellos(); }
});

function zeigeFrage() {
    const f = quiz.fragen[frageIdx];
    area.innerHTML = '<div class="quiz-head">Frage ' + (frageIdx + 1) + ' / ' + quiz.gesamt
        + ' <span class="muted">· 💰 ' + euro(quiz.preis) + ' sicher</span></div>'
        + '<h2 id="q-text">' + f.frage + '</h2><div class="quiz-antworten" id="q-antworten"></div>'
        + '<p class="muted" id="q-msg"></p>';
    const box = document.getElementById('q-antworten');
    const buchstaben = ['A', 'B', 'C', 'D'];
    f.antworten.forEach((txt, i) => {
        const b = document.createElement('button');
        b.className = 'btn quiz-answer';
        b.innerHTML = '<strong>' + buchstaben[i] + ':</strong> ' + txt;
        b.onclick = () => pruefe(i, b);
        box.appendChild(b);
    });
}

async function pruefe(i, btn) {
    const box = document.getElementById('q-antworten');
    box.querySelectorAll('button').forEach(b => b.disabled = true);
    btn.classList.add('locked');
    const f = quiz.fragen[frageIdx];
    const j = await api({ action: 'answer', teilnahme_id: tid, frage_id: f.id, antwort: ['a', 'b', 'c', 'd'][i] });
    await new Promise(r => setTimeout(r, 2000));
    if (j.richtig) {
        btn.classList.remove('locked');
        btn.classList.add('right');
        frageIdx++;
        if (frageIdx >= quiz.gesamt) {
            const c = await api({ action: 'claim', teilnahme_id: tid });
            if (c.ok) gewinnAnzeige(c);
            return;
        }
        setTimeout(zeigeFrage, 700);
    } else if (j.neustart) {
        btn.classList.add('wrong');
        document.getElementById('q-msg').textContent = '❌ Falsch! Du hast noch ' + j.versuche_uebrig + ' Neustart-Versuch(e). Neue Fragen …';
        await new Promise(r => setTimeout(r, 1600));
        quiz.fragen = j.fragen;
        quiz.gesamt = j.gesamt;
        frageIdx = 0;
        zeigeFrage();
    } else if (j.verloren) {
        btn.classList.add('wrong');
        area.innerHTML = '<h2>😢 Leider verloren</h2><p class="muted">Nicht aufgeben – beim nächsten Event gibt es neue Aktionen!</p><a class="btn" href="index.php">Zur Startseite</a>';
    }
}

function baueRad() {
    let html = '<h2>🎡 Glücksrad</h2><div class="rad-wrap"><div class="rad-pointer">▼</div><div class="rad" id="rad"><div class="rad-center">🎯</div>';
    werte.forEach((w, i) => {
        html += '<div class="rad-seg" style="transform: rotate(' + (i * 30) + 'deg)"><span>' + (w > 0 ? euro(w) : '‑') + '</span></div>';
    });
    html += '</div></div><div style="height:14px"></div><button class="btn" id="btn-spin">Drehen!</button><p class="muted" id="rad-msg"></p>';
    area.innerHTML = html;
    document.getElementById('btn-spin').onclick = async function () {
        this.disabled = true;
        const j = await api({ action: 'spin', teilnahme_id: tid });
        if (!j.ok) { document.getElementById('rad-msg').textContent = j.error; this.disabled = false; return; }
        const rad = document.getElementById('rad');
        const ziel = 360 * 5 + (360 - (j.index * 30 + 15));
        rad.style.transform = 'rotate(' + ziel + 'deg)';
        setTimeout(() => {
            if (j.art === 'niete') {
                document.getElementById('rad-msg').textContent = 'Leider Niete – morgen wieder drehen!';
            } else {
                gewinnAnzeige(j);
            }
        }, 4100);
    };
}

function baueRubbellos() {
    area.innerHTML = '<h2>🎟️ Rubbellos</h2><p class="muted">Tippe die Felder an, um sie zu rubbeln.</p><div class="scratch-row" id="s-row"></div><p class="muted" id="s-msg"></p>';
    const row = document.getElementById('s-row');
    for (let i = 0; i < 3; i++) {
        const d = document.createElement('div');
        d.className = 'scratch';
        d.textContent = '🎁';
        d.onclick = async () => {
            if (d.dataset.done) return;
            d.dataset.done = '1';
            const j = await api({ action: 'scratch', teilnahme_id: tid, feld: i });
            if (!j.ok) { d.textContent = '?'; return; }
            d.textContent = j.text;
            d.classList.add(j.gewinn ? 'win' : 'lose');
            if (j.gewinn) gewinnAnzeige(j);
            else if (j.verloren) document.getElementById('s-msg').textContent = 'Alle Felder rubbelig – leider nichts diesmal!';
        };
        row.appendChild(d);
    }
}
</script>

<?php include __DIR__ . '/footer.php'; ?>
