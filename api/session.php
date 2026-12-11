<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
requireMethod('GET');

if (!isset($_SESSION['user_id'], $_SESSION['username']) || !is_int($_SESSION['user_id'])) {
    sendJson(200, [
        'ok' => true,
        'authenticated' => false,
        'user' => null,
    ]);
}

sendJson(200, [
    'ok' => true,
    'authenticated' => true,
    'user' => [
        'id' => $_SESSION['user_id'],
        'username' => escapeHtml((string) $_SESSION['username']),
    ],
]);