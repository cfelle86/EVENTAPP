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
    seed_if_empty($pdo);
    return $pdo;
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
    ];
}

function seed_if_empty(PDO $pdo): void
{
    $count = (int)$pdo->query('SELECT COUNT(*) AS c FROM users')->fetch()['c'];
    if ($count > 0) {
        return;
    }

    $users = [
        ['admin', 'Admin', 'Club', '1990-01-01', '44135', 'Dortmund', 'Musterstraße', '1', '01700000000', 'D', 'paypal', 0.0, 'Admin123!', 1, 0, 51.5136, 7.4653],
        ['Lena021105', 'Lena', 'Musterfrau', '2005-02-11', '44227', 'Dortmund', 'Rosenweg', '12', '01711234567', 'W', 'paypal', 45.0, 'test123', 0, 1, 51.5100, 7.3300],
        ['Mia150704', 'Mia', 'Beispiel', '2004-07-15', '58452', 'Witten', 'Amselgasse', '3', '01722345678', 'W', 'stripe', 30.0, 'test123', 0, 1, 51.4400, 7.5000],
        ['Sophie300603', 'Sophie', 'Testfrau', '2003-06-30', '44575', 'Castrop-Rauxel', 'Lindenallee', '7', '01733456789', 'W', 'ueberweisung', 25.0, 'test123', 0, 1, 51.5600, 7.6200],
        ['Max150307', 'Max', 'Mustermann', '2007-03-15', '58239', 'Schwerte', 'Eichenstraße', '21', '01744567890', 'M', 'paypal', 50.0, 'test123', 0, 1, 51.4700, 7.5800],
        ['Jonas270602', 'Jonas', 'Testmann', '2002-06-27', '44357', 'Dortmund', 'Bachstraße', '5', '01755678901', 'M', 'stripe', 40.0, 'test123', 0, 1, 51.5900, 7.4400],
        ['Tim090501', 'Tim', 'Beispielmann', '2001-05-09', '58455', 'Herdecke', 'Gartenweg', '9', '01766789012', 'M', 'paypal', 35.0, 'test123', 0, 1, 51.4900, 7.3500],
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

    $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)')->execute(['event_name', 'Radar Club']);
    $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)')->execute(['event_lat', '51.5136']);
    $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)')->execute(['event_lng', '7.4653']);

    $events = [
        ['Neon Party – Opening Night', '2026-03-14', 'Neon-Deko, Special-Drinks und DJ-Set ab 22 Uhr.'],
        ['HipHop Open Air', '2026-04-11', 'Open-Air-Bühne, Foodtrucks und After-Show-Party.'],
        ['90er vs. 2000er Party', '2026-05-02', 'Die größten Hits zweier Jahrzehnte auf zwei Floors.'],
    ];
    $stE = $pdo->prepare('INSERT INTO events (titel, datum, beschreibung) VALUES (?, ?, ?)');
    foreach ($events as $e) {
        $stE->execute($e);
    }

    $pdo->prepare(
        'INSERT INTO ride_offers (user_id, richtung, hin_flexibel, zurueck_flexibel, zurueck_von, zurueck_bis, breite_km, lat, lng)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([2, 'hin_zurueck', 1, 0, '23:00', '03:00', 4.0, 51.5100, 7.3300]);

    $pdo->prepare(
        'INSERT INTO ride_requests (user_id, personenzahl, gebot, lat, lng) VALUES (?, ?, ?, ?, ?)'
    )->execute([5, 2, 8.0, 51.4700, 7.5800]);

    $pdo->prepare(
        'INSERT INTO notifications (user_id, typ, text, link) VALUES (?, ?, ?, ?)'
    )->execute([5, 'match', 'Neues Fahrtangebot in deiner Nähe: W21 bietet Hin- und Rückfahrt an. Dein Gesuch könnte passen!', 'radar.php']);
}
