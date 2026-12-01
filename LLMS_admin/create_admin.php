<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found.');
}

$name = trim((string)getenv('LLMS_ADMIN_NAME'));
$email = strtolower(trim((string)getenv('LLMS_ADMIN_EMAIL')));
$password = (string)getenv('LLMS_ADMIN_PASSWORD');
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) {
    fwrite(STDERR, "Set LLMS_ADMIN_NAME, LLMS_ADMIN_EMAIL, and LLMS_ADMIN_PASSWORD (10+ characters) before running.\n");
    exit(1);
}

$config = require __DIR__ . '/../LLMS/includes/config.php';
$pdo = new PDO(
    sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_name']),
    $config['db_user'],
    $config['db_password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, "admin")');
$stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
fwrite(STDOUT, "Administrator account created for {$email}.\n");
