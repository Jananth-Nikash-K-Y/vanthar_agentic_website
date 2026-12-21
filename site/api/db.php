<?php
/* The client database: one SQLite file, one folder ABOVE the website folder, so it can never be downloaded.
   Rules and examples: AGENT.md. Opening this file directly shows nothing. */
declare(strict_types=1);

const SHOW_DAYS = 98; // the report shows up to 14 weeks

function db(): PDO {
    static $db;
    if ($db) return $db;
    $file = getenv('VANATHAR_DB') ?: __DIR__ . '/../../vanathar.db'; // VANATHAR_DB is for tests
    $db = new PDO("sqlite:$file", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    if ($file !== ':memory:') chmod($file, 0600);
    $db->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 3000;
        CREATE TABLE IF NOT EXISTS clients (
            id INTEGER PRIMARY KEY,
            login TEXT NOT NULL UNIQUE COLLATE NOCASE,
            name TEXT NOT NULL,
            pass_hash TEXT NOT NULL,
            active INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE IF NOT EXISTS visits (
            client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
            day TEXT NOT NULL,
            phone INTEGER NOT NULL CHECK (phone >= 0),
            computer INTEGER NOT NULL CHECK (computer >= 0),
            enquiries INTEGER NOT NULL CHECK (enquiries >= 0),
            PRIMARY KEY (client_id, day)
        ) WITHOUT ROWID;');
    return $db;
}

function run(string $sql, array $values = []): PDOStatement {
    $q = db()->prepare($sql);
    $q->execute($values);
    return $q;
}

/* The client when the name and password fit and the login is switched on. A wrong name takes as long as a wrong password. */
function find_client(string $login, string $password): ?array {
    $c = run('SELECT id, name, pass_hash, active FROM clients WHERE login = ?', [$login])->fetch();
    $fits = password_verify($password, $c['pass_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
    return $c && $fits && $c['active'] ? $c : null;
}

/* The latest unbroken run of days, oldest first: a missing day is never shown as zero visits. */
function client_days(int $id): array {
    $rows = run('SELECT day, phone, computer, enquiries FROM visits WHERE client_id = ? ORDER BY day DESC LIMIT ' . SHOW_DAYS, [$id])->fetchAll();
    $keep = [];
    foreach ($rows as $r) {
        if ($keep && gmdate('Y-m-d', strtotime(end($keep)['day'] . ' UTC') - 86400) !== $r['day']) break;
        $keep[] = $r;
    }
    $keep = array_reverse($keep);
    return ['start' => $keep[0]['day'] ?? null] + array_map(fn($k) => array_map('intval', array_column($keep, $k)), ['phone' => 'phone', 'computer' => 'computer', 'enquiries' => 'enquiries']);
}

/* ---------- For the owner only: admin.php and tools/client.php ---------- */

function new_password(): string {
    $letters = 'abcdefghjkmnpqrstuvwxyz23456789'; // no l, 1, o or 0: easy to mix up
    return implode('-', array_map(fn() => implode('', array_map(fn() => $letters[random_int(0, strlen($letters) - 1)], range(1, 4))), range(1, 4)));
}

function client_id(string $login): int {
    return (int) run('SELECT id FROM clients WHERE login = ?', [$login])->fetchColumn() ?: throw new RuntimeException("No client called \"$login\".");
}

/* Both return the new password. It is shown once and only its scrambled form is kept. */
function add_client(string $login, string $name): string {
    $name = trim($name);
    if (!preg_match('/^[a-z0-9.-]{3,40}$/iD', $login) || $name === '' || mb_strlen($name) > 80) throw new RuntimeException('Give a name, and a login of 3 to 40 letters, numbers, dots or dashes.');
    if (run('SELECT 1 FROM clients WHERE login = ?', [$login])->fetchColumn()) throw new RuntimeException("\"$login\" is already there.");
    run('INSERT INTO clients (login, name, pass_hash) VALUES (?, ?, ?)', [$login, $name, password_hash($p = new_password(), PASSWORD_DEFAULT)]);
    return $p;
}

function reset_password(string $login): string {
    run('UPDATE clients SET pass_hash = ? WHERE id = ?', [password_hash($p = new_password(), PASSWORD_DEFAULT), client_id($login)]);
    return $p;
}

function set_active(string $login, bool $on): void {
    run('UPDATE clients SET active = ? WHERE id = ?', [(int) $on, client_id($login)]);
}

/* Reads every line before saving anything: one bad line and nothing changes. Returns the number of days. */
function import_days(string $login, string $csv): int {
    $id = client_id($login);
    $today = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    $rows = [];
    foreach (preg_split('/\R/', $csv) as $n => $line) {
        $r = array_map(fn($x) => trim($x, " \t\"\u{FEFF}"), explode(',', $line));
        if ($r === [''] || ($n === 0 && strtolower($r[0]) === 'day')) continue;
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $r[0]);
        if (count($r) !== 4 || !$day || $day->format('Y-m-d') !== $r[0] || $r[0] > $today || array_filter(array_slice($r, 1), fn($x) => !preg_match('/^\d{1,8}$/D', $x)))
            throw new RuntimeException('Line ' . ($n + 1) . ' is wrong. Each line needs: YYYY-MM-DD,phone,computer,enquiries, and no future days. Nothing was saved.');
        $rows[] = $r;
    }
    if (!$rows) throw new RuntimeException('There are no days in it. Nothing was saved.');
    db()->beginTransaction();
    foreach ($rows as [$day, $phone, $computer, $enquiries]) run('INSERT OR REPLACE INTO visits VALUES (?, ?, ?, ?, ?)', [$id, $day, (int) $phone, (int) $computer, (int) $enquiries]);
    db()->commit();
    return count($rows);
}

/* Every client, with the latest day and how many days in a row the report can show. */
function client_list(): array {
    return array_map(function ($c) {
        $d = client_days($c['id']);
        return ['login' => $c['login'], 'name' => $c['name'], 'active' => (bool) $c['active'], 'last' => $d['start'] ? gmdate('Y-m-d', strtotime($d['start'] . ' UTC') + 86400 * (count($d['phone']) - 1)) : null, 'days' => count($d['phone'])];
    }, run('SELECT id, login, name, active FROM clients ORDER BY name COLLATE NOCASE')->fetchAll());
}
