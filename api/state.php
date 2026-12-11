<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
$method = requireMethod('GET', 'POST', 'DELETE');
$userId = requireAuth();
$pdo = getDb();

if ($method === 'GET') {
    $stmt = $pdo->prepare('SELECT state_json, updated_at FROM saved_states WHERE user_id = :userId');
    $stmt->execute([':userId' => $userId]);
    $row = $stmt->fetch();

    if (!$row) {
        sendJson(404, ['ok' => false, 'error' => 'Nincs szerveroldalon elmentett játékállásod.']);
    }

    sendJson(200, [
        'ok' => true,
        'stateJson' => (string) $row['state_json'],
        'updatedAt' => (string) $row['updated_at'],
    ]);
}

if ($method === 'DELETE') {
    $stmt = $pdo->prepare('DELETE FROM saved_states WHERE user_id = :userId');
    $stmt->execute([':userId' => $userId]);

    if ($stmt->rowCount() === 0) {
        sendJson(404, ['ok' => false, 'error' => 'Nem található törölhető játékállás.']);
    }

    sendJson(200, ['ok' => true, 'message' => 'Mentett játékállás törölve.']);
}

//POST save vagy overwrite
$data = getJsonBody();
$stateJson = (string) ($data['stateJson'] ?? '');

if ($stateJson === '' || strlen($stateJson) > 65535) {
    sendJson(400, ['ok' => false, 'error' => 'Érvénytelen vagy túl nagy játékállás adat.']);
}

try {
    $parsed = json_decode($stateJson, true, 32, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    sendJson(400, ['ok' => false, 'error' => 'A játékállás nem érvényes JSON.']);
}

if (!is_array($parsed) || !isset($parsed['currentLevelId'], $parsed['elapsedTime'])) {
    sendJson(400, ['ok' => false, 'error' => 'Hiányzó játékállás mezők.']);
}

$levelId = (int) $parsed['currentLevelId'];
$elapsedTime = (float) $parsed['elapsedTime'];
if ($levelId < 1 || $levelId > 3 || $elapsedTime < 0) {
    sendJson(400, ['ok' => false, 'error' => 'Érvénytelen mentési értékek.']);
}

$parsed['playerName'] = (string) ($_SESSION['username'] ?? $parsed['playerName'] ?? 'Diszpécser');
$cleanStateJson = json_encode($parsed, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

$stmt = $pdo->prepare(
    'INSERT INTO saved_states (user_id, level_id, state_json, updated_at)
     VALUES (:userId, :levelId, :stateJson, CURRENT_TIMESTAMP)
     ON CONFLICT(user_id) DO UPDATE SET
        level_id = excluded.level_id,
        state_json = excluded.state_json,
        updated_at = CURRENT_TIMESTAMP'
);
$stmt->execute([
    ':userId' => $userId,
    ':levelId' => $levelId,
    ':stateJson' => $cleanStateJson,
]);

sendJson(200, ['ok' => true, 'message' => 'Játékállás sikeresen elmentve a szerverre!']);