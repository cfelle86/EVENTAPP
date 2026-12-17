<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    if (DB_DRIVER === 'mysql') {
        $pdo = new PDO(
            'mysql:host=' . DB_MYSQL_HOST . ';dbname=' . DB_MYSQL_NAME . ';charset=utf8mb4',
            DB_MYSQL_USER,
            DB_MYSQL_PASS,
            $options
        );
    } else {
        $dir = dirname(DB_SQLITE_PATH);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, $options);
    }

    create_schema($pdo);
    ensure_columns($pdo);
    seed_if_empty($pdo);
    return $pdo;
}

function ensure_columns(PDO $pdo): void
{
    $spalten = [
        ['users', 'sperre_bis', DB_DRIVER === 'mysql' ? 'DATETIME DEFAULT NULL' : "TEXT DEFAULT NULL"],
        ['users', 'sperre_grund', DB_DRIVER === 'mysql' ? "VARCHAR(255) DEFAULT NULL" : "TEXT DEFAULT NULL"],
        ['ride_requests', 'gruppen', DB_DRIVER === 'mysql' ? 'TEXT DEFAULT NULL' : 'TEXT DEFAULT NULL'],
        ['ticket_typen', 'ziel_geschlecht', DB_DRIVER === 'mysql' ? "VARCHAR(4) NOT NULL DEFAULT 'alle'" : "TEXT NOT NULL DEFAULT 'alle'"],
        ['ticket_typen', 'ziel_alter_min', DB_DRIVER === 'mysql' ? 'INT NOT NULL DEFAULT 14' : 'INTEGER NOT NULL DEFAULT 14'],
        ['ticket_typen', 'ziel_alter_max', DB_DRIVER === 'mysql' ? 'INT NOT NULL DEFAULT 99' : 'INTEGER NOT NULL DEFAULT 99'],
        ['tickets', 'checkin_am', DB_DRIVER === 'mysql' ? 'DATETIME DEFAULT NULL' : 'TEXT DEFAULT NULL'],
        ['aktionen', 'ausspiel_prozent', DB_DRIVER === 'mysql' ? 'INT NOT NULL DEFAULT 100' : 'INTEGER NOT NULL DEFAULT 100'],
        ['aktionen', 'wiederholungen', DB_DRIVER === 'mysql' ? 'INT NOT NULL DEFAULT 20' : 'INTEGER NOT NULL DEFAULT 20'],
        ['users', 'taxi_5050', DB_DRIVER === 'mysql' ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0'],
        ['users', 'gold_bis', DB_DRIVER === 'mysql' ? 'DATETIME DEFAULT NULL' : 'TEXT DEFAULT NULL'],
        ['users', 'invite_code', DB_DRIVER === 'mysql' ? 'VARCHAR(64) DEFAULT NULL' : 'TEXT DEFAULT NULL'],
        ['users', 'eingeladen_von', DB_DRIVER === 'mysql' ? 'INT DEFAULT NULL' : 'INTEGER DEFAULT NULL'],
        ['users', 'herz_nummer', DB_DRIVER === 'mysql' ? 'INT DEFAULT NULL' : 'INTEGER DEFAULT NULL'],
        ['gewinne', 'titel', DB_DRIVER === 'mysql' ? "VARCHAR(160) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''"],
        ['boerse_drinks', 'raster', DB_DRIVER === 'mysql' ? 'DOUBLE NOT NULL DEFAULT 0.5' : 'REAL NOT NULL DEFAULT 0.5'],
        ['boerse_drinks', 'anim_kurs', DB_DRIVER === 'mysql' ? 'DOUBLE DEFAULT NULL' : 'REAL DEFAULT NULL'],
        ['boerse_kurse', 'anim', DB_DRIVER === 'mysql' ? 'DOUBLE DEFAULT NULL' : 'REAL DEFAULT NULL'],
        ['boerse_drinks', 'crash_start', DB_DRIVER === 'mysql' ? 'INT DEFAULT NULL' : 'INTEGER DEFAULT NULL'],
        ['boerse_drinks', 'crash_start_kurs', DB_DRIVER === 'mysql' ? 'DOUBLE DEFAULT NULL' : 'REAL DEFAULT NULL'],
        ['boerse_drinks', 'crash_ziel', DB_DRIVER === 'mysql' ? 'DOUBLE DEFAULT NULL' : 'REAL DEFAULT NULL'],
        ['boerse_drinks', 'crash_ts', DB_DRIVER === 'mysql' ? 'INT DEFAULT NULL' : 'INTEGER DEFAULT NULL'],
        ['boerse_drinks', 'session_tief', DB_DRIVER === 'mysql' ? 'DOUBLE DEFAULT NULL' : 'REAL DEFAULT NULL'],
        ['boerse_drinks', 'erholung_ts', DB_DRIVER === 'mysql' ? 'INT DEFAULT NULL' : 'INTEGER DEFAULT NULL'],
    ];
    foreach ($spalten as [$tabelle, $spalte, $ddl]) {
        if (DB_DRIVER === 'mysql') {
            $st = $pdo->prepare("SHOW COLUMNS FROM `$tabelle` LIKE ?");
            $st->execute([$spalte]);
            if (!$st->fetch()) {
                try {
                    $pdo->exec("ALTER TABLE `$tabelle` ADD COLUMN `$spalte` $ddl");
                } catch (Throwable $e) {
                }
            }
        } else {
            try {
                $pdo->exec("ALTER TABLE $tabelle DROP COLUMN \"TEXT\"");
            } catch (Throwable $e) {
            }
            $st = $pdo->query("PRAGMA table_info($tabelle)");
            $vorhanden = false;
            foreach ($st->fetchAll() as $row) {
                if (strcasecmp((string)$row['name'], $spalte) === 0) { $vorhanden = true; break; }
            }
            if (!$vorhanden) {
                try {
                    $pdo->exec("ALTER TABLE $tabelle ADD COLUMN $spalte $ddl");
                } catch (Throwable $e) {
                }
            }
        }
    }
}

function create_schema(PDO $pdo): void
{
    if (DB_DRIVER === 'mysql') {
        $tables = mysql_schema();
    } else {
        $tables = sqlite_schema();
    }
    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }
    ensure_column($pdo, 'ride_requests', 'gruppen', 'TEXT');
}

function ensure_column(PDO $pdo, string $table, string $column, string $definition): void
{
    if (DB_DRIVER === 'mysql') {
        try {
            $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        } catch (PDOException $e) {
        }
    } else {
        $cols = $pdo->query("PRAGMA table_info($table)")->fetchAll();
        foreach ($cols as $c) {
            if ($c['name'] === $column) {
                return;
            }
        }
        $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
    }
}

function sqlite_schema(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            vorname TEXT NOT NULL,
            nachname TEXT NOT NULL,
            geburtsdatum TEXT NOT NULL,
            plz TEXT NOT NULL DEFAULT '',
            ort TEXT NOT NULL DEFAULT '',
            strasse TEXT NOT NULL DEFAULT '',
            hausnummer TEXT NOT NULL DEFAULT '',
            handynummer TEXT NOT NULL DEFAULT '',
            geschlecht TEXT NOT NULL DEFAULT 'D',
            zahlungsart TEXT NOT NULL DEFAULT 'paypal',
            guthaben REAL NOT NULL DEFAULT 0,
            passwort_hash TEXT DEFAULT NULL,
            is_admin INTEGER NOT NULL DEFAULT 0,
            is_test INTEGER NOT NULL DEFAULT 0,
            sms_verifiziert INTEGER NOT NULL DEFAULT 0,
            lat REAL DEFAULT NULL,
            lng REAL DEFAULT NULL,
            qr_token TEXT NOT NULL UNIQUE,
            sperre_bis TEXT DEFAULT NULL,
            sperre_grund TEXT DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS settings (
            skey TEXT PRIMARY KEY,
            svalue TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            titel TEXT NOT NULL,
            datum TEXT NOT NULL,
            beschreibung TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS ride_offers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            richtung TEXT NOT NULL DEFAULT 'hin_zurueck',
            hin_flexibel INTEGER NOT NULL DEFAULT 0,
            hin_von TEXT DEFAULT NULL,
            hin_bis TEXT DEFAULT NULL,
            zurueck_flexibel INTEGER NOT NULL DEFAULT 0,
            zurueck_von TEXT DEFAULT NULL,
            zurueck_bis TEXT DEFAULT NULL,
            breite_km REAL NOT NULL DEFAULT 2,
            lat REAL NOT NULL,
            lng REAL NOT NULL,
            aktiv INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS ride_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            personenzahl INTEGER NOT NULL DEFAULT 1,
            gebot REAL NOT NULL DEFAULT 0,
            gruppen TEXT DEFAULT NULL,
            lat REAL NOT NULL,
            lng REAL NOT NULL,
            status TEXT NOT NULL DEFAULT 'offen',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS bids (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            offer_id INTEGER NOT NULL,
            bidder_id INTEGER NOT NULL,
            betrag REAL NOT NULL,
            status TEXT NOT NULL DEFAULT 'offen',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS rides (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            offer_id INTEGER DEFAULT NULL,
            request_id INTEGER DEFAULT NULL,
            fahrer_id INTEGER NOT NULL,
            mitfahrer_id INTEGER NOT NULL,
            betrag REAL NOT NULL DEFAULT 0,
            pickup_lat REAL DEFAULT NULL,
            pickup_lng REAL DEFAULT NULL,
            status TEXT NOT NULL DEFAULT 'reserviert',
            qr_token TEXT NOT NULL UNIQUE,
            scan1_zeit TEXT DEFAULT NULL,
            scan1_lat REAL DEFAULT NULL,
            scan1_lng REAL DEFAULT NULL,
            scan1_warnung INTEGER NOT NULL DEFAULT 0,
            scan2_zeit TEXT DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            typ TEXT NOT NULL DEFAULT 'info',
            text TEXT NOT NULL,
            link TEXT DEFAULT NULL,
            gelesen INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS transactions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            typ TEXT NOT NULL,
            betrag REAL NOT NULL,
            info TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS aktionen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            titel TEXT NOT NULL,
            typ TEXT NOT NULL DEFAULT 'quiz',
            beschreibung TEXT NOT NULL DEFAULT '',
            ziel_geschlecht TEXT NOT NULL DEFAULT 'alle',
            ziel_alter_min INTEGER NOT NULL DEFAULT 18,
            ziel_alter_max INTEGER NOT NULL DEFAULT 99,
            preis REAL NOT NULL DEFAULT 5,
            freikarte_quote INTEGER NOT NULL DEFAULT 30,
            fragen_anzahl INTEGER NOT NULL DEFAULT 5,
            versuche INTEGER NOT NULL DEFAULT 1,
            thema TEXT NOT NULL DEFAULT 'gemischt',
            schwierigkeit TEXT NOT NULL DEFAULT 'mittel',
            limit_pro_tag INTEGER NOT NULL DEFAULT 1,
            ausspiel_von TEXT DEFAULT NULL,
            ausspiel_bis TEXT DEFAULT NULL,
            einloesbar_bis TEXT DEFAULT NULL,
            gueltig_minuten INTEGER DEFAULT NULL,
            event_id INTEGER DEFAULT NULL,
            aktiv INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS quiz_fragen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            aktion_id INTEGER DEFAULT NULL,
            thema TEXT NOT NULL DEFAULT 'gemischt',
            schwierigkeit TEXT NOT NULL DEFAULT 'mittel',
            frage TEXT NOT NULL,
            antwort_a TEXT NOT NULL,
            antwort_b TEXT NOT NULL,
            antwort_c TEXT NOT NULL,
            antwort_d TEXT NOT NULL,
            richtig TEXT NOT NULL DEFAULT 'a',
            aktiv INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS spiel_teilnahmen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            aktion_id INTEGER NOT NULL,
            status TEXT NOT NULL DEFAULT 'offen',
            fort INTEGER NOT NULL DEFAULT 0,
            versuche_genutzt INTEGER NOT NULL DEFAULT 0,
            gewinn_art TEXT DEFAULT NULL,
            gewinn_betrag REAL NOT NULL DEFAULT 0,
            started_at TEXT NOT NULL DEFAULT (datetime('now')),
            ended_at TEXT DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS gewinne (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            aktion_id INTEGER NOT NULL,
            teilnahme_id INTEGER DEFAULT NULL,
            titel TEXT NOT NULL DEFAULT '',
            art TEXT NOT NULL DEFAULT 'guthaben',
            betrag REAL NOT NULL DEFAULT 0,
            code TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'offen',
            verfaellt_am TEXT DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS charts_songs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            titel TEXT NOT NULL,
            kuenstler TEXT NOT NULL DEFAULT '',
            aktiv INTEGER NOT NULL DEFAULT 1
        )",
        "CREATE TABLE IF NOT EXISTS charts_runden (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            songs TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'offen',
            gewinner_song_id INTEGER DEFAULT NULL,
            started_at TEXT NOT NULL DEFAULT (datetime('now')),
            ended_at TEXT DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS charts_votes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            runde_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            song_id INTEGER NOT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS boerse_drinks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            basispreis REAL NOT NULL DEFAULT 2.5,
            kurs REAL NOT NULL DEFAULT 2.5,
            min_preis REAL NOT NULL DEFAULT 0.99,
            raster REAL NOT NULL DEFAULT 0.5,
            anim_kurs REAL DEFAULT NULL,
            crash_start INTEGER DEFAULT NULL,
            crash_start_kurs REAL DEFAULT NULL,
            crash_ziel REAL DEFAULT NULL,
            crash_ts INTEGER DEFAULT NULL,
            session_tief REAL DEFAULT NULL,
            erholung_ts INTEGER DEFAULT NULL,
            aktiv INTEGER NOT NULL DEFAULT 1
        )",
        "CREATE TABLE IF NOT EXISTS boerse_kurse (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            drink_id INTEGER NOT NULL,
            kurs REAL NOT NULL,
            anim REAL DEFAULT NULL,
            ereignis TEXT DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS boerse_kaeufe (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            drink_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            preis REAL NOT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS ticket_typen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_id INTEGER DEFAULT NULL,
            name TEXT NOT NULL,
            preis REAL NOT NULL DEFAULT 8,
            einlass_bis TEXT DEFAULT NULL,
            ziel_geschlecht TEXT NOT NULL DEFAULT 'alle',
            ziel_alter_min INTEGER NOT NULL DEFAULT 14,
            ziel_alter_max INTEGER NOT NULL DEFAULT 99,
            aktiv INTEGER NOT NULL DEFAULT 1
        )",
        "CREATE TABLE IF NOT EXISTS tickets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            event_id INTEGER DEFAULT NULL,
            typ_id INTEGER NOT NULL,
            preis_bezahlt REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'gueltig',
            qr_token TEXT NOT NULL UNIQUE,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS geburtstag_pakete (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            event_id INTEGER DEFAULT NULL,
            status TEXT NOT NULL DEFAULT 'offen',
            qr_token TEXT NOT NULL UNIQUE,
            gueltig_bis TEXT DEFAULT NULL,
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS geburtstag_gaeste (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            paket_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            status TEXT NOT NULL DEFAULT 'eingeladen',
            geantwortet_am TEXT DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS stoerungen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            zone TEXT NOT NULL,
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )",
        "CREATE TABLE IF NOT EXISTS checkouts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            event_id INTEGER DEFAULT NULL,
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )",
        "CREATE TABLE IF NOT EXISTS aktion_views (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            aktion_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            angezeigt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )",
        "CREATE TABLE IF NOT EXISTS taxi_touren (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_id INTEGER DEFAULT NULL,
            richtung TEXT NOT NULL DEFAULT 'hin',
            slot_start TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'offen',
            km REAL DEFAULT NULL,
            kosten REAL DEFAULT NULL,
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )",
        "CREATE TABLE IF NOT EXISTS taxi_buchungen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tour_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            personen INTEGER NOT NULL DEFAULT 1,
            preis REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'gebucht',
            storno_gebuehr REAL NOT NULL DEFAULT 0,
            berechtigt_5050 INTEGER NOT NULL DEFAULT 0,
            erstattet_5050 INTEGER NOT NULL DEFAULT 0,
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )",
        "CREATE TABLE IF NOT EXISTS bonus_punkte (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            punkte INTEGER NOT NULL DEFAULT 0,
            art TEXT NOT NULL DEFAULT 'manuell',
            info TEXT DEFAULT NULL,
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )",
        "CREATE TABLE IF NOT EXISTS bonus_geschenke (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            titel TEXT NOT NULL,
            wert_typ TEXT NOT NULL DEFAULT 'sonstiges',
            wert REAL NOT NULL DEFAULT 0,
            qr_token TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'bereit',
            info TEXT DEFAULT NULL,
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            geoeffnet_am TEXT DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS herz_vorschlaege (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            text TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS herz_vorschlag_genutzt (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            vorschlag_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            genutzt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )",
        "CREATE TABLE IF NOT EXISTS herz_nachrichten (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            ziel_nummer INTEGER NOT NULL,
            art TEXT NOT NULL DEFAULT 'suche',
            text TEXT NOT NULL,
            preis REAL NOT NULL DEFAULT 0,
            eigene_nummer INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'freigegeben',
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            gezeigt_am TEXT DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS getraenke (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            kategorie TEXT NOT NULL DEFAULT 'sonstiges',
            groesse TEXT NOT NULL DEFAULT '',
            preis REAL NOT NULL DEFAULT 4.5,
            emoji TEXT NOT NULL DEFAULT '',
            aktiv INTEGER NOT NULL DEFAULT 1,
            boerse INTEGER NOT NULL DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS bestellungen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            code_token TEXT NOT NULL,
            zahlungsart TEXT NOT NULL DEFAULT 'guthaben',
            trinkgeld REAL NOT NULL DEFAULT 0,
            summe REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'offen',
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            bezahlt_am TEXT DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS bestellung_positionen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            bestellung_id INTEGER NOT NULL,
            getraenk_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            preis REAL NOT NULL DEFAULT 0,
            menge INTEGER NOT NULL DEFAULT 1
        )",
        "CREATE TABLE IF NOT EXISTS gutscheine (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            von_user_id INTEGER NOT NULL DEFAULT 0,
            titel TEXT NOT NULL DEFAULT '',
            wert REAL NOT NULL DEFAULT 0,
            getraenk_id INTEGER DEFAULT NULL,
            quelle TEXT NOT NULL DEFAULT 'admin',
            qr_token TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'aktiv',
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            laeuft_ab TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS playroom_spiele (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            spiel TEXT NOT NULL,
            user1 INTEGER NOT NULL,
            user2 INTEGER DEFAULT NULL,
            bot_modus INTEGER NOT NULL DEFAULT 0,
            bot_plan TEXT DEFAULT NULL,
            status TEXT NOT NULL DEFAULT 'wartet',
            seed INTEGER NOT NULL DEFAULT 0,
            punkte1 INTEGER DEFAULT NULL,
            punkte2 INTEGER DEFAULT NULL,
            ergebnis TEXT DEFAULT NULL,
            gewinner_id INTEGER DEFAULT NULL,
            chat_id INTEGER DEFAULT NULL,
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            fertig_am TEXT DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS umfrage_fragen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            frage TEXT NOT NULL,
            typ TEXT NOT NULL DEFAULT 'text',
            optionen TEXT NOT NULL DEFAULT '',
            aktiv INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS umfrage_antworten (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            frage_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            antwort TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS chats (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            spiel_id INTEGER DEFAULT NULL,
            user1 INTEGER NOT NULL,
            user2 INTEGER DEFAULT NULL,
            bot_geschlecht TEXT NOT NULL DEFAULT 'W',
            bot_alter INTEGER DEFAULT NULL,
            status TEXT NOT NULL DEFAULT 'aktiv',
            start_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            letzte_typ1_am TEXT DEFAULT NULL,
            letzte_typ2_am TEXT DEFAULT NULL,
            countdown_bis TEXT DEFAULT NULL,
            geschlossen_am TEXT DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS chat_nachrichten (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            chat_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL DEFAULT 0,
            text TEXT NOT NULL,
            typ TEXT NOT NULL DEFAULT 'msg',
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )",
        "CREATE TABLE IF NOT EXISTS chat_blockierungen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            blockierter_id INTEGER NOT NULL,
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )",
        "CREATE TABLE IF NOT EXISTS chat_meldungen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            chat_id INTEGER DEFAULT NULL,
            von_user INTEGER NOT NULL,
            gegen_user INTEGER NOT NULL,
            grund TEXT NOT NULL DEFAULT '',
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )",
        "CREATE TABLE IF NOT EXISTS rad_drehungen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            ergebnis TEXT NOT NULL DEFAULT 'niete',
            modus TEXT NOT NULL DEFAULT 'natuerlich',
            segment INTEGER NOT NULL DEFAULT 0,
            gewinn_id INTEGER DEFAULT NULL,
            erstellt_am TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )",
    ];
}

function mysql_schema(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(64) NOT NULL UNIQUE,
            vorname VARCHAR(64) NOT NULL,
            nachname VARCHAR(64) NOT NULL,
            geburtsdatum DATE NOT NULL,
            plz VARCHAR(10) NOT NULL DEFAULT '',
            ort VARCHAR(64) NOT NULL DEFAULT '',
            strasse VARCHAR(96) NOT NULL DEFAULT '',
            hausnummer VARCHAR(16) NOT NULL DEFAULT '',
            handynummer VARCHAR(32) NOT NULL DEFAULT '',
            geschlecht VARCHAR(1) NOT NULL DEFAULT 'D',
            zahlungsart VARCHAR(16) NOT NULL DEFAULT 'paypal',
            guthaben DECIMAL(10,2) NOT NULL DEFAULT 0,
            passwort_hash VARCHAR(255) DEFAULT NULL,
            is_admin TINYINT NOT NULL DEFAULT 0,
            is_test TINYINT NOT NULL DEFAULT 0,
            sms_verifiziert TINYINT NOT NULL DEFAULT 0,
            lat DOUBLE DEFAULT NULL,
            lng DOUBLE DEFAULT NULL,
            qr_token VARCHAR(64) NOT NULL UNIQUE,
            sperre_bis DATETIME DEFAULT NULL,
            sperre_grund VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS settings (
            skey VARCHAR(64) PRIMARY KEY,
            svalue TEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            titel VARCHAR(128) NOT NULL,
            datum DATE NOT NULL,
            beschreibung TEXT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ride_offers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            richtung VARCHAR(16) NOT NULL DEFAULT 'hin_zurueck',
            hin_flexibel TINYINT NOT NULL DEFAULT 0,
            hin_von VARCHAR(5) DEFAULT NULL,
            hin_bis VARCHAR(5) DEFAULT NULL,
            zurueck_flexibel TINYINT NOT NULL DEFAULT 0,
            zurueck_von VARCHAR(5) DEFAULT NULL,
            zurueck_bis VARCHAR(5) DEFAULT NULL,
            breite_km DOUBLE NOT NULL DEFAULT 2,
            lat DOUBLE NOT NULL,
            lng DOUBLE NOT NULL,
            aktiv TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ride_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            personenzahl INT NOT NULL DEFAULT 1,
            gebot DECIMAL(10,2) NOT NULL DEFAULT 0,
            gruppen TEXT DEFAULT NULL,
            lat DOUBLE NOT NULL,
            lng DOUBLE NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'offen',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS bids (
            id INT AUTO_INCREMENT PRIMARY KEY,
            offer_id INT NOT NULL,
            bidder_id INT NOT NULL,
            betrag DECIMAL(10,2) NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'offen',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rides (
            id INT AUTO_INCREMENT PRIMARY KEY,
            offer_id INT DEFAULT NULL,
            request_id INT DEFAULT NULL,
            fahrer_id INT NOT NULL,
            mitfahrer_id INT NOT NULL,
            betrag DECIMAL(10,2) NOT NULL DEFAULT 0,
            pickup_lat DOUBLE DEFAULT NULL,
            pickup_lng DOUBLE DEFAULT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'reserviert',
            qr_token VARCHAR(64) NOT NULL UNIQUE,
            scan1_zeit DATETIME DEFAULT NULL,
            scan1_lat DOUBLE DEFAULT NULL,
            scan1_lng DOUBLE DEFAULT NULL,
            scan1_warnung TINYINT NOT NULL DEFAULT 0,
            scan2_zeit DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            typ VARCHAR(24) NOT NULL DEFAULT 'info',
            text TEXT NOT NULL,
            link VARCHAR(128) DEFAULT NULL,
            gelesen TINYINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            typ VARCHAR(32) NOT NULL,
            betrag DECIMAL(10,2) NOT NULL,
            info VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS aktionen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            titel VARCHAR(120) NOT NULL,
            typ VARCHAR(16) NOT NULL DEFAULT 'quiz',
            beschreibung VARCHAR(400) NOT NULL DEFAULT '',
            ziel_geschlecht VARCHAR(4) NOT NULL DEFAULT 'alle',
            ziel_alter_min INT NOT NULL DEFAULT 18,
            ziel_alter_max INT NOT NULL DEFAULT 99,
            preis DECIMAL(10,2) NOT NULL DEFAULT 5,
            freikarte_quote INT NOT NULL DEFAULT 30,
            fragen_anzahl INT NOT NULL DEFAULT 5,
            versuche INT NOT NULL DEFAULT 1,
            thema VARCHAR(40) NOT NULL DEFAULT 'gemischt',
            schwierigkeit VARCHAR(12) NOT NULL DEFAULT 'mittel',
            limit_pro_tag INT NOT NULL DEFAULT 1,
            ausspiel_von VARCHAR(5) DEFAULT NULL,
            ausspiel_bis VARCHAR(5) DEFAULT NULL,
            einloesbar_bis VARCHAR(5) DEFAULT NULL,
            gueltig_minuten INT DEFAULT NULL,
            event_id INT DEFAULT NULL,
            aktiv TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS quiz_fragen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            aktion_id INT DEFAULT NULL,
            thema VARCHAR(40) NOT NULL DEFAULT 'gemischt',
            schwierigkeit VARCHAR(12) NOT NULL DEFAULT 'mittel',
            frage TEXT NOT NULL,
            antwort_a VARCHAR(160) NOT NULL,
            antwort_b VARCHAR(160) NOT NULL,
            antwort_c VARCHAR(160) NOT NULL,
            antwort_d VARCHAR(160) NOT NULL,
            richtig VARCHAR(1) NOT NULL DEFAULT 'a',
            aktiv TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS spiel_teilnahmen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            aktion_id INT NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'offen',
            fort INT NOT NULL DEFAULT 0,
            versuche_genutzt INT NOT NULL DEFAULT 0,
            gewinn_art VARCHAR(12) DEFAULT NULL,
            gewinn_betrag DECIMAL(10,2) NOT NULL DEFAULT 0,
            started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            ended_at DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS gewinne (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            aktion_id INT NOT NULL,
            teilnahme_id INT DEFAULT NULL,
            titel VARCHAR(160) NOT NULL DEFAULT '',
            art VARCHAR(12) NOT NULL DEFAULT 'guthaben',
            betrag DECIMAL(10,2) NOT NULL DEFAULT 0,
            code VARCHAR(64) NOT NULL DEFAULT '',
            status VARCHAR(12) NOT NULL DEFAULT 'offen',
            verfaellt_am DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS charts_songs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            titel VARCHAR(160) NOT NULL,
            kuenstler VARCHAR(160) NOT NULL DEFAULT '',
            aktiv TINYINT NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS charts_runden (
            id INT AUTO_INCREMENT PRIMARY KEY,
            songs VARCHAR(120) NOT NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'offen',
            gewinner_song_id INT DEFAULT NULL,
            started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            ended_at DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS charts_votes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            runde_id INT NOT NULL,
            user_id INT NOT NULL,
            song_id INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS boerse_drinks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(80) NOT NULL,
            basispreis DECIMAL(10,2) NOT NULL DEFAULT 2.5,
            kurs DECIMAL(10,2) NOT NULL DEFAULT 2.5,
            min_preis DECIMAL(10,2) NOT NULL DEFAULT 0.99,
            raster DOUBLE NOT NULL DEFAULT 0.5,
            anim_kurs DOUBLE DEFAULT NULL,
            crash_start INT DEFAULT NULL,
            crash_start_kurs DOUBLE DEFAULT NULL,
            crash_ziel DOUBLE DEFAULT NULL,
            crash_ts INT DEFAULT NULL,
            session_tief DOUBLE DEFAULT NULL,
            erholung_ts INT DEFAULT NULL,
            aktiv TINYINT NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS boerse_kurse (
            id INT AUTO_INCREMENT PRIMARY KEY,
            drink_id INT NOT NULL,
            kurs DECIMAL(10,2) NOT NULL,
            anim DOUBLE DEFAULT NULL,
            ereignis VARCHAR(40) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS boerse_kaeufe (
            id INT AUTO_INCREMENT PRIMARY KEY,
            drink_id INT NOT NULL,
            user_id INT NOT NULL,
            preis DECIMAL(10,2) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ticket_typen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_id INT DEFAULT NULL,
            name VARCHAR(80) NOT NULL,
            preis DECIMAL(10,2) NOT NULL DEFAULT 8,
            einlass_bis VARCHAR(5) DEFAULT NULL,
            ziel_geschlecht VARCHAR(4) NOT NULL DEFAULT 'alle',
            ziel_alter_min INT NOT NULL DEFAULT 14,
            ziel_alter_max INT NOT NULL DEFAULT 99,
            aktiv TINYINT NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS tickets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            event_id INT DEFAULT NULL,
            typ_id INT NOT NULL,
            preis_bezahlt DECIMAL(10,2) NOT NULL DEFAULT 0,
            status VARCHAR(16) NOT NULL DEFAULT 'gueltig',
            qr_token VARCHAR(64) NOT NULL UNIQUE,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS geburtstag_pakete (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            event_id INT DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'offen',
            qr_token VARCHAR(64) NOT NULL UNIQUE,
            gueltig_bis DATETIME DEFAULT NULL,
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS geburtstag_gaeste (
            id INT AUTO_INCREMENT PRIMARY KEY,
            paket_id INT NOT NULL,
            user_id INT NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'eingeladen',
            geantwortet_am DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS stoerungen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            zone VARCHAR(64) NOT NULL,
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS checkouts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            event_id INT DEFAULT NULL,
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS aktion_views (
            id INT AUTO_INCREMENT PRIMARY KEY,
            aktion_id INT NOT NULL,
            user_id INT NOT NULL,
            angezeigt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS taxi_touren (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_id INT DEFAULT NULL,
            richtung VARCHAR(8) NOT NULL DEFAULT 'hin',
            slot_start DATETIME NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'offen',
            km DOUBLE DEFAULT NULL,
            kosten DOUBLE DEFAULT NULL,
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS taxi_buchungen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            tour_id INT NOT NULL,
            user_id INT NOT NULL,
            personen INT NOT NULL DEFAULT 1,
            preis DOUBLE NOT NULL DEFAULT 0,
            status VARCHAR(16) NOT NULL DEFAULT 'gebucht',
            storno_gebuehr DOUBLE NOT NULL DEFAULT 0,
            berechtigt_5050 INT NOT NULL DEFAULT 0,
            erstattet_5050 INT NOT NULL DEFAULT 0,
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS bonus_punkte (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            punkte INT NOT NULL DEFAULT 0,
            art VARCHAR(32) NOT NULL DEFAULT 'manuell',
            info VARCHAR(255) DEFAULT NULL,
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS bonus_geschenke (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            titel VARCHAR(255) NOT NULL,
            wert_typ VARCHAR(16) NOT NULL DEFAULT 'sonstiges',
            wert DOUBLE NOT NULL DEFAULT 0,
            qr_token VARCHAR(64) NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'bereit',
            info VARCHAR(255) DEFAULT NULL,
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            geoeffnet_am DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS herz_vorschlaege (
            id INT AUTO_INCREMENT PRIMARY KEY,
            text TEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS herz_vorschlag_genutzt (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vorschlag_id INT NOT NULL,
            user_id INT NOT NULL,
            genutzt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS herz_nachrichten (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            ziel_nummer INT NOT NULL,
            art VARCHAR(16) NOT NULL DEFAULT 'suche',
            text TEXT NOT NULL,
            preis DOUBLE NOT NULL DEFAULT 0,
            eigene_nummer INT NOT NULL DEFAULT 0,
            status VARCHAR(16) NOT NULL DEFAULT 'freigegeben',
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            gezeigt_am DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS getraenke (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(64) NOT NULL,
            kategorie VARCHAR(32) NOT NULL DEFAULT 'sonstiges',
            groesse VARCHAR(16) NOT NULL DEFAULT '',
            preis DOUBLE NOT NULL DEFAULT 4.5,
            emoji VARCHAR(16) NOT NULL DEFAULT '',
            aktiv INT NOT NULL DEFAULT 1,
            boerse INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS bestellungen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            code_token VARCHAR(64) NOT NULL,
            zahlungsart VARCHAR(16) NOT NULL DEFAULT 'guthaben',
            trinkgeld DOUBLE NOT NULL DEFAULT 0,
            summe DOUBLE NOT NULL DEFAULT 0,
            status VARCHAR(16) NOT NULL DEFAULT 'offen',
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            bezahlt_am DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS bestellung_positionen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bestellung_id INT NOT NULL,
            getraenk_id INT NOT NULL,
            name VARCHAR(64) NOT NULL,
            preis DOUBLE NOT NULL DEFAULT 0,
            menge INT NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS gutscheine (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            von_user_id INT NOT NULL DEFAULT 0,
            titel VARCHAR(128) NOT NULL DEFAULT '',
            wert DOUBLE NOT NULL DEFAULT 0,
            getraenk_id INT DEFAULT NULL,
            quelle VARCHAR(32) NOT NULL DEFAULT 'admin',
            qr_token VARCHAR(64) NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'aktiv',
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            laeuft_ab DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS playroom_spiele (
            id INT AUTO_INCREMENT PRIMARY KEY,
            spiel VARCHAR(32) NOT NULL,
            user1 INT NOT NULL,
            user2 INT DEFAULT NULL,
            bot_modus INT NOT NULL DEFAULT 0,
            bot_plan TEXT DEFAULT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'wartet',
            seed INT NOT NULL DEFAULT 0,
            punkte1 INT DEFAULT NULL,
            punkte2 INT DEFAULT NULL,
            ergebnis VARCHAR(255) DEFAULT NULL,
            gewinner_id INT DEFAULT NULL,
            chat_id INT DEFAULT NULL,
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            fertig_am DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS umfrage_fragen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            frage TEXT NOT NULL,
            typ VARCHAR(20) NOT NULL DEFAULT 'text',
            optionen TEXT,
            aktiv INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS umfrage_antworten (
            id INT AUTO_INCREMENT PRIMARY KEY,
            frage_id INT NOT NULL,
            user_id INT NOT NULL,
            antwort TEXT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS chats (
            id INT AUTO_INCREMENT PRIMARY KEY,
            spiel_id INT DEFAULT NULL,
            user1 INT NOT NULL,
            user2 INT DEFAULT NULL,
            bot_geschlecht VARCHAR(4) NOT NULL DEFAULT 'W',
            bot_alter INT DEFAULT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'aktiv',
            start_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            letzte_typ1_am DATETIME DEFAULT NULL,
            letzte_typ2_am DATETIME DEFAULT NULL,
            countdown_bis DATETIME DEFAULT NULL,
            geschlossen_am DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS chat_nachrichten (
            id INT AUTO_INCREMENT PRIMARY KEY,
            chat_id INT NOT NULL,
            user_id INT NOT NULL DEFAULT 0,
            text TEXT NOT NULL,
            typ VARCHAR(16) NOT NULL DEFAULT 'msg',
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS chat_blockierungen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            blockierter_id INT NOT NULL,
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS chat_meldungen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            chat_id INT DEFAULT NULL,
            von_user INT NOT NULL,
            gegen_user INT NOT NULL,
            grund TEXT NOT NULL,
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rad_drehungen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            ergebnis VARCHAR(20) NOT NULL DEFAULT 'niete',
            modus VARCHAR(20) NOT NULL DEFAULT 'natuerlich',
            segment INT NOT NULL DEFAULT 0,
            gewinn_id INT DEFAULT NULL,
            erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
}

const EVENT_HOME = ['name' => 'Radar Club', 'lat' => 48.6266, 'lng' => 12.4838];

function seed_users(PDO $pdo): void
{
    $users = [
        ['admin', 'Admin', 'Club', '1990-01-01', '84164', 'Moosthenning', 'Musterstraße', '1', '01700000000', 'D', 'paypal', 0.0, 'Admin123!', 1, 0, 48.6266, 12.4838],
        ['Anna210603', 'Anna', 'Huber', '2003-06-21', '84164', 'Moosthenning', 'Kirchstraße', '4', '01711223344', 'W', 'paypal', 40.0, 'test123', 0, 1, 48.6520, 12.5320],
        ['Lena270205', 'Lena', 'Baumann', '2005-02-27', '84130', 'Dingolfing', 'Bahnhofstraße', '12', '01722334455', 'W', 'stripe', 35.0, 'test123', 0, 1, 48.6820, 12.3700],
        ['Mia011207', 'Mia', 'Leitner', '2007-12-01', '94405', 'Landau a. d. Isar', 'Am Sportplatz', '7', '01733445566', 'W', 'ueberweisung', 25.0, 'test123', 0, 1, 48.5310, 12.6700],
        ['Sophie120401', 'Sophie', 'Weber', '2001-04-12', '94431', 'Pilsting', 'Wiesengasse', '3', '01744556677', 'W', 'paypal', 30.0, 'test123', 0, 1, 48.5050, 12.2900],
        ['Jonas030902', 'Jonas', 'Schmid', '2002-09-03', '84164', 'Moosthenning', 'Lindenstraße', '9', '01755667788', 'M', 'stripe', 45.0, 'test123', 0, 1, 48.6900, 12.4700],
        ['Max090806', 'Max', 'Wagner', '2006-08-09', '94437', 'Mamming', 'Bergweg', '15', '01766778899', 'M', 'paypal', 50.0, 'test123', 0, 1, 48.6080, 12.6500],
        ['Tim151104', 'Tim', 'Fischer', '2004-11-15', '84130', 'Dingolfing', 'Rosenweg', '21', '01777889900', 'M', 'ueberweisung', 38.0, 'test123', 0, 1, 48.7100, 12.2800],
        ['Emma140306', 'Emma', 'Brandl', '2006-03-14', '84130', 'Dingolfing', 'Gartenstraße', '8', '01788990011', 'W', 'paypal', 28.0, 'test123', 0, 1, 48.6550, 12.4100],
        ['Laura220708', 'Laura', 'Maier', '2008-07-22', '94405', 'Landau a. d. Isar', 'Amselweg', '5', '01789001122', 'W', 'stripe', 32.0, 'test123', 0, 1, 48.5520, 12.4700],
        ['Hannah081005', 'Hannah', 'Koller', '2005-10-08', '84164', 'Moosthenning', 'Waldstraße', '17', '01790011223', 'W', 'paypal', 26.0, 'test123', 0, 1, 48.7100, 12.6200],
        ['Lea190107', 'Lea', 'Hofmann', '2007-01-19', '84130', 'Dingolfing', 'Seeweg', '2', '01701122334', 'W', 'ueberweisung', 34.0, 'test123', 0, 1, 48.6100, 12.2700],
        ['Felix110208', 'Felix', 'Ziegler', '2008-02-11', '84164', 'Moosthenning', 'Ahornweg', '6', '01712233445', 'M', 'paypal', 42.0, 'test123', 0, 1, 48.6300, 12.5400],
        ['Lukas300505', 'Lukas', 'Reitmeier', '2005-05-30', '94405', 'Landau a. d. Isar', 'Hofwiesen', '11', '01723344556', 'M', 'stripe', 36.0, 'test123', 0, 1, 48.5700, 12.3400],
        ['Ben271106', 'Ben', 'Schuster', '2006-11-27', '84172', 'Buch am Erlbach', 'Brunnenstraße', '14', '01734455667', 'M', 'paypal', 29.0, 'test123', 0, 1, 48.7620, 12.4900],
        ['Noah050907', 'Noah', 'Bauer', '2007-09-05', '94405', 'Landau a. d. Isar', 'Feldstraße', '19', '01745566778', 'M', 'ueberweisung', 31.0, 'test123', 0, 1, 48.5200, 12.6700],
    ];

    $st = $pdo->prepare(
        'INSERT INTO users (username, vorname, nachname, geburtsdatum, plz, ort, strasse, hausnummer, handynummer, geschlecht, zahlungsart, guthaben, passwort_hash, is_admin, is_test, lat, lng, qr_token)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($users as $u) {
        $st->execute([
            $u[0], $u[1], $u[2], $u[3], $u[4], $u[5], $u[6], $u[7], $u[8], $u[9],
            $u[10], $u[11], password_hash($u[12], PASSWORD_DEFAULT), $u[13], $u[14], $u[15], $u[16],
            bin2hex(random_bytes(16)),
        ]);
    }
}

function seed_content(PDO $pdo): void
{
    $idByName = [];
    foreach ($pdo->query('SELECT id, username FROM users')->fetchAll() as $r) {
        $idByName[$r['username']] = (int)$r['id'];
    }
    $anna = $idByName['Anna210603'] ?? 0;
    $jonas = $idByName['Jonas030902'] ?? 0;

    upsert_setting($pdo, 'event_name', EVENT_HOME['name']);
    upsert_setting($pdo, 'event_lat', (string)EVENT_HOME['lat']);
    upsert_setting($pdo, 'event_lng', (string)EVENT_HOME['lng']);

    $events = [
        ['Neon Party – Opening Night', '2026-12-27', 'Neon-Deko, Special-Drinks und DJ-Set ab 22 Uhr.'],
        ['Silvester-Bash', '2026-12-31', 'Die größte Silvesterparty im Landkreis – zwei Floors, Feuerwerk.'],
        ['HipHop Open Air', '2027-04-11', 'Open-Air-Bühne, Foodtrucks und After-Show-Party.'],
    ];
    $stE = $pdo->prepare('INSERT INTO events (titel, datum, beschreibung) VALUES (?, ?, ?)');
    foreach ($events as $e) {
        $stE->execute($e);
    }

    $pdo->prepare(
        'INSERT INTO ride_offers (user_id, richtung, hin_flexibel, zurueck_flexibel, zurueck_von, zurueck_bis, breite_km, lat, lng)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$anna, 'hin_zurueck', 1, 0, '23:00', '03:00', 5.0, 48.6520, 12.5320]);

    $pdo->prepare(
        'INSERT INTO ride_requests (user_id, personenzahl, gebot, gruppen, lat, lng) VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$jonas, 2, 8.0, json_encode([['g' => 'M', 'alter' => 19]], JSON_UNESCAPED_UNICODE), 48.6900, 12.4700]);

    if ($jonas) {
        $pdo->prepare(
            'INSERT INTO notifications (user_id, typ, text, link) VALUES (?, ?, ?, ?)'
        )->execute([$jonas, 'match', 'Neues Fahrtangebot in deiner Nähe: W23 bietet Hin- und Rückfahrt an. Dein Gesuch könnte passen!', 'radar.php']);
    }
}

function upsert_setting(PDO $pdo, string $key, string $value): void
{
    if (DB_DRIVER === 'mysql') {
        $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')
            ->execute([$key, $value]);
    } else {
        $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?) ON CONFLICT(skey) DO UPDATE SET svalue = excluded.svalue')
            ->execute([$key, $value]);
    }
}

function get_seed_version(PDO $pdo): int
{
    $st = $pdo->prepare('SELECT svalue FROM settings WHERE skey = ?');
    $st->execute(['seed_version']);
    $row = $st->fetch();
    return $row ? (int)$row['svalue'] : 0;
}

function seed_if_empty(PDO $pdo): void
{
    $count = (int)$pdo->query('SELECT COUNT(*) AS c FROM users')->fetch()['c'];
    if ($count === 0) {
        seed_users($pdo);
        seed_content($pdo);
        upsert_setting($pdo, 'seed_version', '3');
        return;
    }
    migrate_seed($pdo);
    seed_demo_aktionen($pdo);
}

function seed_demo_aktionen(PDO $pdo): void
{
    try {
        $count = (int)$pdo->query('SELECT COUNT(*) AS c FROM aktionen')->fetch()['c'];
    } catch (Exception $e) {
        return;
    }
    if ($count > 0) return;
    $pdo->prepare("INSERT INTO aktionen (titel, typ, beschreibung, ziel_geschlecht, ziel_alter_min, ziel_alter_max, preis, freikarte_quote, fragen_anzahl, versuche, thema, schwierigkeit, limit_pro_tag) VALUES (?, 'quiz', ?, 'alle', 18, 30, 5, 20, 3, 1, 'gemischt', 'leicht', 1)")
        ->execute(['Schnellquiz um Getränkeguthaben', 'Beantworte 3 Fragen – wer alle richtig hat, gewinnt 5 € Getränkeguthaben für heute Abend!']);
    $fragen = [
        ['Welches Getränk wird auf Partys am häufigsten bestellt?', 'Bier', 'Kalte Brühe', 'Eistee', 'Sauerkrautsaft', 'a'],
        ['Wie viele Minuten hat eine Stunde?', '30', '60', '90', '120', 'b'],
        ['Welche Farbe hat ein klassischer Discokugel-Spiegel?', 'Grün', 'Blau', 'Silbern', 'Pink', 'c'],
        ['Was bedeutet "Open Air" bei einer Party?', 'Drinnen', 'Draußen', 'Ohne Musik', 'Ohne Essen', 'b'],
        ['Wofür steht die Abkürzung "DJ"?', 'Disc Jockey', 'Donut Jäger', 'Doppel Jodler', 'Dienst Junggeselle', 'a'],
        ['Welcher Tag ist typisch für das Wochenende?', 'Dienstag', 'Donnerstag', 'Samstag', 'Montag', 'c'],
    ];
    foreach ($fragen as $f) {
        $pdo->prepare('INSERT INTO quiz_fragen (aktion_id, thema, schwierigkeit, frage, antwort_a, antwort_b, antwort_c, antwort_d, richtig) VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$f[0] === '' ? 'gemischt' : 'gemischt', 'leicht', $f[0], $f[1], $f[2], $f[3], $f[4], $f[5]]);
    }
}

function migrate_seed(PDO $pdo): void
{
    if (get_seed_version($pdo) >= 3) {
        return;
    }
    $pdo->prepare('DELETE FROM users WHERE is_test = 1 AND is_admin = 0')->execute();
    foreach (['ride_offers', 'ride_requests', 'bids', 'rides', 'notifications'] as $table) {
        $pdo->exec("DELETE FROM $table");
    }
    $pdo->exec('DELETE FROM transactions WHERE user_id NOT IN (SELECT id FROM users)');
    seed_users($pdo);
    $pdo->prepare('DELETE FROM events')->execute();
    seed_content($pdo);
    upsert_setting($pdo, 'seed_version', '3');
}
