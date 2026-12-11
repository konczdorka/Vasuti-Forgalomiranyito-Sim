<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
$method = requireMethod('GET', 'POST');
$pdo = getDb();

$levelNames = [
    1 => '1. szint: Kitérő vágány jelzőkkel (Könnyű)',
    2 => '2. szint: Rendező-pályaudvar (Közepes)',
    3 => '3. szint: Fejpályaudvari csúcsforgalom (Nehéz)',
];

if ($method === 'GET') {
    $levelFilter = isset($_GET['levelId']) ? (int) $_GET['levelId'] : 0;

    if ($levelFilter > 0 && isset($levelNames[$levelFilter])) {
        $stmt = $pdo->prepare(
            'SELECT id, dispatcher_name, level_id, level_name, raw_time, formatted_time, fails, played_at
             FROM scoreboard
             WHERE level_id = :levelId
             ORDER BY fails ASC, raw_time ASC
             LIMIT 25'
        );
        $stmt->execute([':levelId' => $levelFilter]);
    } else {
        $stmt = $pdo->query(
            'SELECT id, dispatcher_name, level_id, level_name, raw_time, formatted_time, fails, played_at
             FROM scoreboard
             ORDER BY level_id ASC, fails ASC, raw_time ASC
             LIMIT 50'
        );
    }

    $entries = array_map(static fn(array $row): array => [
        'id' => (int) $row['id'],
        'name' => escapeHtml((string) $row['dispatcher_name']),
        'levelId' => (int) $row['level_id'],
        'level' => escapeHtml((string) $row['level_name']),
        'rawTime' => (float) $row['raw_time'],
        'time' => escapeHtml((string) $row['formatted_time']),
        'fails' => (int) $row['fails'],
        'date' => escapeHtml((string) $row['played_at']),
    ], $stmt->fetchAll());

    sendJson(200, ['ok' => true, 'entries' => $entries]);
}

//POST uj
$data = getJsonBody();
$levelId = (int) ($data['levelId'] ?? 0);
$rawTime = isset($data['rawTime']) && is_numeric($data['rawTime']) ? (float) $data['rawTime'] : -1.0;
$fails = isset($data['fails']) && is_numeric($data['fails']) ? (int) $data['fails'] : -1;

$dispatcherName = isset($_SESSION['username'])
    ? (string) $_SESSION['username']
    : trim((string) ($data['name'] ?? ''));

$userId = isset($_SESSION['user_id']) && is_int($_SESSION['user_id']) ? $_SESSION['user_id'] : null;

if (!isset($levelNames[$levelId])) {
    sendJson(400, ['ok' => false, 'error' => 'Érvénytelen pálya azonosító.']);
}
if ($rawTime < 0 || $rawTime > 86400) {
    sendJson(400, ['ok' => false, 'error' => 'Érvénytelen menetidő.']);
}
if ($fails < 0 || $fails > 100) {
    sendJson(400, ['ok' => false, 'error' => 'Érvénytelen hibaszám.']);
}
if (!preg_match('/^[a-zA-Z0-9áéíóöőúüűÁÉÍÓÖŐÚÜŰ _-]{1,24}$/u', $dispatcherName)) {
    sendJson(400, ['ok' => false, 'error' => 'Érvénytelen diszpécsernév.']);
}

$totalSeconds = (int) floor($rawTime);
$formattedTime = sprintf('%02d:%02d', intdiv($totalSeconds, 60), $totalSeconds % 60);
$playedAt = date('Y. m. d.');

$stmt = $pdo->prepare(
    'INSERT INTO scoreboard (user_id, dispatcher_name, level_id, level_name, raw_time, formatted_time, fails, played_at)
     VALUES (:userId, :name, :levelId, :levelName, :rawTime, :formattedTime, :fails, :playedAt)'
);
$stmt->execute([
    ':userId' => $userId,
    ':name' => $dispatcherName,
    ':levelId' => $levelId,
    ':levelName' => $levelNames[$levelId],
    ':rawTime' => $rawTime,
    ':formattedTime' => $formattedTime,
    ':fails' => $fails,
    ':playedAt' => $playedAt,
]);

sendJson(201, [
    'ok' => true,
    'message' => 'Eredmény sikeresen rögzítve a dicsőségkönyvben!',
]);