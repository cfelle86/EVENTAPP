(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };
    var arena = $('play-arena');
    var state = { spielId: 0, spiel: '', seed: 0, bot: false, gegnerLabel: '??', gegnerUserId: 0, chatId: 0, fragen: [], idx: 0, punkteIch: 0, punkteGegner: 0, running: false };

    function api(action, data) {
        return fetch('api_playroom.php?action=' + action, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data || {})
        }).then(function (r) { return r.json(); });
    }

    /* ---------------- Matchmaking-Animation ---------------- */
    var mmIcons = ['🧠', '🎧', '🥁', '🍺', '🎈'];
    function mmStart(ausgewaehlt) {
        arena.hidden = false;
        $('mm-box').hidden = false;
        $('mm-text').textContent = 'Warte kurz, bis dein Gegner den Raum betritt …';
        var ring = $('mm-ring');
        ring.hidden = false;
        ring.style.animationDuration = '2.4s';
        var dur = 2.4;
        var t = setInterval(function () {
            dur = Math.max(0.12, dur * 0.82);
            ring.style.animationDuration = dur + 's';
        }, 420);
        setTimeout(function () {
            clearInterval(t);
            ring.hidden = true;
            var cloud = $('mm-cloud');
            cloud.hidden = false;
            setTimeout(function () {
                cloud.hidden = true;
                var rev = $('mm-reveal');
                rev.hidden = false;
                rev.textContent = mmIcons[ausgewaehlt] || '🎮';
                setTimeout(function () { rev.hidden = true; mmText('Gegner gefunden! Los geht es …', 900); }, 1400);
            }, 700);
        }, 2600);
    }
    function mmText(t, ms) {
        var el = $('mm-text');
        el.textContent = t;
        if (ms) setTimeout(function () { el.textContent = ''; }, ms);
    }
    function mmStop() {
        $('mm-box').hidden = true;
        $('mm-cloud').hidden = true;
        $('mm-reveal').hidden = true;
    }

    function zeigeAngenommen(cb) {
        arena.hidden = false;
        $('mm-box').hidden = false;
        $('mm-ring').hidden = true;
        $('mm-cloud').hidden = true;
        $('mm-reveal').hidden = true;
        $('mm-text').textContent = (state.gegnerLabel || 'Gegner') + ' hat die Herausforderung angenommen!';
        setTimeout(function () { mmStop(); cb(); }, 1900);
    }

    /* ---------------- Score-Bar ---------------- */
    function scoreUpdate() {
        $('score-ich').textContent = state.punkteIch;
        $('score-gegner').textContent = state.punkteGegner;
        $('gegner-chip').textContent = state.gegnerLabel;
        $('score-bar').hidden = false;
    }

    /* ---------------- Spielstart / Poll ---------------- */
    var spielAuswahl = null;
    document.querySelectorAll('.play-tile').forEach(function (btn) {
        btn.addEventListener('click', function () {
            spielAuswahl = btn.getAttribute('data-spiel');
            api('start', { spiel: spielAuswahl }).then(function (r) {
                if (r.error) { alert(r.error); return; }
                state.spielId = r.spiel_id;
                state.spiel = spielAuswahl;
                poll(true);
            });
        });
    });

    var pollTimer = null;
    function poll(first) {
        api('poll', { spiel_id: state.spielId }).then(function (r) {
            if (r.error) { mmStop(); return; }
            if (r.status === 'wartet') {
                if (first) mmStart(0);
                pollTimer = setTimeout(function () { poll(false); }, 2000);
                return;
            }
            if (r.status === 'laeuft' && !r.opp_bekannt) {
                pollTimer = setTimeout(function () { poll(false); }, 1500);
                return;
            }
            if ((r.status === 'laeuft' || r.status === 'fertig') && !state.running) {
                state.seed = r.seed;
                state.bot = r.bot;
                state.gegnerLabel = (r.gegner && r.gegner.label) || '??';
                state.punkteIch = (r.ich && r.ich.punkte) || 0;
                state.punkteGegner = (r.gegner && r.gegner.punkte) || 0;
                state.chatId = r.chat_id || 0;
                state.mmIcon = { quiz: 0, beatdrop: 1, whack: 2, flip: 3, ballon: 4 }[state.spiel] || 0;
                state.gegnerUserId = r.gegner_id || 0;
                state.running = true;
                scoreUpdate();
                if (r.status === 'fertig') { mmStop(); zeigeErgebnis(r); return; }
                zeigeAngenommen(function () { starteSpiel(); });
                return;
            }
            if (r.status === 'fertig') {
                zeigeErgebnis(r);
                return;
            }
            pollTimer = setTimeout(function () { poll(false); }, 2500);
        }).catch(function () { pollTimer = setTimeout(function () { poll(false); }, 3000); });
    }

    /* ---------------- Games ---------------- */
    function gameArea(html) { $('game-area').innerHTML = html; }
    function fragenVomServer() {
        return api('poll', { spiel_id: state.spielId }).then(function (r) { return r.fragen || []; });
    }

    function starteSpiel() {
        if (state.spiel === 'quiz') { quizStart(); return; }
        if (state.spiel === 'beatdrop') { beatdropStart(); return; }
        if (state.spiel === 'whack') { whackStart(); return; }
        if (state.spiel === 'flip') { flipStart(); return; }
        if (state.spiel === 'ballon') { ballonStart(); return; }
    }

    /* ---- Quizduell ---- */
    function quizStart() {
        fragenVomServer().then(function (fragen) {
            if (!fragen.length) { gameArea('<p class="muted">Keine Fragen vorhanden.</p>'); return; }
            state.fragen = fragen;
            state.idx = 0;
            quizFrage();
        });
    }
    function quizFrage() {
        var sd = state.idx >= 5;
        var f = state.fragen[state.idx];
        if (!f) { quizFertig(); return; }
        gameArea(
            '<div class="quiz-box">' +
            (sd ? '<div class="sd-banner">⚡ Sudden Death – wer zuerst falsch liegt, verliert!</div>' : '') +
            '<p class="quiz-nr">Frage ' + (state.idx + 1) + ' / ' + state.fragen.length + '</p>' +
            '<h3 class="quiz-frage">' + esc(f.frage) + '</h3>' +
            '<div class="quiz-antworten">' +
            ['a', 'b', 'c', 'd'].map(function (k) {
                return '<button class="btn quiz-antw" data-k="' + k + '" type="button">' + k.toUpperCase() + ') ' + esc(f[k]) + '</button>';
            }).join('') +
            '</div></div>'
        );
        var rest = 15;
        var timerEl = document.createElement('div');
        timerEl.className = 'quiz-timer';
        timerEl.textContent = rest + ' s';
        $('game-area').querySelector('.quiz-box').prepend(timerEl);
        var t = setInterval(function () {
            rest--;
            timerEl.textContent = rest + ' s';
            if (rest <= 0) { clearInterval(t); quizAntwort('', t); }
        }, 1000);
        var antworten = $('game-area').querySelectorAll('.quiz-antw');
        antworten.forEach(function (b) {
            b.addEventListener('click', function () { clearInterval(t); quizAntwort(b.getAttribute('data-k'), t); });
        });
        botQuizShow();
    }
    var botPlan = null;
    function botQuizShow() {
        if (!state.bot) return;
        if (!botPlan) {
            var x = state.seed % 2147483647;
            if (x <= 0) x += 2147483646;
            botPlan = [];
            for (var i = 0; i < 15; i++) {
                x = (x * 1103515245 + 12345) % 2147483648;
                botPlan.push((x % 100) < 55 ? 1 : 0);
            }
        }
        var delay = 2000 + (state.seed * (state.idx + 3)) % 5000;
        setTimeout(function () {
            if (!state.running || state.spiel !== 'quiz') return;
            var f = state.fragen[state.idx];
            if (!f) return;
            var richtig = botPlan[state.idx] === 1;
            if (Math.random() < 0.12) richtig = !richtig;
            var k = richtig ? ['a', 'b', 'c', 'd'][(state.seed + state.idx) % 4] : ['a', 'b', 'c', 'd'][(state.seed + state.idx + 1) % 4];
            var el = document.createElement('div');
            el.className = 'bot-antwort';
            el.textContent = state.gegnerLabel + ' hat geantwortet';
            var box = $('game-area').querySelector('.quiz-box');
            if (box) box.appendChild(el);
            setTimeout(function () { if (el.parentNode) el.remove(); }, 2500);
        }, delay);
    }
    function quizAntwort(k, t) {
        var f = state.fragen[state.idx];
        var btns = $('game-area').querySelectorAll('.quiz-antw');
        btns.forEach(function (b) { b.disabled = true; });
        api('antwort', { spiel_id: state.spielId, idx: state.idx, antwort: k }).then(function (r) {
            var ok = r.richtig === true;
            btns.forEach(function (b) {
                var bk = b.getAttribute('data-k');
                if (bk === (r.richtige_antwort || '')) b.classList.add('richtig');
                else if (bk === k && !ok) b.classList.add('falsch');
            });
            if (ok) state.punkteIch++;
            scoreUpdate();
            setTimeout(function () {
                state.idx++;
                quizFrage();
            }, 1600);
        });
    }
    function quizFertig() {
        api('fertig', { spiel_id: state.spielId }).then(function (r) { zeigeErgebnis(r); });
    }

    /* ---- Beat-Drop ---- */
    function beatdropStart() {
        var runde = 0, gesamt = 0;
        gameArea('<div class="beat-box"><p class="muted">Warte auf den Drop … nicht zu früh tippen!</p><div class="beat-flaeche" id="beat-f">…</div><p>Round <span id="beat-r">1</span> / 5 · Total <span id="beat-g">0</span> ms</p></div>');
        function naechste() {
            if (runde >= 5) { beatdropFertig(gesamt); return; }
            var f = $('beat-f');
            f.className = 'beat-flaeche dunkel';
            f.textContent = '…';
            f.onclick = function () {
                gesamt += 2000;
                f.textContent = 'Früher Tipp! +2000 ms';
                $('beat-g').textContent = gesamt;
                setTimeout(weiter, 900);
            };
            var warte = 2000 + Math.floor(Math.random() * 3500);
            setTimeout(function () {
                if (!state.running) return;
                var t0 = Date.now();
                f.className = 'beat-flaeche gruen';
                f.textContent = 'DROP!';
                f.onclick = function () {
                    var ms = Date.now() - t0;
                    gesamt += ms;
                    f.textContent = ms + ' ms';
                    $('beat-g').textContent = gesamt;
                    f.onclick = null;
                    setTimeout(weiter, 900);
                };
                var auto = setTimeout(function () {
                    if (f.onclick) {
                        f.onclick = null;
                        gesamt += 4000;
                        f.textContent = 'verpasst! +4000 ms';
                        $('beat-g').textContent = gesamt;
                        setTimeout(weiter, 900);
                    }
                }, 5000);
            }, warte);
        }
        function weiter() { runde++; $('beat-r').textContent = Math.min(5, runde + 1); naechste(); }
        naechste();
    }
    function beatdropFertig(score) { api('fertig', { spiel_id: state.spielId, score: score }).then(function (r) { zeigeErgebnis(r); }); }

    /* ---- Whack the Beat ---- */
    function whackStart() {
        var hits = 0, zellen = [];
        var html = '<div class="whack-box"><p>Treffer: <strong id="whack-h">0</strong> · Zeit: <strong id="whack-t">30</strong> s</p><div class="whack-grid">';
        for (var i = 0; i < 16; i++) html += '<button class="whack-zelle" data-i="' + i + '" type="button"></button>';
        html += '</div></div>';
        gameArea(html);
        var btns = $('game-area').querySelectorAll('.whack-zelle');
        var aktiv = -1;
        function ziel() {
            if (aktiv >= 0) btns[aktiv].classList.remove('aktiv');
            aktiv = Math.floor(Math.random() * 16);
            btns[aktiv].classList.add('aktiv');
        }
        btns.forEach(function (b, i) {
            b.addEventListener('click', function () {
                if (i === aktiv) {
                    hits++;
                    $('whack-h').textContent = hits;
                    b.classList.add('getroffen');
                    setTimeout(function () { b.classList.remove('getroffen'); }, 150);
                    ziel();
                }
            });
        });
        ziel();
        var rest = 30;
        var t = setInterval(function () {
            rest--;
            $('whack-t').textContent = rest;
            if (rest <= 0) {
                clearInterval(t);
                if (aktiv >= 0) btns[aktiv].classList.remove('aktiv');
                api('fertig', { spiel_id: state.spielId, score: hits }).then(function (r) { zeigeErgebnis(r); });
            }
        }, 1000);
    }

    /* ---- Bierdeckel-Flip ---- */
    function flipStart() {
        var versuch = 0, gesamt = 0;
        gameArea('<div class="flip-box"><p>Stoppe die Anzeige möglichst nahe an der Mitte!</p><div class="flip-bar"><div class="flip-zeiger" id="flip-z"></div><div class="flip-ziel"></div></div><p>Versuch <span id="flip-v">1</span> / 5 · Punkte: <strong id="flip-p">0</strong></p><button class="btn" id="flip-btn" type="button">STOPP</button></div>');
        var pos = 0, dir = 1, lauft = true;
        function loop() {
            if (!lauft) return;
            pos += dir * 2.2;
            if (pos >= 100) { pos = 100; dir = -1; }
            if (pos <= 0) { pos = 0; dir = 1; }
            $('flip-z').style.left = pos + '%';
            requestAnimationFrame(loop);
        }
        requestAnimationFrame(loop);
        $('flip-btn').addEventListener('click', function () {
            lauft = false;
            var dist = Math.abs(pos - 50);
            var punkte = Math.max(0, Math.round(100 - dist * 2));
            gesamt += punkte;
            $('flip-p').textContent = gesamt;
            versuch++;
            if (versuch >= 5) {
                setTimeout(function () { api('fertig', { spiel_id: state.spielId, score: gesamt }).then(function (r) { zeigeErgebnis(r); }); }, 800);
                return;
            }
            $('flip-v').textContent = versuch + 1;
            setTimeout(function () { lauft = true; requestAnimationFrame(loop); }, 700);
        });
    }

    /* ---- Ballon-Duell ---- */
    function ballonStart() {
        var runde = 0, siege = 0;
        gameArea('<div class="ballon-box"><p>Runde <span id="bal-r">1</span> / 5 · Siege: <strong id="bal-s">0</strong></p><div class="ballon-flaeche"><div class="ballon" id="bal-mine">🎈</div><div class="ballon ballon-bot" id="bal-bot">🎈</div></div><button class="btn" id="bal-btn" type="button">PUMP! 🎈</button></div>');
        naechsteRunde();
        function naechsteRunde() {
            var size = 30, botSize = 30;
            var limit = 110 + (state.seed * (runde + 2)) % 70;
            var botLimit = limit + (((state.seed + runde * 7) % 40) - 20);
            var botLaeuft = true;
            var mine = $('bal-mine'), bot = $('bal-bot');
            mine.style.fontSize = size + 'px';
            bot.style.fontSize = botSize + 'px';
            mine.textContent = '🎈';
            bot.textContent = '🎈';
            $('bal-btn').disabled = false;
            var botTimer = setInterval(function () {
                if (!botLaeuft || !state.running) { clearInterval(botTimer); return; }
                botSize += 3 + Math.random() * 4;
                bot.style.fontSize = botSize + 'px';
                if (botSize >= botLimit) {
                    botLaeuft = false;
                    clearInterval(botTimer);
                    bot.textContent = '💥';
                    rundeGewonnen();
                }
            }, 260);
            $('bal-btn').onclick = function () {
                size += 6 + Math.random() * 5;
                mine.style.fontSize = size + 'px';
                if (size >= limit) {
                    clearInterval(botTimer);
                    botLaeuft = false;
                    mine.textContent = '💥';
                    $('bal-btn').disabled = true;
                    rundeVerloren();
                }
            };
        }
        function rundeGewonnen() {
            siege++;
            $('bal-s').textContent = siege;
            $('bal-btn').disabled = true;
            weiter();
        }
        function rundeVerloren() { weiter(); }
        function weiter() {
            runde++;
            if (runde >= 5) {
                setTimeout(function () { api('fertig', { spiel_id: state.spielId, score: siege }).then(function (r) { zeigeErgebnis(r); }); }, 900);
                return;
            }
            $('bal-r').textContent = runde + 1;
            setTimeout(naechsteRunde, 900);
        }
    }

    /* ---------------- Ergebnis + Geldschein ---------------- */
    function zeigeErgebnis(r) {
        state.running = false;
        arena.hidden = false;
        $('game-area').innerHTML = '';
        mmStop();
        var titel = 'Unentschieden';
        var text = r.ergebnis || '';
        var ichGewinn = false;
        if (r.status === 'fertig') {
            ichGewinn = r.gewinner_id !== null && r.gewinner_id === (window.MFR_UID || 0);
            titel = ichGewinn ? '🎉 Sieg!' : ' 😕 Verloren';
            if (ichGewinn && r.ergebnis && r.ergebnis.indexOf('gewinnst') === -1) {
                titel = '🎉 Sieg!';
            }
        }
        $('result-titel').textContent = titel;
        $('result-text').textContent = text;
        $('result-overlay').hidden = false;
        var zoom = $('schein-zoom');
        if (ichGewinn) {
            zoom.hidden = false;
            var wert = 'EUR';
            var m = (r.ergebnis || '').match(/([\d,.]+) EUR/);
            if (m) wert = m[1] + ' EUR';
            $('schein-wert').textContent = wert;
            setTimeout(function () { zoom.classList.add('gross'); }, 60);
        } else {
            zoom.hidden = true;
        }
        state.chatId = r.chat_id || state.chatId || 0;
            state.gegnerUserId = r.gegner_id || state.gegnerUserId || 0;
        $('result-chat-btn').onclick = function () {
            $('result-overlay').hidden = true;
            if (state.chatId) chatOeffnen();
            else arena.hidden = true;
        };
    }

    /* ---------------- Chat ---------------- */
    var chatTimer = null, chatOffen = false, typingMuster = 0;
    function chatOeffnen() {
        chatOffen = true;
        arena.hidden = false;
        $('chat-overlay').hidden = false;
        chatPoll();
        if (chatTimer) clearInterval(chatTimer);
        chatTimer = setInterval(chatPoll, 2500);
    }
    function chatPoll() {
        if (!chatOffen || !state.chatId) return;
        api('chat', { chat_id: state.chatId }).then(function (r) {
            if (r.error) { chatStop(); return; }
            state.gegnerUserId = r.gegner_id || state.gegnerUserId || 0;
            renderChat(r);
        });
    }
    function renderChat(r) {
        $('chat-gegner').textContent = r.gegner_label || '??';
        var box = $('chat-msgs');
        var last = box.getAttribute('data-last') || '';
        var sig = r.nachrichten.map(function (m) { return m.id; }).join(',') + '|' + r.status + '|' + (r.typing ? '1' : '0');
        if (sig !== last) {
            var html = r.nachrichten.map(function (m) {
                var klasse = m.typ === 'system' ? 'sys' : (m.typ === 'nachfrage' ? 'nachfrage' : (m.ich ? 'ich' : 'opp'));
                var abs = m.typ === 'system' ? '' : (m.ich ? 'Du' : (r.gegner_label || '??'));
                return '<div class="chat-msg ' + klasse + '">' + (abs ? '<span class="von">' + esc(abs) + '</span>' : '') + esc(m.text) + '<span class="zeit">' + m.zeit + '</span></div>';
            });
            if (r.typing && r.status !== 'geschlossen') {
                html.push('<div class="chat-msg opp typing-bubble"><span class="von">' + esc(r.gegner_label || '??') + '</span>Schreibt<span class="dots"><i>.</i><i>.</i><i>.</i></span></div>');
            }
            box.innerHTML = html.join('');
            box.scrollTop = box.scrollHeight;
            box.setAttribute('data-last', sig);
        }
        var cd = $('chat-countdown');
        if (r.countdown !== undefined && r.countdown !== null) {
            cd.hidden = false;
            cd.textContent = '⏳ Chat schließt in ' + r.countdown + ' s – schreib etwas, um zu bleiben!';
        } else {
            cd.hidden = true;
        }
        if (r.status === 'geschlossen') {
            $('chat-input').disabled = true;
            $('chat-form').querySelector('button').disabled = true;
        }
    }
    function chatStop() {
        chatOffen = false;
        if (chatTimer) clearInterval(chatTimer);
        chatTimer = null;
    }
    $('chat-close-btn').addEventListener('click', function () {
        $('chat-overlay').hidden = true;
        chatStop();
        arena.hidden = true;
        window.location.reload();
    });
    $('chat-form').addEventListener('submit', function (e) {
        e.preventDefault();
        var inp = $('chat-input');
        var text = inp.value.trim();
        if (!text) return;
        inp.value = '';
        api('chat_send', { chat_id: state.chatId, text: text }).then(chatPoll);
    });
    $('chat-input').addEventListener('input', function () {
        if (!state.chatId) return;
        api('chat_typing', { chat_id: state.chatId });
    });

    /* ---------------- Blockieren / Melden ---------------- */
    $('chat-actions-btn').addEventListener('click', function () {
        $('block-overlay').hidden = false;
        $('block-gegner').textContent = $('chat-gegner').textContent;
    });
    $('block-cancel').addEventListener('click', function () { $('block-overlay').hidden = true; });
    $('block-btn').addEventListener('click', function () {
        api('blockieren', { user_id: state.gegnerUserId }).then(function () {
            $('block-overlay').hidden = true;
            $('block-btn').textContent = '✅ Blockiert';
            setTimeout(function () { $('block-btn').textContent = '🚫 Blockieren'; }, 1500);
        });
    });
    $('melden-btn').addEventListener('click', function () {
        api('melden', { chat_id: state.chatId, user_id: state.gegnerUserId, grund: $('melden-grund').value }).then(function () {
            $('block-overlay').hidden = true;
            $('melden-grund').value = '';
            alert('Danke! Die Meldung wurde an das Team weitergeleitet.');
        });
    });
    document.querySelectorAll('.entblock-btn').forEach(function (b) {
        b.addEventListener('click', function () {
            api('entblocken', { user_id: parseInt(b.getAttribute('data-user'), 10) }).then(function () { window.location.reload(); });
        });
    });

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
})();
