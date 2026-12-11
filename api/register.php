<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
requireMethod('POST');

$data = getJsonBody();
$username = trim((string) ($data['username'] ?? ''));
$password = (string) ($data['password'] ?? '');

if (!preg_match('/^[a-zA-Z0-9áéíóöőúüűÁÉÍÓÖŐÚÜŰ _-]{3,24}$/u', $username)) {
    sendJson(400, [
        'ok' => false,
        'error' => 'A diszpécsernév 3–24 karakter legyen (betű, szám, szóköz, _ vagy -).'
    ]);
}

if (mb_strlen($password) < 6 || mb_strlen($password) > 128) {
    sendJson(400, [
        'ok' => false,
        'error' => 'A jelszónak legalább 6 karakter hosszúnak kell lennie.'
    ]);
}

$pdo = getDb();

$checkStmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(:username)');
$checkStmt->execute([':username' => $username]);
if ($checkStmt->fetch()) {
    sendJson(409, ['ok' => false, 'error' => 'Ez a diszpécsernév már foglalt!']);
}

$hash = password_hash($password, PASSWORD_DEFAULT);

$insertStmt = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (:username, :hash)');
$insertStmt->execute([
    ':username' => $username,
    ':hash' => $hash,
]);

$userId = (int) $pdo->lastInsertId();

session_regenerate_id(true);
$_SESSION['user_id'] = $userId;
$_SESSION['username'] = $username;

sendJson(201, [
    'ok' => true,
    'message' => 'Sikeres regisztráció!',
    'user' => [
        'id' => $userId,
        'username' => escapeHtml($username),
    ],
]);