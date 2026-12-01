<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('LLMS_USER');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/LLMS',
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

$config = require __DIR__ . '/config.php';
$dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_name']);
$pdo = new PDO($dsn, $config['db_user'], $config['db_password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

$sessionUser = current_user();
if ($sessionUser) {
    $stmt = $pdo->prepare('SELECT name, email, role, status FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$sessionUser['id']]);
    $storedUser = $stmt->fetch();
    if (!$storedUser || $storedUser['status'] !== 'active' || !in_array($storedUser['role'], ['student', 'teacher'], true) || $storedUser['role'] !== $sessionUser['role']) {
        $_SESSION = [];
        session_regenerate_id(true);
    } else {
        $_SESSION['user']['name'] = $storedUser['name'];
        $_SESSION['user']['email'] = $storedUser['email'];
    }
}
