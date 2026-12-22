<?php
/* The client database: one SQLite file, one folder ABOVE the website folder, so it can never be downloaded.
   Rules and examples: AGENT.md. Opening this file directly shows nothing. */
declare(strict_types=1);

const SHOW_DAYS = 98; // the report shows up to 14 weeks
const KINDS = ['school', 'college', 'clinic', 'shop', 'jeweller', 'workshop', 'other'];
const ASKS = ['idea', 'better', 'problem']; // what a client can send us
const NUMBERS = ['views', 'engagement', 'visits', 'followers', 'enquiries', 'spend'];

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
        ) WITHOUT ROWID;
        CREATE TABLE IF NOT EXISTS reports (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
            month TEXT NOT NULL,
            UNIQUE (client_id, month)
        );
        CREATE TABLE IF NOT EXISTS places (
            report_id INTEGER NOT NULL REFERENCES reports(id) ON DELETE CASCADE,
            spot INTEGER NOT NULL,
            name TEXT NOT NULL,
            kind TEXT NOT NULL,
            views INTEGER, engagement INTEGER, visits INTEGER, followers INTEGER, enquiries INTEGER, spend INTEGER,
            next TEXT NOT NULL,
            PRIMARY KEY (report_id, spot)
        ) WITHOUT ROWID;
        CREATE TABLE IF NOT EXISTS posts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            body TEXT NOT NULL,
            day TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS pages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            report_id INTEGER NOT NULL REFERENCES reports(id) ON DELETE CASCADE,
            place TEXT NOT NULL COLLATE NOCASE,
            width INTEGER NOT NULL,
            height INTEGER NOT NULL
        );
        CREATE TABLE IF NOT EXISTS requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
            kind TEXT NOT NULL,
            body TEXT NOT NULL,
            day TEXT NOT NULL,
            done INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS wins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            about TEXT NOT NULL,
            body TEXT NOT NULL
        );');
    // databases made before R1.5 have no email column
    if (!in_array('email', array_column($db->query('PRAGMA table_info(clients)')->fetchAll(), 'name'), true)) $db->exec("ALTER TABLE clients ADD COLUMN email TEXT NOT NULL DEFAULT ''");
    return $db;
}

function run(string $sql, array $values = []): PDOStatement {
    $q = db()->prepare($sql);
    $q->execute($values);
    return $q;
}

function today(): string {
    return (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
}

function real_day(string $day): bool {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
    return $d && $d->format('Y-m-d') === $day;
}

/* Report PDFs (r12.pdf), report pages (g3.jpg) and blog photos (p7.jpg) also live ABOVE the website folder; only PHP hands them out. */
function stored(string $name): string {
    $dir = getenv('VANATHAR_FILES') ?: __DIR__ . '/../../vanathar-files';
    if (!is_dir($dir)) mkdir($dir, 0700);
    return "$dir/$name";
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

/* Every monthly report of one client, newest first. A number that wasn't typed is null and is never shown as 0. */
function client_reports(int $id): array {
    return array_map(fn($r) => [
        'id' => $r['id'], 'month' => $r['month'], 'pdf' => is_file(stored("r$r[id].pdf")),
        'places' => run('SELECT name, kind, ' . implode(', ', NUMBERS) . ', next FROM places WHERE report_id = ? ORDER BY spot', [$r['id']])->fetchAll(),
        'pages' => run('SELECT id, place, width, height FROM pages WHERE report_id = ? ORDER BY id', [$r['id']])->fetchAll(),
    ], run('SELECT id, month FROM reports WHERE client_id = ? ORDER BY month DESC', [$id])->fetchAll());
}

/* What one client sent us, newest first. */
function client_requests(int $id): array {
    return run('SELECT kind, body, day, done FROM requests WHERE client_id = ? ORDER BY id DESC LIMIT 50', [$id])->fetchAll();
}

function add_request(int $id, string $kind, string $body): void {
    $body = trim($body);
    if (!in_array($kind, ASKS, true)) throw new RuntimeException('Choose what it is about.');
    if ($body === '' || mb_strlen($body) > 1000) throw new RuntimeException('Write your message, up to 1,000 letters.');
    if (run('SELECT COUNT(*) FROM requests WHERE client_id = ? AND day = ?', [$id, today()])->fetchColumn() >= 10) throw new RuntimeException('That\'s a lot for one day. Please send us the rest on WhatsApp.');
    run('INSERT INTO requests (client_id, kind, body, day) VALUES (?, ?, ?, ?)', [$id, $kind, $body, today()]);
}

/* Clients we may show on the website, with what we achieved for them. */
function win_list(): array {
    return run('SELECT id, name, about, body FROM wins ORDER BY id DESC')->fetchAll();
}

/* A picture's file, sent to the browser. The caller has checked that this person may see it. */
function send_jpeg(string $name): never {
    if (!is_file(stored($name))) reply(404, ['error' => 'That page isn\'t here.']);
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize(stored($name)));
    readfile(stored($name));
    exit;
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
    $rows = [];
    foreach (preg_split('/\R/', $csv) as $n => $line) {
        $r = array_map(fn($x) => trim($x, " \t\"\u{FEFF}"), explode(',', $line));
        if ($r === [''] || ($n === 0 && strtolower($r[0]) === 'day')) continue;
        if (count($r) !== 4 || !real_day($r[0]) || $r[0] > today() || array_filter(array_slice($r, 1), fn($x) => !preg_match('/^\d{1,8}$/D', $x)))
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
        return ['login' => $c['login'], 'name' => $c['name'], 'email' => $c['email'], 'active' => (bool) $c['active'], 'last' => $d['start'] ? gmdate('Y-m-d', strtotime($d['start'] . ' UTC') + 86400 * (count($d['phone']) - 1)) : null, 'days' => count($d['phone']), 'reports' => client_reports($c['id'])];
    }, run('SELECT id, login, name, email, active FROM clients ORDER BY name COLLATE NOCASE')->fetchAll());
}

function report_id(string $login, string $month): int {
    return (int) run('SELECT id FROM reports WHERE client_id = ? AND month = ?', [client_id($login), $month])->fetchColumn() ?: throw new RuntimeException('Save the report first.');
}

/* Saves one month for a client, or replaces it. Everything is checked before anything is saved. */
function save_report(string $login, string $month, array $places): void {
    $id = client_id($login);
    if (!preg_match('/^\d{4}-\d\d$/D', $month) || !real_day("$month-01") || "$month-01" > today()) throw new RuntimeException('Choose a month that has started.');
    if (!$places || count($places) > 30 || !array_is_list($places)) throw new RuntimeException('Add between 1 and 30 places.');
    $rows = $seen = [];
    foreach ($places as $p) {
        $text = fn(string $k): string => is_array($p) && is_string($p[$k] ?? null) ? trim($p[$k]) : '';
        $name = $text('name');
        if ($name === '' || mb_strlen($name) > 80) throw new RuntimeException('Every place needs a name of up to 80 letters.');
        if (in_array(mb_strtolower($name), $seen, true)) throw new RuntimeException("\"$name\" is there twice.");
        $seen[] = mb_strtolower($name);
        if (!in_array($text('kind'), KINDS, true)) throw new RuntimeException("Choose what kind of place \"$name\" is.");
        if (mb_strlen($text('next')) > 300) throw new RuntimeException("The next step for \"$name\" is too long. Use up to 300 letters.");
        $numbers = array_map($text, NUMBERS);
        if (array_filter($numbers, fn($n) => !preg_match('/^\d{0,10}$/D', $n))) throw new RuntimeException("The numbers for \"$name\" must be whole numbers, like 32876.");
        if (implode('', $numbers) === '') throw new RuntimeException("Type at least one number for \"$name\".");
        $rows[] = [$name, $text('kind'), ...array_map(fn($n) => $n === '' ? null : (int) $n, $numbers), $text('next')];
    }
    db()->beginTransaction();
    run('INSERT OR IGNORE INTO reports (client_id, month) VALUES (?, ?)', [$id, $month]);
    $report = report_id($login, $month);
    run('DELETE FROM places WHERE report_id = ?', [$report]);
    foreach ($rows as $spot => $row) run('INSERT INTO places VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$report, $spot, ...$row]);
    db()->commit();
}

function delete_report(string $login, string $month): void {
    $id = report_id($login, $month);
    foreach (run('SELECT id FROM pages WHERE report_id = ?', [$id])->fetchAll() as $p) @unlink(stored("g$p[id].jpg"));
    run('DELETE FROM reports WHERE id = ?', [$id]);
    foreach (['pdf', 'part'] as $end) @unlink(stored("r$id.$end"));
}

/* A big PDF arrives in small pieces, in order, so the host's upload limit doesn't matter. The old PDF stays until the new one is complete. */
function add_pdf_piece(string $login, string $month, int $at, string $bytes, bool $last): void {
    $id = report_id($login, $month);
    $part = stored("r$id.part");
    if ($at === 0 && !str_starts_with($bytes, '%PDF-')) throw new RuntimeException('That file isn\'t a PDF.');
    clearstatcache();
    if ($bytes === '' || $at !== 0 && (!is_file($part) || filesize($part) !== $at)) throw new RuntimeException('The upload broke off. Please choose the PDF again.');
    if ($at + strlen($bytes) > 80 * 1024 * 1024) { @unlink($part); throw new RuntimeException('That PDF is too big. Use one up to 80 MB.'); }
    if (file_put_contents($part, $bytes, $at === 0 ? LOCK_EX : LOCK_EX | FILE_APPEND) !== strlen($bytes)) throw new RuntimeException('The server couldn\'t keep the PDF. Its storage may be full.');
    if ($last) rename($part, stored("r$id.pdf"));
}

/* One page of a report as a picture. It is shown under the place it belongs to. */
function add_page(string $login, string $month, string $place, string $bytes): void {
    $id = report_id($login, $month);
    if (run('SELECT COUNT(*) FROM pages WHERE report_id = ?', [$id])->fetchColumn() >= 80) throw new RuntimeException('A report can have up to 80 pages.');
    [$width, $height] = jpeg_size($bytes);
    run('INSERT INTO pages (report_id, place, width, height) VALUES (?, ?, ?, ?)', [$id, trim($place), $width, $height]);
    $page = (int) db()->lastInsertId();
    try { keep_jpeg("g$page.jpg", $bytes); } catch (RuntimeException $e) { delete_page($page); throw $e; }
}

function delete_page(int $id): void {
    run('DELETE FROM pages WHERE id = ?', [$id]);
    @unlink(stored("g$id.jpg"));
}

/* Every client's requests: open ones first, then the newest. */
function request_list(): array {
    return run('SELECT r.id, c.name AS client, r.kind, r.body, r.day, r.done FROM requests r JOIN clients c ON c.id = r.client_id ORDER BY r.done, r.id DESC LIMIT 200')->fetchAll();
}

function set_done(int $id, bool $on): void {
    run('UPDATE requests SET done = ? WHERE id = ?', [(int) $on, $id]);
}

function add_win(string $name, string $about, string $body, bool $allowed): void {
    [$name, $about, $body] = array_map('trim', [$name, $about, $body]);
    if (!$allowed) throw new RuntimeException('Ask the client first. Everyone can see this on the website.');
    if ($name === '' || mb_strlen($name) > 80 || mb_strlen($about) > 80) throw new RuntimeException('Give the client\'s name, up to 80 letters.');
    if ($body === '' || mb_strlen($body) > 400) throw new RuntimeException('Write what you achieved, up to 400 letters.');
    run('INSERT INTO wins (name, about, body) VALUES (?, ?, ?)', [$name, $about, $body]);
}

function delete_win(int $id): void {
    run('DELETE FROM wins WHERE id = ?', [$id]);
}

function set_email(string $login, string $email): void {
    $email = trim($email);
    if ($email !== '' && (strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL))) throw new RuntimeException('That email address doesn\'t look right.');
    run('UPDATE clients SET email = ? WHERE id = ?', [$email, client_id($login)]);
}

/* Tells the client that a report is ready. The mail holds no numbers and no password, only the way to the login page. */
function mail_report(string $login, string $month): void {
    report_id($login, $month); // there must be one
    ['name' => $name, 'email' => $email] = run('SELECT name, email FROM clients WHERE id = ?', [client_id($login)])->fetch();
    if ($email === '') throw new RuntimeException('Save the client\'s email address first.');
    $when = (new DateTimeImmutable("$month-01"))->format('F Y');
    $text = "Hello $name,\n\nYour report for $when is ready.\n\nSee it here: https://vanathar.com/login\nYour login name: $login\n\nQuestions? Reply to this mail or message us on WhatsApp: +91 96298 66755\n\nVanaThar Digital\n";
    $sent = mail($email, "Your $when report is ready", $text, ['From' => 'VanaThar Digital <grow@vanathar.com>', 'Content-Type' => 'text/plain; charset=utf-8'], '-fgrow@vanathar.com');
    if (!$sent) throw new RuntimeException('The mail couldn\'t be sent. Please tell the client yourself.');
}

/* ---------- Blog: the same for everyone. A post with a later day waits until that day. ---------- */

function post_list(): array {
    return array_map(fn($p) => $p + ['photo' => is_file(stored("p$p[id].jpg"))], run('SELECT id, slug, title, body, day FROM posts ORDER BY day DESC, id DESC')->fetchAll());
}

/* Saves a new post (id 0) or changes one. The web address never changes afterwards, so shared links keep working. */
function save_post(int $id, string $title, string $body, string $day): int {
    [$title, $body] = [trim($title), trim($body)];
    if ($title === '' || mb_strlen($title) > 120) throw new RuntimeException('Give the post a title of up to 120 letters.');
    if ($body === '' || mb_strlen($body) > 20000) throw new RuntimeException('Write the post, up to 20,000 letters.');
    if (!real_day($day)) throw new RuntimeException('Choose a day for the post.');
    if ($id) {
        if (!run('SELECT 1 FROM posts WHERE id = ?', [$id])->fetchColumn()) throw new RuntimeException('That post is no longer there.');
        run('UPDATE posts SET title = ?, body = ?, day = ? WHERE id = ?', [$title, $body, $day, $id]);
        return $id;
    }
    $slug = $base = trim(substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-'), 0, 60), '-') ?: $day;
    for ($n = 2; run('SELECT 1 FROM posts WHERE slug = ?', [$slug])->fetchColumn(); $n++) $slug = "$base-$n";
    run('INSERT INTO posts (slug, title, body, day) VALUES (?, ?, ?, ?)', [$slug, $title, $body, $day]);
    return (int) db()->lastInsertId();
}

function delete_post(int $id): void {
    run('DELETE FROM posts WHERE id = ?', [$id]);
    @unlink(stored("p$id.jpg"));
}

function save_photo(int $id, string $bytes): void {
    if (!run('SELECT 1 FROM posts WHERE id = ?', [$id])->fetchColumn()) throw new RuntimeException('Save the post first.');
    jpeg_size($bytes);
    keep_jpeg("p$id.jpg", $bytes);
}

/* Width and height, or stops when it isn't a JPEG of up to 3 MB. */
function jpeg_size(string $bytes): array {
    $size = strlen($bytes) > 3 * 1024 * 1024 ? null : @getimagesizefromstring($bytes);
    if (($size[2] ?? 0) !== IMAGETYPE_JPEG) throw new RuntimeException('That photo can\'t be used. Try another one.');
    return [$size[0], $size[1]];
}

function keep_jpeg(string $name, string $bytes): void {
    if (file_put_contents(stored($name), $bytes, LOCK_EX) !== strlen($bytes)) throw new RuntimeException('The server couldn\'t keep the photo. Its storage may be full.');
}
