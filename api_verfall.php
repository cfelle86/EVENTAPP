<?php
require_once __DIR__ . '/lib.php';

header('Content-Type: application/json');
if (!isset($_SESSION)) session_start();

$u = current_user();
if (!$u) {
    echo json_encode(['ok' => false]);
    exit;
}
gewinne_settle((int)$u['id']);
$frisch = fetch_user((int)$u['id']);
echo json_encode(['ok' => true, 'guthaben' => $frisch ? (float)$frisch['guthaben'] : 0.0]);
