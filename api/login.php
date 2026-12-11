<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
requireMethod('POST');

$data = getJsonBody();
$username = trim((string) ($data['username'] ?? ''));
$password = (string) ($data['password'] ?? '');

if ($username === '' || $password === '') {
    sendJson(400, ['ok' => false, 'error' => 'Add meg a felhasználónevet és a jelszót!']);
}

$pdo = getDb();
$stmt = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE LOWER(username) = LOWER(:username)');
$stmt->execute([':username' => $username]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, (string) $user['password_hash'])) {
    sendJson(401, ['ok' => false, 'error' => 'Hibás felhasználónév vagy jelszó.']);
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['username'] = (string) $user['username'];

sendJson(200, [
    'ok' => true,
    'message' => 'Sikeres bejelentkezés!',
    'user' => [
        'id' => (int) $user['id'],
        'username' => escapeHtml((string) $user['username']),
    ],
]);