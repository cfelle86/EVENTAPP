<?php
require_once __DIR__ . '/lib.php';

$pageTitle = 'Benachrichtigungen';
$u = require_login();
db()->prepare('UPDATE notifications SET gelesen = 1 WHERE user_id = ?')->execute([(int)$u['id']]);
header('Location: index.php');
exit;
