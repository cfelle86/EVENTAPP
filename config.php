<?php
declare(strict_types=1);

const APP_NAME = 'Mitfahr-Radar';
const APP_BUILD = '2024-12-14-i';

const DEMO_MODE = true;

const DB_DRIVER = 'sqlite';
const DB_SQLITE_PATH = __DIR__ . '/data/mitfahr-radar.sqlite';
const DB_MYSQL_HOST = 'localhost';
const DB_MYSQL_NAME = 'mitfahr_radar';
const DB_MYSQL_USER = 'root';
const DB_MYSQL_PASS = '';

const DEFAULT_CORRIDOR_KM = 2.0;
const MAX_CORRIDOR_KM = 10.0;
const SEARCH_RADIUS_KM = 15.0;

const NO_SHOW_FEE = 5.0;
const GPS_TOLERANCE_KM = 0.3;

const PAYMENT_METHODS = [
    'paypal' => 'PayPal',
    'stripe' => 'Stripe',
    'ueberweisung' => 'Guthaben per Überweisung',
];

const GENDER_LABELS = [
    'M' => 'Männlich',
    'W' => 'Weiblich',
    'D' => 'Divers',
];
