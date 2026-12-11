<?php
declare (strict_types = 1);

header("Content-Type: application/json; charset=UTF-8");
header("X-content-type-Options: nosniff");

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "httponly" => true,
        "samesite" => "lax"
    ]);
    session_start();
}

function sendJson(int $statusCode, array $payLoad): never {
    http_response_code($statusCode);
    echo json_encode($payLoad, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function requireMethod(string ...$allowedMethods): string {
    $method = $_SERVER["REQUEST_METHOD"] ?? "GET";
    if (!in_array($method, $allowedMethods, true)) {
        header("Allow: " . implode(', ', $allowedMethods));
        sendJson(405, ["ok" => false, "error" => "Nem engedélyezett http method."]);
    }
    return $method;
}

function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    try {
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        sendJson(400, ['ok' => false, 'error' => 'Érvénytelen JSON formátum.']);
    }
    return is_array($data) ? $data : [];
}

function requireAuth(): int
{
    if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id'])) {
        sendJson(401, ['ok' => false, 'error' => 'Bejelentkezés szükséges a művelethez.']);
    }
    return $_SESSION['user_id'];
}

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function getDb(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dataDir = dirname(__DIR__) . '/data';
    if (!is_dir($dataDir) && !mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
        sendJson(500, ['ok' => false, 'error' => 'Adatbázis könyvtár nem hozható létre.']);
    }

    $dbPath = $dataDir . '/railway.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON;');

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS scoreboard (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL,
            dispatcher_name TEXT NOT NULL,
            level_id INTEGER NOT NULL,
            level_name TEXT NOT NULL,
            raw_time REAL NOT NULL,
            formatted_time TEXT NOT NULL,
            fails INTEGER NOT NULL,
            played_at TEXT NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        );"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS saved_states (
            user_id INTEGER PRIMARY KEY,
            level_id INTEGER NOT NULL,
            state_json TEXT NOT NULL,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );"
    );

    return $pdo;
}