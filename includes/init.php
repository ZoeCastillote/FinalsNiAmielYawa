<?php
require __DIR__ . '/../config.php';
date_default_timezone_set(TIMEZONE);
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $ex) {
    http_response_code(500);
    exit('Cannot connect to the database. Start MySQL, import database.sql, and check config.php.');
}
$pdo->exec("SET time_zone = '" . date('P') . "'");
$pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

require __DIR__ . '/functions.php';
require __DIR__ . '/circulation.php';
require __DIR__ . '/layout.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
    http_response_code(403);
    exit('Your form expired. Go back, refresh the page and try again.');
}

// Reload the user on every request so deactivation takes effect immediately.
$user = null;
if (!empty($_SESSION['uid'])) {
    $user = one('SELECT * FROM users WHERE id = ? AND is_active = 1', [$_SESSION['uid']]);
    if (!$user) unset($_SESSION['uid']);
}
sync_queues();
