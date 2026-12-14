(function () {
    var textFeld = document.getElementById('herz-text');
    var zaehler = document.getElementById('zeichen-count');
    var preisAnzeige = document.getElementById('herz-preis');
    var absenden = document.getElementById('herz-absenden');
    var vorschlagBtn = document.getElementById('herz-vorschlag');

    function zaehle() {
        if (zaehler && textFeld) zaehler.textContent = String(textFeld.value.length);
    }
    if (textFeld) {
        textFeld.addEventListener('input', zaehle);
        zaehle();
    }

    if (vorschlagBtn) {
        vorschlagBtn.onclick = function () {
            vorschlagBtn.disabled = true;
            fetch('api_herz.php?action=vorschlag', { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    vorschlagBtn.disabled = false;
                    if (j && j.text && textFeld) {
                        textFeld.value = textFeld.value ? textFeld.value + ' ' + j.text : j.text;
                        textFeld.dispatchEvent(new Event('input'));
                        textFeld.focus();
                    } else {
                        vorschlagBtn.textContent = 'Alle Vorschläge verbraucht 😅';
                    }
                })
                .catch(function () { vorschlagBtn.disabled = false; });
        };
    }

    function preisAktualisieren() {
        if (!preisAnzeige) return;
        fetch('api_herz.php?action=preis', { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || typeof j.preis === 'undefined') return;
                preisAnzeige.textContent = j.preis_text;
                if (absenden) absenden.textContent = '💌 Verbindlich für ' + j.preis_text + ' senden';
                var pb = document.getElementById('preis-bestaetigt');
                if (pb) pb.value = j.preis;
            })
            .catch(function () {});
    }
    setInterval(preisAktualisieren, 5000);
})();
