# 🎉 Mitfahr-Radar – Event-App (Grundgerüst v0.1)

Event-App für Besucher: Hauptseite mit Events, Login, Guthaben-System mit QR-Zahlung an der Theke, Mitfahr-Radar mit Karten-Corridors, Geboten und Escrow-Fahrtenlogik. PHP 8, SQL-Datenbank, kein Framework.

## Installation (XAMPP)

1. Diesen Ordner nach `C:\xampp\htdocs\mitfahr-radar` kopieren.
2. XAMPP starten (Apache).
3. `http://localhost/mitfahr-radar` öffnen – die SQLite-Datenbank wird automatisch in `data/` angelegt und mit Demo-Daten befüllt.

### Auf MySQL umstellen (optional)

In `config.php`:
```php
const DB_DRIVER = 'mysql';
const DB_MYSQL_NAME = 'mitfahr_radar';   // Datenbank in phpMyAdmin anlegen
```
Alternativ `schema.sql` manuell importieren. Die Tabellen werden aber auch automatisch erzeugt.

## Demo-Zugänge

**Testnutzer (Direktwechsel ohne Passwort auf der Login-Seite):**

| Benutzername | Person | Alter | Ort | Guthaben |
|---|---|---|---|---|
| Lena021105 | Lena (W) | ~21 | Dortmund | 45 € |
| Mia150704 | Mia (W) | ~21 | Witten | 30 € |
| Sophie300603 | Sophie (W) | ~22 | Castrop-Rauxel | 25 € |
| Max150307 | Max (M) | ~19 | Schwerte | 50 € |
| Jonas270602 | Jonas (M) | ~23 | Dortmund | 40 € |
| Tim090501 | Tim (M) | ~25 | Herdecke | 35 € |

(Echtes Passwort aller Testnutzer: `test123` – wird erst relevant, wenn `DEMO_MODE = false`.)

**Admin:** auf der Login-Seite den Admin-Knopf nutzen (oder Benutzername `admin`, Passwort `Admin123!`).

## Was drin ist

- **Hauptseite:** Event-Infos, Benachrichtigungen (Radar-Treffer), Login oben rechts, Button-Leiste unten.
- **Registrierung:** alle Pflichtfelder (Name, Geburtsdatum, PLZ, Ort, Straße, Hausnr., Handy, Geschlecht, Zahlungsart), automatischer Benutzername `VornameTTMMJJ`, Passwort frei wählbar, Wohnort per Klick auf Mini-Karte. SMS-Verifizierung (seven.io) ist vorbereitet (Feld `sms_verifiziert`), aber noch nicht aktiv.
- **Guthaben:** aufladen (Demo), Zahlungsart wechseln (PayPal/Stripe/Überweisung), Transaktionshistorie. Guthaben ist nicht auszahlbar.
- **QR-Bezahlung:** Nutzer-QR (`MFR-PAY:...`) wird im Admin unter *QR scannen* eingelesen (USB-Scanner oder Tippen) und vom Guthaben abgebucht.
- **Mitfahr-Radar:** Leaflet-Karte um deine Event-Location.
  - *Fahrt anbieten:* Richtung (hin/zurück/kombiniert), Zeiten flexibel oder Zeitraum, Streifenbreite per Slider 2–10 km. Der gelbe Streifen (Luftlinie Wohnort→Location, ohne Rand) wird gespeichert und jedem Nutzer angezeigt.
  - *Mitfahr-Gesuch:* Abholpunkt auf Karte, Personen, Betrag. Anzeige anonymisiert als **M20 / W24 / D22** (nur Geschlecht + aktuelles Alter).
  - **Matching:** liegt ein Abholpunkt im gelben Streifen, gibt es eine Benachrichtigung auf der Hauptseite (Polling alle 20 s; echte Web-Push-Benachrichtigungen folgen).
  - **Gebote:** Buttons 2–15 €, jederzeit erhöhbar, Fahrer sieht alle Gebote und nimmt eines an → Betrag wird vom Guthaben des Mitfahrers **reserviert** (Escrow).
- **Fahrten-Scans (Escrow-Prinzip):**
  - Scan 1 (Einstieg): Fahrer scannt Fahrten-QR des Mitfahrers; GPS wird protokolliert und bei >300 m Abstand zum Abholort markiert.
  - Scan 2 (Ankunft): Fahrer-Guthaben wird gutgeschrieben (auch per Admin-Scan an der Location möglich).
  - Kein Scan = Fahrer/Mitfahrer nicht erschienen → No-Show-Buttons: Mitfahrer bekommt voll zurück + ggf. 5 € Ausgleichsgebühr vom Fahrer; umgekehrt erhält der Fahrer 5 €, der Rest wird erstattet. Alle Scans/Zeiten/Positionen landen im Transaktionslog – du kannst im Backend als Schiedsrichter manuell korrigieren.

## Admin-Backend (`/admin`)

- **Gästekartei:** jeder Nutzer komplett in einer Zeile editierbar (inkl. Guthaben, Koordinaten), löschen, neue Testkonten mit Auto-Benutzername.
- **Event-Location:** Standort per Klick auf der Karte setzen (Referenzpunkt für Radar + 15-km-Umkreis).
- **Events:** anlegen/löschen.
- **QR scannen:** Theken-Kasse.
- **Transaktionen:** komplette Kontobewegungen.

## Noch offen (Roadmap)

1. SMS-Verifizierung über seven.io (Handynummer-Feld + Spalte vorhanden).
2. Echte Zahlungen: PayPal/Stripe-Integration, Überweisungs-Freigabe im Backend.
3. Web-Push-Benachrichtigungen (statt Polling), PWA für Handy.
4. Kamera-QR-Scan im Browser (z. B. html5-qrcode) statt Code-Eingabe.
5. Zeitfenster-Logik: No-Show-Meldung erst ab 30 Min nach Abholzeitfenster automatisieren.
6. CSRF-Tokens & Rate-Limiting (Prototyp-Status).
7. DSGVO: Datenschutzerklärung, Einwilligung Registrierung, Alterscheck.
