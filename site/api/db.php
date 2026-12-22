<?php
/* The database: MySQL (MariaDB), one set of tables shared by all clients. Rules and the list of tables: AGENT.md.
   Its name and password are in config.php in the private folder, never in the website folder (see config.example.php).
   On first use the tables are made, and everything from the older vanathar.db (SQLite) is copied in and compared.
   vanathar.db itself is only read. Opening this file directly shows nothing. */
declare(strict_types=1);
require_once __DIR__ . '/common.php';

const SCHEMA = '2';
const TABLES = [
    'settings' => 'name VARCHAR(60) PRIMARY KEY, value TEXT NOT NULL',
    'clients' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, kind VARCHAR(20) NOT NULL DEFAULT 'other', active TINYINT(1) NOT NULL DEFAULT 1, KEY (name)",
    'users' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, login VARCHAR(100) NOT NULL UNIQUE, email VARCHAR(200) NOT NULL DEFAULT '', name VARCHAR(80) NOT NULL,
        role ENUM('client','team','admin') NOT NULL, client_id INT UNSIGNED NULL, pass_hash VARCHAR(255) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1,
        KEY (email), FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE, CONSTRAINT client_has_client CHECK ((role = 'client') = (client_id IS NOT NULL))",
    'password_resets' => 'code_hash CHAR(64) PRIMARY KEY, user_id INT UNSIGNED NOT NULL, ends DATETIME NOT NULL, used TINYINT(1) NOT NULL DEFAULT 0, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE',
    'client_metrics' => 'client_id INT UNSIGNED NOT NULL, name VARCHAR(60) NOT NULL, spot TINYINT UNSIGNED NOT NULL, PRIMARY KEY (client_id, name), FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE',
    'metric_names' => 'client_id INT UNSIGNED NOT NULL, written VARCHAR(60) NOT NULL, name VARCHAR(60) NOT NULL, PRIMARY KEY (client_id, written), FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE',
    'reports' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id INT UNSIGNED NOT NULL, month CHAR(7) NOT NULL, state ENUM('reading','review','published') NOT NULL DEFAULT 'published',
        file_type VARCHAR(4) NOT NULL DEFAULT '', file_name VARCHAR(150) NOT NULL DEFAULT '', page_count SMALLINT UNSIGNED NOT NULL DEFAULT 0, read_to SMALLINT UNSIGNED NOT NULL DEFAULT 0, summary VARCHAR(1200) NOT NULL DEFAULT '',
        uploaded_by VARCHAR(80) NOT NULL DEFAULT '', published_by VARCHAR(80) NOT NULL DEFAULT '', published_at DATETIME NULL, UNIQUE (client_id, month), KEY (state), FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE",
    'places' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, report_id INT UNSIGNED NOT NULL, spot SMALLINT UNSIGNED NOT NULL, name VARCHAR(80) NOT NULL, kind VARCHAR(20) NOT NULL, next VARCHAR(300) NOT NULL DEFAULT '',
        UNIQUE (report_id, name), FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE",
    'metrics' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, place_id INT UNSIGNED NOT NULL, name VARCHAR(60) NOT NULL, value DECIMAL(16,2) NOT NULL, unit VARCHAR(3) NOT NULL DEFAULT '', page SMALLINT UNSIGNED NULL,
        words VARCHAR(400) NOT NULL DEFAULT '', read_value DECIMAL(16,2) NULL, state ENUM('ok','review','corrected') NOT NULL DEFAULT 'ok', note VARCHAR(200) NOT NULL DEFAULT '', UNIQUE (place_id, name), FOREIGN KEY (place_id) REFERENCES places(id) ON DELETE CASCADE",
    'chunks' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, report_id INT UNSIGNED NOT NULL, page SMALLINT UNSIGNED NOT NULL, heading VARCHAR(150) NOT NULL, body TEXT NOT NULL, FULLTEXT (heading, body), KEY (report_id, page), FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE',
    'changes' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL, user_id INT UNSIGNED NULL, who VARCHAR(80) NOT NULL, client_id INT UNSIGNED NULL, via VARCHAR(10) NOT NULL, what VARCHAR(250) NOT NULL, old_value TEXT NULL, new_value TEXT NULL,
        KEY (client_id, id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL, FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL",
    'chat_messages' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, client_id INT UNSIGNED NULL, from_ai TINYINT(1) NOT NULL, body TEXT NOT NULL, at DATETIME NOT NULL, KEY (user_id, client_id, id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE',
    'pending_actions' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, client_id INT UNSIGNED NOT NULL, tool VARCHAR(30) NOT NULL, args TEXT NOT NULL, what VARCHAR(250) NOT NULL, old_value TEXT NULL, new_value TEXT NOT NULL, ends DATETIME NOT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE',
    'ai_answers' => 'request_hash CHAR(64) PRIMARY KEY, client_id INT UNSIGNED NULL, answer MEDIUMTEXT NOT NULL, at DATETIME NOT NULL, FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE',
    'ai_usage' => 'day DATE NOT NULL, area VARCHAR(10) NOT NULL, model VARCHAR(60) NOT NULL, requests INT UNSIGNED NOT NULL DEFAULT 0, tokens INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (day, area, model)',
    'visits' => 'client_id INT UNSIGNED NOT NULL, day DATE NOT NULL, phone INT UNSIGNED NOT NULL, computer INT UNSIGNED NOT NULL, enquiries INT UNSIGNED NOT NULL, PRIMARY KEY (client_id, day), FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE',
    'pages' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, report_id INT UNSIGNED NOT NULL, place VARCHAR(80) NOT NULL, width INT UNSIGNED NOT NULL, height INT UNSIGNED NOT NULL, FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE',
    'requests' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id INT UNSIGNED NOT NULL, kind VARCHAR(20) NOT NULL, body TEXT NOT NULL, day DATE NOT NULL, done TINYINT(1) NOT NULL DEFAULT 0, FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE',
    'posts' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE, title VARCHAR(120) NOT NULL, body MEDIUMTEXT NOT NULL, day DATE NOT NULL, KEY (day)',
    'wins' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, about VARCHAR(80) NOT NULL, body VARCHAR(400) NOT NULL',
];

function db(): PDO {
    static $db;
    if ($db) return $db;
    $c = config();
    if (empty($c['DB_NAME'])) throw new PDOException('config.php is missing');
    $new = new PDO(($c['DB_DSN'] ?? 'mysql:host=127.0.0.1') . ";dbname=$c[DB_NAME];charset=utf8mb4", $c['DB_USER'], $c['DB_PASSWORD'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5,
    ]);
    $new->exec("SET sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION', time_zone = '+05:30'");
    try { $ready = $new->query("SELECT value FROM settings WHERE name = 'schema'")->fetchColumn(); }
    catch (PDOException $e) { if ($e->getCode() !== '42S02') throw $e; $ready = false; }
    if ($ready !== SCHEMA) install($new);
    return $db = $new;
}

function run(string $sql, array $values = []): PDOStatement {
    $q = db()->prepare($sql);
    $q->execute($values);
    return $q;
}

/* Runs the job completely or not at all. */
function all_or_nothing(callable $job): mixed {
    if (db()->inTransaction()) return $job();
    db()->beginTransaction();
    try { $r = $job(); db()->commit(); return $r; }
    catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
}

function setting(string $name, ?string $value = null): string {
    if ($value !== null) run('INSERT INTO settings VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$name, $value]);
    return $value ?? (string) (run('SELECT value FROM settings WHERE name = ?', [$name])->fetchColumn() ?: '');
}

/* ---------- First use ---------- */

function install(PDO $db): void {
    if ($db->query("SELECT GET_LOCK('vanathar-install', 20)")->fetchColumn() !== 1) throw new PDOException('Another install is running');
    try {
        foreach (TABLES as $name => $columns) $db->exec("CREATE TABLE IF NOT EXISTS $name ($columns) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if ($db->query("SELECT value FROM settings WHERE name = 'schema'")->fetchColumn() === SCHEMA) return; // someone else just did it
        $db->beginTransaction();
        try {
            $old = private_dir() . '/vanathar.db';
            if (is_file($old)) copy_old($old, $db);
            $db->exec("INSERT INTO settings VALUES ('schema', '" . SCHEMA . "')");
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    } finally { $db->query("SELECT RELEASE_LOCK('vanathar-install')"); }
}

/* Copies every row of the older database, then reads it back and compares. One difference and nothing is kept. */
function copy_old(string $file, PDO $db): void {
    $old = new PDO("sqlite:$file", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]);
    $has = array_column($old->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(), 'name');
    $rows = fn(string $t): array => in_array($t, $has, true) ? $old->query("SELECT * FROM $t")->fetchAll() : [];
    $add = function (string $table, array $row) use ($db): int {
        $db->prepare("INSERT INTO $table (" . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return (int) $db->lastInsertId();
    };
    $same = function (string $table, array $want, string $sql) use ($db): void {
        $line = fn(array $r): string => json_encode(array_map(fn($v) => $v === null ? null : (is_numeric($v) ? (string) ($v + 0) : (string) $v), array_values($r)), JSON_UNESCAPED_UNICODE);
        [$a, $b] = [array_map($line, $want), array_map($line, $db->query($sql)->fetchAll())];
        sort($a); sort($b);
        if ($a !== $b) throw new PDOException("Copy of $table is not the same");
    };

    $clients = $rows('clients');
    foreach ($clients as $c) {
        $add('clients', ['id' => $c['id'], 'name' => $c['name'], 'active' => 1]);
        $add('users', ['login' => $c['login'], 'email' => $c['email'] ?? '', 'name' => $c['name'], 'role' => 'client', 'client_id' => $c['id'], 'pass_hash' => $c['pass_hash'], 'active' => $c['active']]);
    }
    $same('clients', array_map(fn($c) => [$c['id'], $c['login'], $c['name'], $c['pass_hash'], $c['active'], $c['email'] ?? ''], $clients), "SELECT c.id, u.login, c.name, u.pass_hash, u.active, u.email FROM clients c JOIN users u ON u.client_id = c.id");

    foreach (['visits' => 'client_id, day, phone, computer, enquiries', 'reports' => 'id, client_id, month', 'pages' => 'id, report_id, place, width, height', 'requests' => 'id, client_id, kind, body, day, done', 'posts' => 'id, slug, title, body, day', 'wins' => 'id, name, about, body'] as $table => $columns) {
        $names = explode(', ', $columns);
        $list = array_map(fn($r) => array_merge(array_flip($names), array_intersect_key($r, array_flip($names))), $rows($table));
        foreach ($list as $r) $add($table, $r);
        $same($table, $list, "SELECT $columns FROM $table");
    }
    $files = getenv('VANATHAR_FILES') ?: private_dir() . '/vanathar-files';
    $flat = [];
    foreach ($rows('places') as $p) {
        $id = $add('places', ['report_id' => $p['report_id'], 'spot' => $p['spot'], 'name' => $p['name'], 'kind' => $p['kind'], 'next' => $p['next']]);
        foreach (['views', 'engagement', 'visits', 'followers', 'enquiries', 'spend'] as $n) if ($p[$n] !== null) {
            $add('metrics', ['place_id' => $id, 'name' => $n, 'value' => $p[$n], 'unit' => $n === 'spend' ? '₹' : '']);
            $flat[] = [$p['report_id'], $p['spot'], $p['name'], $p['kind'], $p['next'], $n, $p[$n]];
        }
    }
    $same('places', $flat, 'SELECT p.report_id, p.spot, p.name, p.kind, p.next, m.name AS metric, m.value FROM places p JOIN metrics m ON m.place_id = p.id');
    foreach ($rows('reports') as $r) if (is_file("$files/r$r[id].pdf")) $db->prepare("UPDATE reports SET file_type = 'pdf' WHERE id = ?")->execute([$r['id']]);
    // a client is the kind of place its newest report mostly shows
    $db->exec('UPDATE clients c SET kind = COALESCE((SELECT p.kind FROM places p JOIN reports r ON r.id = p.report_id WHERE r.client_id = c.id GROUP BY p.kind ORDER BY COUNT(*) DESC, p.kind LIMIT 1), c.kind)');
}
