<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $path = (string) config('db_path', LK_DIR . '/data/kristall.sqlite');
    $pdo = new PDO('sqlite:' . $path, options: [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version < 1) migrate($pdo);
    if ($version < 2) upgrade_v2($pdo);
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function migrate(PDO $pdo): void
{
    $pdo->exec('BEGIN IMMEDIATE');
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() >= 1) {
        $pdo->exec('COMMIT');
        return;
    }
    foreach ([
        "CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, phone TEXT NOT NULL DEFAULT '',
            telegram_chat_id TEXT, feed_token TEXT NOT NULL UNIQUE, role TEXT NOT NULL DEFAULT 'agent', is_active INTEGER NOT NULL DEFAULT 1)",
        "CREATE TABLE login_codes (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id), code TEXT NOT NULL,
            channel TEXT NOT NULL, expires_at INTEGER NOT NULL, used INTEGER NOT NULL DEFAULT 0, attempts INTEGER NOT NULL DEFAULT 0)",
        "CREATE TABLE sessions (token TEXT PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id), expires_at INTEGER NOT NULL, flash TEXT)",
        "CREATE TABLE objects (id INTEGER PRIMARY KEY AUTOINCREMENT, type TEXT NOT NULL, deal TEXT NOT NULL, status TEXT NOT NULL,
            locality TEXT NOT NULL DEFAULT '', district TEXT NOT NULL DEFAULT '', address TEXT NOT NULL DEFAULT '',
            price INTEGER, area REAL, lot_area REAL, rooms INTEGER, floor INTEGER, floors INTEGER,
            description TEXT NOT NULL DEFAULT '', data_json TEXT NOT NULL DEFAULT '{}', export_yandex INTEGER NOT NULL DEFAULT 1,
            agent_id INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL, updated_at TEXT NOT NULL)",
        "CREATE TABLE object_photos (id INTEGER PRIMARY KEY, object_id INTEGER NOT NULL REFERENCES objects(id), path TEXT NOT NULL, sort_order INTEGER NOT NULL)",
        "CREATE TABLE rate_limits (name TEXT NOT NULL, at INTEGER NOT NULL)",
        "CREATE INDEX rate_limits_name ON rate_limits(name, at)",
        "CREATE TABLE settings (name TEXT PRIMARY KEY, value TEXT NOT NULL)",
    ] as $sql) {
        $pdo->exec($sql);
    }
    $insert = $pdo->prepare('INSERT OR IGNORE INTO users (name, email, phone, feed_token, role) VALUES (?, ?, ?, ?, ?)');
    foreach ((array) config('seed_users', []) as $u) {
        $email = strtolower(trim((string) ($u['email'] ?? '')));
        if ($email === '') continue;
        $insert->execute([$u['name'] ?? $email, $email, $u['phone'] ?? '', bin2hex(random_bytes(16)), ($u['role'] ?? '') === 'admin' ? 'admin' : 'agent']);
    }
    // без сотрудников версию не фиксируем: после заполнения конфига база создастся заново
    if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        $pdo->exec('ROLLBACK');
        http_response_code(503);
        exit('Заполните seed_users в lk/config.local.php.');
    }
    $pdo->exec('PRAGMA user_version = 1');
    $pdo->exec('COMMIT');
}

// коды сотрудников для имён фидов (yandex_<код>.xml); меняются в разделе «Сотрудники»
const STAFF_CODES = ['79114000580' => 'vvf', '79217268530' => 'prav', '79217260226' => 'svy'];

function upgrade_v2(PDO $pdo): void
{
    $pdo->exec('BEGIN IMMEDIATE');
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() >= 2) {
        $pdo->exec('COMMIT');
        return;
    }
    $pdo->exec("ALTER TABLE users ADD COLUMN code TEXT NOT NULL DEFAULT ''");
    $pdo->exec('ALTER TABLE objects ADD COLUMN external_id TEXT');
    $pdo->exec('CREATE UNIQUE INDEX objects_external ON objects(external_id)');
    $update = $pdo->prepare('UPDATE users SET code = ? WHERE id = ?');
    $taken = [];
    foreach ($pdo->query('SELECT id, phone FROM users ORDER BY id')->fetchAll() as $u) {
        $code = STAFF_CODES[preg_replace('~\D~', '', $u['phone'])] ?? 'u' . $u['id'];
        if (isset($taken[$code])) $code = 'u' . $u['id'];
        $taken[$code] = true;
        $update->execute([$code, $u['id']]);
    }
    $pdo->exec('CREATE UNIQUE INDEX users_code ON users(code) WHERE code != \'\'');
    $pdo->exec('PRAGMA user_version = 2');
    $pdo->exec('COMMIT');
}

/** Свободный код для нового сотрудника */
function free_code(int $userId): string
{
    $code = 'u' . $userId;
    while (q('SELECT 1 FROM users WHERE code = ? AND id != ?', [$code, $userId])->fetchColumn()) $code .= 'x';
    return $code;
}

function setting(string $name): string
{
    return (string) q('SELECT value FROM settings WHERE name = ?', [$name])->fetchColumn();
}

/** Не больше $max событий $name за $window секунд; при успехе событие записывается */
function rate_limit(string $name, int $max, int $window): bool
{
    db()->exec('BEGIN IMMEDIATE');
    q('DELETE FROM rate_limits WHERE at < ?', [time() - 86400]);
    $count = (int) q('SELECT COUNT(*) FROM rate_limits WHERE name = ? AND at > ?', [$name, time() - $window])->fetchColumn();
    if ($count < $max) q('INSERT INTO rate_limits (name, at) VALUES (?, ?)', [$name, time()]);
    db()->exec('COMMIT');
    return $count < $max;
}
