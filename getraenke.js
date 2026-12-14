(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };
    var korb = {};
    var trinkgeldP = 0;

    function fmt(v) { return v.toFixed(2).replace('.', ',') + ' €'; }
    function summe() {
        var s = 0, anzahl = 0;
        for (var id in korb) {
            if (!korb[id]) continue;
            var g = getraenk(id);
            s += g.preis * korb[id];
            anzahl += korb[id];
        }
        return { summe: s, anzahl: anzahl };
    }
    function getraenk(id) {
        for (var i = 0; i < window.MFR_GETRAENKE.length; i++) {
            if (window.MFR_GETRAENKE[i].id === parseInt(id, 10)) return window.MFR_GETRAENKE[i];
        }
        return null;
    }
    function leiste() {
        var s = summe();
        var le = $('wk-leiste');
        le.hidden = s.anzahl === 0;
        $('wk-text').textContent = s.anzahl + ' Getränke · ' + fmt(s.summe);
    }
    function anzUpdate(id) {
        var el = document.querySelector('.g-anzahl[data-anz="' + id + '"]');
        if (el) el.textContent = korb[id] || 0;
    }
    document.querySelectorAll('.g-plus').forEach(function (b) {
        b.addEventListener('click', function () {
            var id = b.getAttribute('data-id');
            korb[id] = (korb[id] || 0) + 1;
            anzUpdate(id);
            leiste();
        });
    });
    document.querySelectorAll('.g-minus').forEach(function (b) {
        b.addEventListener('click', function () {
            var id = b.getAttribute('data-id');
            if (korb[id]) korb[id]--;
            anzUpdate(id);
            leiste();
        });
    });

    $('wk-btn').addEventListener('click', function () {
        var s = summe();
        if (!s.anzahl) return;
        $('tip-summe').textContent = 'Warenwert: ' + fmt(s.summe) + ' · Trinkgeld 2% = ' + fmt(s.summe * 0.02) + ' · 3% = ' + fmt(s.summe * 0.03) + ' · 5% = ' + fmt(s.summe * 0.05) + ' · 7% = ' + fmt(s.summe * 0.07);
        $('tip-overlay').hidden = false;
    });
    document.querySelectorAll('.tip-btn').forEach(function (b) {
        b.addEventListener('click', function () {
            trinkgeldP = parseFloat(b.getAttribute('data-p'));
            $('tip-overlay').hidden = true;
            var s = summe();
            $('pay-summe').textContent = 'Summe: ' + fmt(s.summe) + (trinkgeldP ? ' + ' + trinkgeldP + '% Trinkgeld = ' + fmt(s.summe * (1 + trinkgeldP / 100)) : '') + ' · Dein Guthaben: ' + fmt(window.MFR_GUTHABEN);
            $('pay-overlay').hidden = false;
        });
    });
    $('pay-cancel').addEventListener('click', function () { $('pay-overlay').hidden = true; });

    function senden(zahlungsart) {
        var pos = [];
        for (var id in korb) {
            if (korb[id] > 0) pos.push({ id: parseInt(id, 10), menge: korb[id] });
        }
        if (!pos.length) return;
        fetch('api_bestellung.php?action=bestellung', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ positionen: pos, zahlungsart: zahlungsart, trinkgeld_prozent: trinkgeldP })
        }).then(function (r) { return r.json(); }).then(function (r) {
            if (r.error) { alert(r.error); return; }
            $('pay-overlay').hidden = true;
            korb = {};
            document.querySelectorAll('.g-anzahl').forEach(function (el) { el.textContent = '0'; });
            leiste();
            $('qr-titel').textContent = zahlungsart === 'guthaben' ? '✅ Bezahlt: ' + r.summe_text : 'Bestellung: ' + r.summe_text;
            $('qr-info').textContent = zahlungsart === 'guthaben'
                ? 'Zahlung wurde direkt vom Guthaben abgezogen. An den Scanner halten – Getränke abholen!'
                : 'Nur Bestell-Info: an der Kasse scannen und dort mit EC-Karte zahlen.';
            $('qr-code-text').textContent = r.code;
            $('qr-overlay').hidden = false;
            var el = document.getElementById('bestell-qr');
            el.innerHTML = '';
            if (window.QRCode) {
                new QRCode(el, { text: r.code, width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M });
            } else {
                el.textContent = r.code;
            }
        });
    }
    $('pay-guthaben').addEventListener('click', function () { senden('guthaben'); });
    $('pay-ec').addEventListener('click', function () { senden('ec'); });
    $('qr-close').addEventListener('click', function () {
        $('qr-overlay').hidden = true;
        window.location.reload();
    });
})();
