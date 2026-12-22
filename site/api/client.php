<?php
/* VanaThar Digital: client login and the client's own numbers.
   GET                       → {"name", "start", "phone": [...], "computer": [...], "enquiries": [...], "reports": [...], "requests": [...]}, or 401 when not logged in
   GET ?pdf=<report>         → that monthly report's PDF, only for the client it belongs to
   GET ?page=<page>          → one page of a report as a picture, only for the client it belongs to
   POST {"ask","body"}       → {"requests": [...]}, a suggestion or problem from a logged-in client
   POST {"login","password"} → {"ok": true}, or 401
   POST {"logout": true}     → {"ok": true}
   Clients are added on the admin page (admin.php) or with tools/client.php; nobody can sign up here. */
declare(strict_types=1);
require __DIR__ . '/common.php';
require __DIR__ . '/db.php';

json_headers();
login_cookie('vanathar');

/* The client who is logged in. Anyone else gets a 401. */
function client_now(): array {
    if (!isset($_COOKIE[session_name()])) reply(401, ['error' => 'Please log in.']);
    session_start();
    $c = run('SELECT id, name, pass_hash FROM clients WHERE id = ? AND active = 1', [$_SESSION['client'] ?? 0])->fetch();
    // a new password or a switched-off login ends every open session
    if (!$c || !hash_equals($_SESSION['key'] ?? '', hash('sha256', $c['pass_hash']))) { log_out(); reply(401, ['error' => 'Please log in.']); }
    session_write_close(); // a long download must not hold up the page
    return $c;
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $c = client_now();
        if (isset($_GET['page'])) {
            $page = run('SELECT p.id FROM pages p JOIN reports r ON r.id = p.report_id WHERE p.id = ? AND r.client_id = ?', [(int) $_GET['page'], $c['id']])->fetchColumn();
            send_jpeg($page ? "g$page.jpg" : 'none');
        }
        if (isset($_GET['pdf'])) {
            $r = run('SELECT id, month FROM reports WHERE id = ? AND client_id = ?', [(int) $_GET['pdf'], $c['id']])->fetch();
            $pdf = $r ? stored("r$r[id].pdf") : '';
            if (!$r || !is_file($pdf)) reply(404, ['error' => 'That report isn\'t here.']);
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/pdf');
            header('Content-Length: ' . filesize($pdf));
            header("Content-Disposition: inline; filename=\"report-$r[month].pdf\"");
            readfile($pdf);
            exit;
        }
        reply(200, ['name' => $c['name']] + client_days($c['id']) + ['reports' => client_reports($c['id']), 'requests' => client_requests($c['id'])]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !from_our_page()) reply(403, ['error' => 'Use the login page.']);
    $in = json_decode((string) file_get_contents('php://input', length: 8000), true);
    if (!empty($in['logout'])) { session_start(); log_out(); reply(200, ['ok' => true]); }
    if (is_string($in['ask'] ?? null) && is_string($in['body'] ?? null)) {
        $c = client_now();
        add_request($c['id'], $in['ask'], $in['body']);
        reply(200, ['requests' => client_requests($c['id'])]);
    }
    if (!is_array($in) || !is_string($in['login'] ?? null) || !is_string($in['password'] ?? null)) reply(400, ['error' => 'Type your name and password.']);
    if (!allow_visitor('login', 10, 200, 900)) reply(429, ['error' => 'Too many tries. Please wait 15 minutes.']);
    $c = find_client(trim($in['login']), $in['password']);
    if (!$c) reply(401, ['error' => 'That name or password isn\'t right.']);
    session_start();
    session_regenerate_id(true);
    $_SESSION = ['client' => $c['id'], 'key' => hash('sha256', $c['pass_hash'])];
    reply(200, ['ok' => true]);
} catch (PDOException $e) {
    error_log('client.php: ' . $e->getMessage());
    reply(503, ['error' => 'We can\'t open this right now. Please try again soon.']);
} catch (RuntimeException $e) {
    reply(400, ['error' => $e->getMessage()]);
}
