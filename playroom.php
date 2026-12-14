<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Playroom';
$activePage = 'playroom';
$u = current_user();
if (!$u) {
    header('Location: login.php');
    exit;
}
$S = play_settings();
gutscheine_settle();
$blockierte = play_blockierte($u);
$gespielt = 0;
$st = db()->prepare("SELECT COUNT(*) AS c FROM playroom_spiele WHERE (user1 = ? OR user2 = ?) AND status = 'fertig'");
$st->execute([(int)$u['id'], (int)$u['id']]);
$gespielt = (int)$st->fetch()['c'];
$gewonnen = 0;
$st = db()->prepare("SELECT COUNT(*) AS c FROM playroom_spiele WHERE gewinner_id = ?");
$st->execute([(int)$u['id']]);
$gewonnen = (int)$st->fetch()['c'];

$spielMeta = [
    'quiz' => ['emoji' => '🧠', 'name' => 'Quizduell', 'desc' => '5 Fragen, 4 Antworten, bei Gleichstand Sudden Death'],
    'beatdrop' => ['emoji' => '🎧', 'name' => 'Beat-Drop', 'desc' => 'Reaktionsspiel: tipppe genau beim Drop – schneller ist besser'],
    'whack' => ['emoji' => '🥁', 'name' => 'Whack the Beat', 'desc' => '30 Sekunden: erwische so viele Beats wie möglich'],
    'flip' => ['emoji' => '🍺', 'name' => 'Bierdeckel-Flip', 'desc' => '5 Versuche: triff die perfekte Stärke für den Flip'],
    'ballon' => ['emoji' => '🎈', 'name' => 'Ballon-Duell', 'desc' => '5 Runden: pump den Ballon – wer platzt, verliert'],
];
include __DIR__ . '/header.php';
?>
<div class="page-head">
    <h1>🎮 Playroom</h1>
    <p class="muted">Spiele gegeneinander um Getränkegutscheine. Kein Gegner da? Nach kurzer Wartezeit springt ein Bot ein.</p>
</div>

<?php if (!$S['aktiv']): ?>
<div class="card"><p class="muted">Der Playroom ist gerade deaktiviert. Schau später wieder vorbei!</p></div>
<?php else: ?>
<div class="card play-info">
    <span class="chip">🎁 Gewinn: <?= money($S['wert']) ?> Getränkegutschein</span>
    <span class="chip">⏱️ Gültig: <?= (int)$S['minuten'] ?> Minuten</span>
    <span class="chip">🎯 <?= (int)$gespielt ?> Spiele · <?= (int)$gewonnen ?> Siege</span>
</div>

<div class="tiles play-tiles">
    <?php foreach ($S['spiele'] as $key => $aktiv): if (!$aktiv) continue; $m = $spielMeta[$key] ?? null; if (!$m) continue; ?>
    <button class="tile play-tile" type="button" data-spiel="<?= h($key) ?>">
        <span class="tile-emoji"><?= $m['emoji'] ?></span>
        <strong><?= h($m['name']) ?></strong>
        <small><?= h($m['desc']) ?></small>
    </button>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card">
    <h3>🚫 Blockierte Spieler</h3>
    <?php if (!$blockierte): ?>
        <p class="muted">Niemand blockiert. Im Chat kannst du unangenehme Spieler blockieren oder melden.</p>
    <?php else: ?>
        <ul class="blockierte-liste">
            <?php foreach ($blockierte as $b): ?>
            <li><span class="gegner-chip blocked">🚫 <?= h($b['label']) ?></span>
                <button class="btn small ghost entblock-btn" data-user="<?= (int)$b['id'] ?>" type="button">Entblocken</button></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<div class="play-arena" id="play-arena" hidden>
    <div class="matchmaking" id="mm-box" hidden>
        <div class="mm-ring" id="mm-ring">
            <span class="mm-icon">🧠</span><span class="mm-icon">🎧</span><span class="mm-icon">🥁</span>
            <span class="mm-icon">🍺</span><span class="mm-icon">🎈</span>
        </div>
        <div class="mm-cloud" id="mm-cloud" hidden></div>
        <div class="mm-reveal" id="mm-reveal" hidden></div>
        <p class="mm-text" id="mm-text">Warte auf Gegner …</p>
    </div>
    <div class="score-bar" id="score-bar" hidden>
        <span>Du <strong id="score-ich">0</strong></span>
        <span class="score-colon">:</span>
        <span><strong id="score-gegner">0</strong> <span class="gegner-chip" id="gegner-chip">??</span></span>
        <span class="score-timer" id="score-timer" hidden></span>
    </div>
    <div class="game-area" id="game-area"></div>
    <div class="result-overlay" id="result-overlay" hidden>
        <div class="result-karte">
            <div class="schein-zoom" id="schein-zoom" hidden>
                <div class="geldschein schein-big"><span class="schein-wert" id="schein-wert"></span></div>
            </div>
            <h2 id="result-titel"></h2>
            <p class="muted" id="result-text"></p>
            <button class="btn" id="result-chat-btn" type="button">💬 Weiter zum Chat</button>
        </div>
    </div>
    <div class="chat-overlay" id="chat-overlay" hidden>
        <div class="chat-karte">
            <div class="chat-head">
                <span class="gegner-chip" id="chat-gegner">??</span>
                <span class="typing" id="chat-typing" hidden><span class="dots"><i>.</i><i>.</i><i>.</i></span> schreibt</span>
                <button class="btn small ghost" id="chat-actions-btn" type="button">⋯</button>
                <button class="btn small ghost" id="chat-close-btn" type="button">✕</button>
            </div>
            <div class="chat-msgs" id="chat-msgs"></div>
            <div class="chat-countdown" id="chat-countdown" hidden></div>
            <form class="chat-form" id="chat-form">
                <input type="text" id="chat-input" maxlength="300" placeholder="Nachricht …" autocomplete="off">
                <button class="btn small" type="submit">➤</button>
            </form>
        </div>
    </div>
    <div class="block-overlay" id="block-overlay" hidden>
        <div class="block-karte">
            <p>Gegner: <span class="gegner-chip" id="block-gegner">??</span></p>
            <button class="btn" id="block-btn" type="button">🚫 Blockieren</button>
            <button class="btn warn" id="melden-btn" type="button">🚩 Melden</button>
            <textarea id="melden-grund" rows="2" placeholder="Warum meldest du die Person? (optional)"></textarea>
            <button class="btn ghost" id="block-cancel" type="button">Abbrechen</button>
        </div>
    </div>
</div>

<script>window.MFR_UID=<?= (int)$u['id'] ?>;</script>
<script src="<?= $base ?>playroom.js?v=<?= filemtime(__DIR__ . '/playroom.js') ?>"></script>
<?php include __DIR__ . '/footer.php'; ?>
