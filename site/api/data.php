<?php
/* Everything the pages read and save: clients, reports and their numbers, daily visits, messages and the blog.
   Used by client.php, team.php, admin.php, wins.php, blog.php and tools/client.php. Every change by the team goes into the change log. */
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/users.php';

const SHOW_DAYS = 98; // the website report shows up to 14 weeks
const KINDS = ['school', 'college', 'clinic', 'shop', 'jeweller', 'workshop', 'other'];
const ASKS = ['idea', 'better', 'problem']; // what a client can send us
const NUMBERS = ['views', 'engagement', 'visits', 'followers', 'enquiries', 'spend']; // the ones with their own wording; any other name is kept as written
const LABELS = ['enquiries' => 'Enquiries', 'spend' => 'Ad spend', 'views' => 'Views', 'followers' => 'Followers', 'engagement' => 'Likes and comments', 'visits' => 'Page visits']; // also the usual order
const PER_LIST = 25;
const MAX_FILE = 10 * 1024 * 1024;
const MAX_PAGES = 15;

function today(): string {
    return (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
}

function real_day(string $day): bool {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
    return $d && $d->format('Y-m-d') === $day;
}

function real_month(string $month): bool {
    return preg_match('/^\d{4}-\d\d$/D', $month) && real_day("$month-01") && "$month-01" <= today();
}

function month_before(string $month): string { return (new DateTimeImmutable("$month-01"))->modify('-1 month')->format('Y-m'); }
function month_name(string $month): string { return (new DateTimeImmutable("$month-01"))->format('F Y'); }

/* Report files (r12.pdf, r12.docx), report pages (g3.jpg) and blog photos (p7.jpg) live outside the website folder; only PHP hands them out. */
function stored(string $name): string {
    $dir = getenv('VANATHAR_FILES') ?: private_dir() . '/vanathar-files';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    return "$dir/$name";
}

function plain_number(string|int|float $v): int|float { $f = (float) $v; return $f == floor($f) && abs($f) < 1e15 ? (int) $f : $f; }

/* ---------- What a client sees ---------- */

/* The latest unbroken run of days, oldest first: a missing day is never shown as zero visits. */
function client_days(int $id): array {
    $keep = [];
    foreach (run('SELECT day, phone, computer, enquiries FROM visits WHERE client_id = ? ORDER BY day DESC LIMIT ' . SHOW_DAYS, [$id]) as $r) {
        if ($keep && gmdate('Y-m-d', strtotime(end($keep)['day'] . ' UTC') - 86400) !== $r['day']) break;
        $keep[] = $r;
    }
    $keep = array_reverse($keep);
    return ['start' => $keep[0]['day'] ?? null] + array_map(fn($k) => array_map('intval', array_column($keep, $k)), ['phone' => 'phone', 'computer' => 'computer', 'enquiries' => 'enquiries']);
}

/* The names of the numbers this client sees, in order. None chosen means all. */
function chosen_metrics(int $client): array {
    return array_column(run('SELECT name FROM client_metrics WHERE client_id = ? ORDER BY spot', [$client])->fetchAll(), 'name');
}

function sort_metrics(array $metrics, array $chosen): array {
    $order = array_flip($chosen ?: array_keys(LABELS));
    if ($chosen) $metrics = array_filter($metrics, fn($m) => isset($order[$m['name']]));
    usort($metrics, fn($a, $b) => ($order[$a['name']] ?? 99) <=> ($order[$b['name']] ?? 99) ?: strcmp($a['name'], $b['name']));
    return $metrics;
}

/* The places of one report with their numbers. A number that isn't in the report is simply not there; it is never shown as 0. */
function report_places(int $report, array $chosen = [], bool $all = false): array {
    $by = [];
    foreach (run('SELECT m.* FROM metrics m JOIN places p ON p.id = m.place_id WHERE p.report_id = ?', [$report]) as $m) {
        $one = ['name' => $m['name'], 'label' => LABELS[$m['name']] ?? $m['name'], 'value' => plain_number($m['value']), 'unit' => $m['unit'], 'page' => $m['page']];
        if ($all) $one += ['id' => $m['id'], 'words' => $m['words'], 'read' => $m['read_value'] === null ? null : plain_number($m['read_value']), 'state' => $m['state'], 'note' => $m['note']];
        $by[$m['place_id']][] = $one;
    }
    return array_map(fn($p) => ($all ? ['id' => $p['id']] : []) + ['name' => $p['name'], 'kind' => $p['kind'], 'next' => $p['next'], 'numbers' => sort_metrics($by[$p['id']] ?? [], $chosen)],
        run('SELECT id, name, kind, next FROM places WHERE report_id = ? ORDER BY spot, id', [$report])->fetchAll());
}

/* The months a client can open, newest first. */
function published_months(int $client): array {
    return array_column(run("SELECT month FROM reports WHERE client_id = ? AND state = 'published' ORDER BY month DESC", [$client])->fetchAll(), 'month');
}

/* One published month and the month before it, only for this client. */
function published_report(int $client, string $month): ?array {
    $one = function (string $m) use ($client): ?array {
        $r = run("SELECT id, month, summary, file_type FROM reports WHERE client_id = ? AND month = ? AND state = 'published'", [$client, $m])->fetch();
        if (!$r) return null;
        return ['id' => $r['id'], 'month' => $m, 'summary' => $r['summary'], 'file' => $r['file_type'] && is_file(stored("r$r[id].$r[file_type]")) ? $r['file_type'] : '', 'places' => report_places($r['id'], chosen_metrics($client))];
    };
    $now = $one($month);
    return $now ? ['now' => $now + ['pages' => run('SELECT id, place, width, height FROM pages WHERE report_id = ? ORDER BY id', [$now['id']])->fetchAll()], 'before' => $one(month_before($month))] : null;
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

/* A stored file, sent to the browser. The caller has checked that this person may see it. */
function send_file(string $name, string $type, string $as = '', bool $save = false): never {
    if (!is_file(stored($name))) reply(404, ['error' => 'That file isn\'t here.']);
    while (ob_get_level()) ob_end_clean();
    header("Content-Type: $type");
    header('Content-Length: ' . filesize(stored($name)));
    if ($as !== '') header('Content-Disposition: ' . ($save ? 'attachment' : 'inline') . "; filename=\"$as\"");
    if ($type !== 'application/pdf') header("Content-Security-Policy: default-src 'none'; sandbox"); // browsers' PDF viewers don't open inside a sandbox
    readfile(stored($name));
    exit;
}

function send_jpeg(string $name): never { send_file($name, 'image/jpeg'); }

function send_report(array $r): never {
    $docx = $r['file_type'] === 'docx';
    send_file($r['file_type'] === '' ? 'none' : "r$r[id].$r[file_type]", $docx ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' : 'application/pdf', "report-$r[month].$r[file_type]", $docx);
}

/* ---------- Clients, for the team ---------- */

function client_row(int $id): array {
    return run('SELECT id, name, kind, active FROM clients WHERE id = ?', [$id])->fetch() ?: throw new RuntimeException('That client isn\'t here.');
}

function team_clients(string $search, int $page): array {
    $like = '%' . addcslashes(trim($search), '%_\\') . '%';
    $where = 'FROM clients c WHERE (c.name LIKE ? OR EXISTS (SELECT 1 FROM users u WHERE u.client_id = c.id AND u.login LIKE ?))';
    $total = (int) run("SELECT COUNT(*) $where", [$like, $like])->fetchColumn();
    $page = max(1, min($page, (int) ceil($total / PER_LIST) ?: 1));
    return ['total' => $total, 'page' => $page, 'pages' => (int) ceil($total / PER_LIST) ?: 1, 'clients' => run("SELECT c.id, c.name, c.kind, c.active,
        (SELECT MAX(r.month) FROM reports r WHERE r.client_id = c.id AND r.state = 'published') AS latest,
        (SELECT COUNT(*) FROM reports r WHERE r.client_id = c.id AND r.state <> 'published') AS waiting,
        (SELECT COUNT(*) FROM requests q WHERE q.client_id = c.id AND q.done = 0) AS messages $where ORDER BY c.active DESC, c.name, c.id LIMIT " . PER_LIST . ' OFFSET ' . ($page - 1) * PER_LIST, [$like, $like])->fetchAll()];
}

function client_detail(int $id): array {
    $c = client_row($id);
    $used = array_column(run('SELECT DISTINCT m.name FROM metrics m JOIN places p ON p.id = m.place_id JOIN reports r ON r.id = p.report_id WHERE r.client_id = ?', [$id])->fetchAll(), 'name');
    $days = client_days($id);
    return $c + [
        'logins' => run('SELECT id, login, name, email, active FROM users WHERE client_id = ? ORDER BY id', [$id])->fetchAll(),
        'reports' => run('SELECT r.id, r.month, r.state, r.file_type, r.file_name, r.uploaded_by, r.published_by, r.published_at, (SELECT COUNT(*) FROM metrics m JOIN places p ON p.id = m.place_id WHERE p.report_id = r.id AND m.state = \'review\') AS review FROM reports r WHERE r.client_id = ? ORDER BY r.month DESC LIMIT 60', [$id])->fetchAll(),
        'chosen' => chosen_metrics($id),
        'metrics' => array_map(fn($n) => ['name' => $n, 'label' => LABELS[$n] ?? $n], array_values(array_unique([...array_keys(LABELS), ...$used]))),
        'names' => run('SELECT written, name FROM metric_names WHERE client_id = ? ORDER BY written', [$id])->fetchAll(),
        'days' => ['count' => count($days['phone']), 'start' => $days['start']],
    ];
}

/* Adds a client with their first login. Returns the client and the new password, which is shown once. */
function new_client(string $login, string $name, string $kind = 'other', string $email = ''): array {
    if (!in_array($kind, KINDS, true)) throw new RuntimeException('Choose what kind of client this is.');
    return all_or_nothing(function () use ($login, $name, $kind, $email) {
        [$login, $name] = [clean_login($login), clean_name($name)];
        run('INSERT INTO clients (name, kind) VALUES (?, ?)', [$name, $kind]);
        $id = (int) db()->lastInsertId();
        log_change($id, "Added the client $name");
        return ['client' => $id, 'password' => add_user($login, $name, $email, 'client', $id)];
    });
}

function change_client(int $id, string $name, string $kind, bool $active): void {
    $c = client_row($id);
    if (!in_array($kind, KINDS, true)) throw new RuntimeException('Choose what kind of client this is.');
    run('UPDATE clients SET name = ?, kind = ?, active = ? WHERE id = ?', [$name = clean_name($name), $kind, (int) $active, $id]);
    log_change($id, 'Changed the client', "$c[name], $c[kind], " . ($c['active'] ? 'on' : 'off'), "$name, $kind, " . ($active ? 'on' : 'off'));
}

function choose_metrics(int $id, array $names): void {
    client_row($id);
    $names = array_values(array_unique(array_filter($names, 'is_string')));
    if (count($names) > 30 || array_filter($names, fn($n) => $n === '' || mb_strlen($n) > 60)) throw new RuntimeException('Choose up to 30 numbers.');
    all_or_nothing(function () use ($id, $names) {
        $old = chosen_metrics($id);
        run('DELETE FROM client_metrics WHERE client_id = ?', [$id]);
        foreach ($names as $spot => $n) run('INSERT INTO client_metrics VALUES (?, ?, ?)', [$id, $n, $spot]);
        log_change($id, 'Changed the numbers the client sees', implode(', ', $old) ?: 'all', implode(', ', $names) ?: 'all');
    });
}

function forget_name(int $id, string $written): void {
    run('DELETE FROM metric_names WHERE client_id = ? AND written = ?', [$id, $written]);
    log_change($id, "Forgot the name \"$written\"");
}

/* ---------- Reports, for the team ---------- */

function report_row(int $id): array {
    return run('SELECT r.*, c.name AS client, c.kind AS client_kind FROM reports r JOIN clients c ON c.id = r.client_id WHERE r.id = ?', [$id])->fetch() ?: throw new RuntimeException('That report isn\'t here.');
}

function report_detail(int $id): array {
    $r = report_row($id);
    $before = run('SELECT id FROM reports WHERE client_id = ? AND month = ?', [$r['client_id'], month_before($r['month'])])->fetchColumn();
    return ['id' => $id, 'client_id' => $r['client_id'], 'client' => $r['client'], 'month' => $r['month'], 'state' => $r['state'], 'file_type' => $r['file_type'] && is_file(stored("r$id.$r[file_type]")) ? $r['file_type'] : '', 'file_name' => $r['file_name'],
        'summary' => $r['summary'], 'page_count' => $r['page_count'], 'read_to' => $r['read_to'], 'uploaded_by' => $r['uploaded_by'], 'published_by' => $r['published_by'], 'published_at' => $r['published_at'],
        'places' => report_places($id, all: true), 'before' => $before ? report_places((int) $before) : [],
        'text' => run('SELECT page, heading, body FROM chunks WHERE report_id = ? ORDER BY page, id', [$id])->fetchAll()];
}

/* Reports that still need someone: being read, or waiting for a check. */
function waiting_reports(): array {
    return run("SELECT r.id, r.month, r.state, r.read_to, r.page_count, c.name AS client, (SELECT COUNT(*) FROM metrics m JOIN places p ON p.id = m.place_id WHERE p.report_id = r.id) AS numbers,
        (SELECT COUNT(*) FROM metrics m JOIN places p ON p.id = m.place_id WHERE p.report_id = r.id AND m.state = 'review') AS review FROM reports r JOIN clients c ON c.id = r.client_id WHERE r.state <> 'published' ORDER BY r.id DESC LIMIT 100")->fetchAll();
}

/* Gets a month ready for a file. A published month goes back to checking, so the client never sees half of a new report. */
function start_report(int $client, string $month, bool $replace): int {
    client_row($client);
    if (!real_month($month)) throw new RuntimeException('Choose a month that has started.');
    $r = run('SELECT id, state FROM reports WHERE client_id = ? AND month = ?', [$client, $month])->fetch();
    if ($r && !$replace) throw new RuntimeException(month_name($month) . ' is already there for this client. Tick "Replace" to use the new file.');
    if ($r) return $r['id'];
    run("INSERT INTO reports (client_id, month, state) VALUES (?, ?, 'review')", [$client, $month]);
    return (int) db()->lastInsertId();
}

/* A file arrives in small pieces, in order, so the host's upload limit doesn't matter. The old file stays until the new one is complete.
   Returns the type when the last piece is in. */
function add_piece(int $id, int $at, string $bytes, bool $last, int $most = MAX_FILE): string {
    $part = stored("r$id.part");
    if ($at === 0 && !str_starts_with($bytes, '%PDF-') && !str_starts_with($bytes, "PK\x03\x04")) throw new RuntimeException('That file isn\'t a PDF or a Word file (.docx).');
    clearstatcache();
    if ($at < 0 || $bytes === '' || $at !== 0 && (!is_file($part) || filesize($part) !== $at)) throw new RuntimeException('The upload broke off. Please choose the file again.');
    if ($at + strlen($bytes) > $most) { @unlink($part); throw new RuntimeException('That file is too big. Use one up to ' . intdiv($most, 1024 * 1024) . ' MB.'); }
    if (file_put_contents($part, $bytes, $at === 0 ? LOCK_EX : LOCK_EX | FILE_APPEND) !== strlen($bytes)) throw new RuntimeException('The server couldn\'t keep the file. Its storage may be full.');
    if (!$last) return '';
    $type = file_get_contents($part, length: 5) === '%PDF-' ? 'pdf' : 'docx';
    if ($type === 'docx') { try { docx_xml($part); } catch (RuntimeException $e) { @unlink($part); throw $e; } }
    rename($part, stored("r$id.$type"));
    @unlink(stored("r$id." . ($type === 'pdf' ? 'docx' : 'pdf')));
    return $type;
}

/* The text part of a Word file, or stops when it isn't one. Checks the unpacked size first, so a tiny file can't grow huge. */
function docx_xml(string $file): string {
    $zip = new ZipArchive();
    $bad = new RuntimeException('That Word file can\'t be opened. Save it again as .docx or PDF.');
    if ($zip->open($file, ZipArchive::RDONLY) !== true) throw $bad;
    $s = $zip->statName('word/document.xml');
    if (!$s || $s['size'] > 20 * 1024 * 1024 || $zip->numFiles > 2000) { $zip->close(); throw $bad; }
    for ($i = 0; $i < $zip->numFiles; $i++) if (preg_match('/vbaProject|\.(exe|js|vbs|bat|cmd|scr|dll)$/i', (string) $zip->getNameIndex($i))) { $zip->close(); throw new RuntimeException('That Word file has a program (macro) inside. Save it without macros.'); }
    $xml = (string) $zip->getFromName('word/document.xml', 20 * 1024 * 1024);
    $zip->close();
    if ($xml === '' || stripos(substr($xml, 0, 2000), '<!DOCTYPE') !== false) throw $bad;
    return $xml;
}

function place_id(int $report, string $name, string $kind, string $next = ''): int {
    $id = run('SELECT id FROM places WHERE report_id = ? AND name = ?', [$report, $name])->fetchColumn();
    if ($id) return (int) $id;
    if (run('SELECT COUNT(*) FROM places WHERE report_id = ?', [$report])->fetchColumn() >= 30) throw new RuntimeException('A report can have up to 30 places.');
    run('INSERT INTO places (report_id, spot, name, kind, next) SELECT ?, COALESCE(MAX(spot) + 1, 0), ?, ?, ? FROM places WHERE report_id = ?', [$report, $name, $kind, $next, $report]);
    return (int) run('SELECT id FROM places WHERE report_id = ? AND name = ?', [$report, $name])->fetchColumn();
}

/* The place, its report and its client, or stops. */
function place_row(int $id): array {
    return run('SELECT p.*, r.client_id, r.month, r.state AS report_state FROM places p JOIN reports r ON r.id = p.report_id WHERE p.id = ?', [$id])->fetch() ?: throw new RuntimeException('That place isn\'t here.');
}

function metric_row(int $id): array {
    return run('SELECT m.*, p.name AS place, p.report_id, r.client_id, r.month FROM metrics m JOIN places p ON p.id = m.place_id JOIN reports r ON r.id = p.report_id WHERE m.id = ?', [$id])->fetch() ?: throw new RuntimeException('That number isn\'t here.');
}

function clean_value(mixed $v): float {
    $v = is_string($v) ? str_replace([',', ' ', '₹'], '', $v) : $v;
    if (!is_numeric($v) || !preg_match('/^\d{1,13}(\.\d{1,2})?$/D', (string) $v)) throw new RuntimeException('Type a number like 32876 or 4.5.');
    return (float) $v;
}

/* A known name becomes its key ("Leads" → enquiries when this client's reports say so); any other name is kept as written. */
function metric_name(string $written, int $client): array {
    $written = trim(preg_replace('/\s+/u', ' ', $written) ?? '', " \t:-–");
    if ($written === '' || mb_strlen($written) > 60) throw new RuntimeException('Give the number a name of up to 60 letters.');
    $low = mb_strtolower($written);
    $known = run('SELECT name FROM metric_names WHERE client_id = ? AND written = ?', [$client, $low])->fetchColumn();
    if ($known !== false) return [$known, true];
    foreach (NAMES as $key => $names) if ($low === $key || in_array($low, $names, true)) return [$key, true];
    return [mb_strtoupper(mb_substr($written, 0, 1)) . mb_substr($written, 1), false];
}
const NAMES = [
    'views' => ['views', 'total views', 'video views', 'all views'],
    'engagement' => ['likes and comments', 'likes & comments', 'engagement', 'engagements', 'total engagement', 'interactions'],
    'visits' => ['page visits', 'profile visits', 'website visits', 'visits', 'website visitors'],
    'followers' => ['followers', 'total followers'],
    'enquiries' => ['enquiries', 'enquiry', 'inquiries', 'total enquiries', 'leads', 'total leads', 'admission enquiries', 'customer enquiries', 'service enquiries', 'course enquiries', 'appointment requests'],
    'spend' => ['ad spend', 'ads spend', 'amount spent', 'total spend', 'total ad spend', 'spend'],
];

function show_value(string|int|float|null $v, string $unit): string {
    if ($v === null) return '';
    $n = plain_number($v);
    $s = is_int($n) ? (string) $n : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    [$whole, $rest] = explode('.', $s, 2) + [1 => ''];
    $s = preg_replace('/\B(?=(\d\d)*\d{3}$)/', ',', $whole) . ($rest === '' ? '' : ".$rest"); // 1,20,000
    return $unit === '%' ? "$s%" : $unit . $s;
}

function set_metric(int $id, mixed $value, string $via = 'form'): void {
    $m = metric_row($id);
    $v = clean_value($value);
    $same = (float) $m['value'] === $v;
    run("UPDATE metrics SET value = ?, state = ?, note = '' WHERE id = ?", [$v, $same ? ($m['state'] === 'corrected' ? 'corrected' : 'ok') : 'corrected', $id]);
    log_change($m['client_id'], ($same ? 'Checked ' : 'Changed ') . (LABELS[$m['name']] ?? $m['name']) . ", $m[place], " . month_name($m['month']), show_value($m['value'], $m['unit']), show_value($v, $m['unit']), $via);
}

function add_metric(int $place, string $written, mixed $value, string $unit = '', string $via = 'form'): void {
    $p = place_row($place);
    [$name] = metric_name($written, $p['client_id']);
    $v = clean_value($value);
    if (!in_array($unit, ['', '₹', '%'], true)) throw new RuntimeException('The unit can be empty, ₹ or %.');
    if ($name === 'spend') $unit = '₹';
    if (run('SELECT 1 FROM metrics WHERE place_id = ? AND name = ?', [$place, $name])->fetchColumn()) throw new RuntimeException((LABELS[$name] ?? $name) . " is already there for $p[name]. Change it instead.");
    if (run('SELECT COUNT(*) FROM metrics WHERE place_id = ?', [$place])->fetchColumn() >= 30) throw new RuntimeException('A place can have up to 30 numbers.');
    run("INSERT INTO metrics (place_id, name, value, unit, state) VALUES (?, ?, ?, ?, 'corrected')", [$place, $name, $v, $unit]);
    log_change($p['client_id'], 'Added ' . (LABELS[$name] ?? $name) . ", $p[name], " . month_name($p['month']), null, show_value($v, $unit), $via);
}

function delete_metric(int $id): void {
    $m = metric_row($id);
    run('DELETE FROM metrics WHERE id = ?', [$id]);
    log_change($m['client_id'], 'Left out ' . (LABELS[$m['name']] ?? $m['name']) . ", $m[place], " . month_name($m['month']), show_value($m['value'], $m['unit']));
}

/* Gives a number another name and remembers it for this client's next reports. */
function rename_metric(int $id, string $to): void {
    $m = metric_row($id);
    [$name] = metric_name($to, $m['client_id']);
    if ($name === $m['name']) return;
    if (run('SELECT 1 FROM metrics WHERE place_id = ? AND name = ?', [$m['place_id'], $name])->fetchColumn()) throw new RuntimeException((LABELS[$name] ?? $name) . " is already there for $m[place].");
    all_or_nothing(function () use ($m, $id, $name) {
        run('UPDATE metrics SET name = ?, unit = ? WHERE id = ?', [$name, $name === 'spend' ? '₹' : $m['unit'], $id]);
        remember_name($m['client_id'], LABELS[$m['name']] ?? $m['name'], $name);
        log_change($m['client_id'], "Renamed a number, $m[place], " . month_name($m['month']), LABELS[$m['name']] ?? $m['name'], LABELS[$name] ?? $name);
    });
}

function remember_name(int $client, string $written, string $name): void {
    run('INSERT INTO metric_names VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name)', [$client, mb_strtolower($written), $name]);
}

function change_place(int $id, string $name, string $kind, string $next, string $via = 'form'): void {
    $p = place_row($id);
    $name = clean_name($name);
    if (!in_array($kind, KINDS, true)) throw new RuntimeException('Choose what kind of place this is.');
    if (mb_strlen($next = trim($next)) > 300) throw new RuntimeException('The next step is too long. Use up to 300 letters.');
    if (run('SELECT 1 FROM places WHERE report_id = ? AND name = ? AND id <> ?', [$p['report_id'], $name, $id])->fetchColumn()) throw new RuntimeException("\"$name\" is there twice.");
    all_or_nothing(function () use ($p, $id, $name, $kind, $next, $via) {
        run('UPDATE places SET name = ?, kind = ?, next = ? WHERE id = ?', [$name, $kind, $next, $id]);
        run('UPDATE pages SET place = ? WHERE report_id = ? AND place = ?', [$name, $p['report_id'], $p['name']]);
        log_change($p['client_id'], "Changed $p[name], " . month_name($p['month']), "$p[name] ($p[kind]). Next: $p[next]", "$name ($kind). Next: $next", $via);
    });
}

function add_place(int $report, string $name, string $kind): int {
    $r = report_row($report);
    $name = clean_name($name);
    if (!in_array($kind, KINDS, true)) throw new RuntimeException('Choose what kind of place this is.');
    if (run('SELECT 1 FROM places WHERE report_id = ? AND name = ?', [$report, $name])->fetchColumn()) throw new RuntimeException("\"$name\" is there twice.");
    $id = place_id($report, $name, $kind);
    log_change($r['client_id'], "Added the place $name, " . month_name($r['month']));
    return $id;
}

function delete_place(int $id): void {
    $p = place_row($id);
    run('DELETE FROM places WHERE id = ?', [$id]);
    log_change($p['client_id'], "Took out the place $p[name], " . month_name($p['month']));
}

function set_summary(int $report, string $text, string $via = 'form'): void {
    $r = report_row($report);
    $text = trim($text);
    if (mb_strlen($text) > 1000) throw new RuntimeException('Keep the summary under 1,000 letters.');
    if ($text === $r['summary']) return;
    run('UPDATE reports SET summary = ? WHERE id = ?', [$text, $report]);
    log_change($r['client_id'], 'Changed the summary, ' . month_name($r['month']), $r['summary'], $text, $via);
}

function publish(int $id, bool $on): void {
    $r = report_row($id);
    if ($on) {
        if ($r['state'] === 'reading') throw new RuntimeException('This report is still being read.');
        $open = (int) run("SELECT COUNT(*) FROM metrics m JOIN places p ON p.id = m.place_id WHERE p.report_id = ? AND m.state = 'review'", [$id])->fetchColumn();
        if ($open) throw new RuntimeException("Check the $open number" . ($open === 1 ? '' : 's') . ' marked "needs review" first.');
        if (!run('SELECT 1 FROM metrics m JOIN places p ON p.id = m.place_id WHERE p.report_id = ? LIMIT 1', [$id])->fetchColumn()) throw new RuntimeException('Add at least one number first.');
        run("UPDATE reports SET state = 'published', published_by = ?, published_at = NOW() WHERE id = ?", [actor()['name'], $id]);
    } else run("UPDATE reports SET state = 'review' WHERE id = ?", [$id]);
    log_change($r['client_id'], ($on ? 'Published ' : 'Hid ') . month_name($r['month']));
}

function delete_report_id(int $id): void {
    $r = report_row($id);
    foreach (run('SELECT id FROM pages WHERE report_id = ?', [$id])->fetchAll() as $p) @unlink(stored("g$p[id].jpg"));
    run('DELETE FROM reports WHERE id = ?', [$id]);
    foreach (['pdf', 'docx', 'part'] as $end) @unlink(stored("r$id.$end"));
    log_change($r['client_id'], 'Deleted the report ' . month_name($r['month']));
}

function delete_page(int $id): void {
    run('DELETE FROM pages WHERE id = ?', [$id]);
    @unlink(stored("g$id.jpg"));
}

/* Reports older than this many months are listed for an admin to delete. Nothing is deleted by itself. */
const KEEP_MONTHS = 24;
function old_reports(): array {
    return run('SELECT r.id, r.month, c.name AS client FROM reports r JOIN clients c ON c.id = r.client_id WHERE r.month < ? ORDER BY r.month LIMIT 100', [(new DateTimeImmutable(today()))->modify('first day of this month')->modify('-' . KEEP_MONTHS . ' months')->format('Y-m')])->fetchAll();
}

function change_list(?int $client, int $page): array {
    $page = max(1, $page);
    $rows = run('SELECT h.id, h.at, h.who, h.via, h.what, h.old_value, h.new_value, c.name AS client FROM changes h LEFT JOIN clients c ON c.id = h.client_id' . ($client ? ' WHERE h.client_id = ?' : '') . ' ORDER BY h.id DESC LIMIT ' . (PER_LIST + 1) . ' OFFSET ' . ($page - 1) * PER_LIST, $client ? [$client] : [])->fetchAll();
    return ['page' => $page, 'more' => count($rows) > PER_LIST, 'changes' => array_slice($rows, 0, PER_LIST)];
}

/* Reads every line before saving anything: one bad line and nothing changes. Returns the number of days. */
function import_days_id(int $id, string $csv): int {
    client_row($id);
    $rows = [];
    foreach (preg_split('/\R/', $csv) as $n => $line) {
        $r = array_map(fn($x) => trim($x, " \t\"\u{FEFF}"), explode(',', $line));
        if ($r === [''] || ($n === 0 && strtolower($r[0]) === 'day')) continue;
        if (count($r) !== 4 || !real_day($r[0]) || $r[0] > today() || array_filter(array_slice($r, 1), fn($x) => !preg_match('/^\d{1,8}$/D', $x)))
            throw new RuntimeException('Line ' . ($n + 1) . ' is wrong. Each line needs: YYYY-MM-DD,phone,computer,enquiries, and no future days. Nothing was saved.');
        $rows[] = $r;
    }
    if (!$rows) throw new RuntimeException('There are no days in it. Nothing was saved.');
    all_or_nothing(function () use ($rows, $id) {
        foreach ($rows as [$day, $phone, $computer, $enquiries]) run('REPLACE INTO visits VALUES (?, ?, ?, ?, ?)', [$id, $day, (int) $phone, (int) $computer, (int) $enquiries]);
        log_change($id, 'Saved daily visits', null, count($rows) . ' days');
    });
    return count($rows);
}

/* Every client's messages: open ones first, then the newest. */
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
    log_change(null, "Showed $name on the website");
}

function delete_win(int $id): void {
    $w = run('SELECT name FROM wins WHERE id = ?', [$id])->fetchColumn();
    run('DELETE FROM wins WHERE id = ?', [$id]);
    if ($w) log_change(null, "Took $w off the website");
}

/* Tells the client that a report is ready. The mail holds no numbers and no password, only the way to the login page. */
function mail_ready(int $report): int {
    $r = report_row($report);
    if ($r['state'] !== 'published') throw new RuntimeException('Publish the report first.');
    $people = run("SELECT name, login, email FROM users WHERE client_id = ? AND active = 1 AND email <> ''", [$r['client_id']])->fetchAll();
    if (!$people) throw new RuntimeException('Save the client\'s email address first.');
    $when = month_name($r['month']);
    foreach ($people as $p) {
        if (!send_mail($p['email'], "Your $when report is ready", "Hello $p[name],\n\nYour report for $when is ready.\n\nSee it here: " . site_url() . "/login\nYour login name: $p[login]\n\nQuestions? Reply to this mail or message us on WhatsApp: +91 96298 66755\n\nVanaThar Digital\n"))
            throw new RuntimeException('The mail couldn\'t be sent. Please tell the client yourself.');
    }
    log_change($r['client_id'], "Mailed that $when is ready");
    return count($people);
}

/* ---------- The older admin page and tools/client.php: they name a client by the login ---------- */

function client_id(string $login): int {
    return (int) run("SELECT client_id FROM users WHERE login = ? AND role = 'client'", [$login])->fetchColumn() ?: throw new RuntimeException("No client called \"$login\".");
}
function login_id(string $login): int { client_id($login); return (int) run('SELECT id FROM users WHERE login = ?', [$login])->fetchColumn(); }
function add_client(string $login, string $name): string { return new_client($login, $name)['password']; }
function reset_password(string $login): string { return user_password(login_id($login)); }
function import_days(string $login, string $csv): int { return import_days_id(client_id($login), $csv); }
function set_active(string $login, bool $on): void { $u = managed_user(login_id($login)); user_change($u['id'], $u['name'], $u['email'], $on, 'client'); }
function set_email(string $login, string $email): void { $u = managed_user(login_id($login)); user_change($u['id'], $u['name'], $email, (bool) $u['active'], 'client'); }
function mail_report(string $login, string $month): void { mail_ready(report_id($login, $month)); }
function delete_report(string $login, string $month): void { delete_report_id(report_id($login, $month)); }

function report_id(string $login, string $month): int {
    return (int) run('SELECT id FROM reports WHERE client_id = ? AND month = ?', [client_id($login), $month])->fetchColumn() ?: throw new RuntimeException('Save the report first.');
}

/* Every report of one client, newest first, in the older shape: six numbers next to each other. */
function client_reports(int $id): array {
    return array_map(fn($r) => [
        'id' => $r['id'], 'month' => $r['month'], 'pdf' => is_file(stored("r$r[id].pdf")),
        'places' => array_map(function ($p) {
            $by = array_column($p['numbers'], 'value', 'name');
            return ['name' => $p['name'], 'kind' => $p['kind']] + array_combine(NUMBERS, array_map(fn($n) => $by[$n] ?? null, NUMBERS)) + ['next' => $p['next']];
        }, report_places($r['id'])),
        'pages' => run('SELECT id, place, width, height FROM pages WHERE report_id = ? ORDER BY id', [$r['id']])->fetchAll(),
    ], run("SELECT id, month FROM reports WHERE client_id = ? AND state = 'published' ORDER BY month DESC", [$id])->fetchAll());
}

function client_list(): array {
    return array_map(function ($c) {
        $d = client_days($c['client_id']);
        return ['login' => $c['login'], 'name' => $c['name'], 'email' => $c['email'], 'active' => (bool) $c['active'], 'last' => $d['start'] ? gmdate('Y-m-d', strtotime($d['start'] . ' UTC') + 86400 * (count($d['phone']) - 1)) : null, 'days' => count($d['phone']), 'reports' => client_reports($c['client_id'])];
    }, run("SELECT u.client_id, u.login, c.name, u.email, u.active FROM users u JOIN clients c ON c.id = u.client_id WHERE u.role = 'client' ORDER BY c.name, u.login")->fetchAll());
}

/* Saves one typed month for a client, or replaces it. Everything is checked before anything is saved. Numbers with other names stay. */
function save_report(string $login, string $month, array $places): void {
    $client = client_id($login);
    if (!real_month($month)) throw new RuntimeException('Choose a month that has started.');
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
        $rows[] = [$name, $text('kind'), $text('next'), array_combine(NUMBERS, $numbers)];
    }
    all_or_nothing(function () use ($client, $month, $rows) {
        run("INSERT INTO reports (client_id, month, state, published_by, published_at) VALUES (?, ?, 'published', ?, NOW()) ON DUPLICATE KEY UPDATE state = 'published'", [$client, $month, actor()['name']]);
        $report = (int) run('SELECT id FROM reports WHERE client_id = ? AND month = ?', [$client, $month])->fetchColumn();
        $names = array_column($rows, 0);
        run('DELETE FROM places WHERE report_id = ? AND name NOT IN (' . implode(', ', array_fill(0, count($names), '?')) . ')', [$report, ...$names]);
        foreach ($rows as $spot => [$name, $kind, $next, $numbers]) {
            $place = place_id($report, $name, $kind);
            run('UPDATE places SET spot = ?, name = ?, kind = ?, next = ? WHERE id = ?', [$spot, $name, $kind, $next, $place]);
            foreach ($numbers as $n => $v) {
                if ($v === '') run('DELETE FROM metrics WHERE place_id = ? AND name = ?', [$place, $n]);
                else run("INSERT INTO metrics (place_id, name, value, unit, state) VALUES (?, ?, ?, ?, 'corrected') ON DUPLICATE KEY UPDATE state = IF(value = VALUES(value), state, 'corrected'), value = VALUES(value)", [$place, $n, $v, $n === 'spend' ? '₹' : '']);
            }
            run("UPDATE metrics SET state = 'ok' WHERE place_id = ? AND state = 'review'", [$place]);
        }
        log_change($client, 'Saved the report ' . month_name($month) . ' by typing');
    });
}

function add_pdf_piece(string $login, string $month, int $at, string $bytes, bool $last): void {
    $id = report_id($login, $month);
    if ($at === 0 && !str_starts_with($bytes, '%PDF-')) throw new RuntimeException('That file isn\'t a PDF.');
    if (add_piece($id, $at, $bytes, $last, 80 * 1024 * 1024)) run("UPDATE reports SET file_type = 'pdf' WHERE id = ?", [$id]);
}

/* One page of a report as a picture. It is shown under the place it belongs to. */
function add_page(string $login, string $month, string $place, string $bytes): void {
    $id = report_id($login, $month);
    if (run('SELECT COUNT(*) FROM pages WHERE report_id = ?', [$id])->fetchColumn() >= 80) throw new RuntimeException('A report can have up to 80 pages.');
    [$width, $height] = jpeg_size($bytes);
    run('INSERT INTO pages (report_id, place, width, height) VALUES (?, ?, ?, ?)', [$id, mb_substr(trim($place), 0, 80), $width, $height]);
    $page = (int) db()->lastInsertId();
    try { keep_jpeg("g$page.jpg", $bytes); } catch (RuntimeException $e) { delete_page($page); throw $e; }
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
        log_change(null, "Changed the blog post \"$title\"");
        return $id;
    }
    $slug = $base = trim(substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-'), 0, 60), '-') ?: $day;
    for ($n = 2; run('SELECT 1 FROM posts WHERE slug = ?', [$slug])->fetchColumn(); $n++) $slug = "$base-$n";
    run('INSERT INTO posts (slug, title, body, day) VALUES (?, ?, ?, ?)', [$slug, $title, $body, $day]);
    $id = (int) db()->lastInsertId();
    log_change(null, "Added the blog post \"$title\"");
    return $id;
}

function delete_post(int $id): void {
    $title = run('SELECT title FROM posts WHERE id = ?', [$id])->fetchColumn();
    run('DELETE FROM posts WHERE id = ?', [$id]);
    @unlink(stored("p$id.jpg"));
    if ($title !== false) log_change(null, "Deleted the blog post \"$title\"");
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
