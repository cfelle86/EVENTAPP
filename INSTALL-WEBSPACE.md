# 🚀 Installation auf eigenem Webspace

## Voraussetzungen

- Webspace mit **PHP 8.0 oder neuer** (fast every moderner Host: IONOS, Strato, All-Inkl, Hetzner, …)
- Optional eine **MySQL-Datenbank** (bei deinem Hoster im Panel anlegbar)
- FTP-Zugang oder Dateimanager im Hosting-Panel

## Schritt 1: Dateien hochladen

1. `EVENTAPP.zip` herunterladen und entpacken.
2. Den kompletten Ordner `mitfahr-radar` per FTP (z. B. FileZilla) oder Dateimanager hochladen.
3. Erreichbar ist die App danach unter `https://deine-domain.de/mitfahr-radar/`.

Tipp: Willst du die App direkt unter der Hauptdomain (`https://deine-domain.de`), lade den **Inhalt** von `mitfahr-radar` in das Stammverzeichnis (`htdocs`, `public_html` oder `httpdocs` – je nach Hoster).

## Schritt 2: Datenbank wählen – Variante A (empfohlen): MySQL

1. Im Hosting-Panel eine MySQL-Datenbank + Benutzer anlegen (Hoster zeigt dir Host, DB-Name, Benutzer, Passwort – meist `localhost` als Host, oft ein Präfix wie `db1234567`).
2. `config.php` im App-Ordner bearbeiten:

```php
const DB_DRIVER = 'mysql';
const DB_MYSQL_HOST = 'localhost';        // aus dem Hosting-Panel
const DB_MYSQL_NAME = 'dein_db_name';
const DB_MYSQL_USER = 'dein_db_benutzer';
const DB_MYSQL_PASS = 'dein_db_passwort';
```

Die Tabellen werden beim ersten Seitenaufruf automatisch erzeugt (oder importiere vorher `schema.sql` über phpMyAdmin – optional).

## Schritt 2 – Variante B (schnellste): SQLite ohne Datenbank-Setup

Nichts tun. `config.php` bleibt auf `DB_DRIVER = 'sqlite'`. Die Datenbankdatei wird automatisch in `data/` angelegt. Stelle sicher, dass der Ordner `data/` vom Webserver beschreibbar ist (bei Problemen: im FTP-Programm Ordner `data` anlegen und Rechte auf **755** oder **775** setzen).

## Schritt 3: Für den Live-Betrieb absichern (WICHTIG!)

1. **`config.php`:** `const DEMO_MODE = true;` auf `false` setzen – sonst kann jeder Besucher ohne Passwort in die Testkonten wechseln!
2. **Admin-Passwort ändern:** Einmal mit Demo-Zugang einloggen oder direkt in der Datenbank: beim Nutzer `admin` den Wert `passwort_hash` neu setzen. Einfachster Weg: kurz DEMO-Login nutzen, auf der Login-Seite … – oder du löschst den Admin-Nutzer in der Gästekartei und legst ihn über „Neues Testkonto" neu an, loggst dich ein und setzt über die DB ein neues Passwort. (Ein Passwort-Ändern-Formular für Nutzer kommt im nächsten Schritt.)
3. **Testnutzer löschen oder behalten:** Die 6 Demo-Konten (Passwort jeweils `test123`) kannst du in der Gästekartei löschen, bevor echte Gäste sich registrieren.

## Schritt 4: Schutz-Dateien prüfen

- `data/.htaccess` blockiert fremde Zugriffe auf die Datenbankdatei (nur relevant bei SQLite; Apache-hosting üblich).

## Schritt 5: Testen

1. `https://deine-domain.de/mitfahr-radar/` aufrufen → Hauptseite erscheint, DB wird angelegt.
2. Als Admin einloggen → Admin-Backend → **Event-Location** auf der Karte setzen.
3. Events anlegen, Testkonten anlegen, fertig.

## Bekannte Hoster-Hinweise

- **PHP-Version:** Im Hosting-Panel mindestens PHP 8.0 einstellen.
- **HTTPS:** Fast alle Hoster bieten kostenloses Let's Encrypt – aktivieren, wichtig für spätere Zahlungen und Passwörter.
- **Schreibrechte:** Falls Fehler wie „Unable to open database" auftauchen, fehlen Schreibrechte für `data/`.
- **Eigene Domain + Unterverzeichnis:** Subdomain `app.deine-domain.de` auf den Ordner zeigen lassen ist am saubersten.

## Noch offen (Roadmap)

- Passwort-Ändern-Funktion, echte seven.io-SMS-Verifizierung, PayPal/Stripe-Live-Zahlungen, Web-Push – siehe README.
