<?php
/* VanaThar Digital: the owner's page (admin.html). Clients, their numbers and reports, and the blog.
   GET → {"clients": [...], "posts": [...], "requests": [...], "wins": [...]}, or 401 when not logged in
   GET ?page=<page> → one page of a report, as a picture
   POST {"do": "login", "id", "password"} | "logout" | "add" {login, name} | "password" {login} | "active" {login, on} | "days" {login, csv}
        | "report" {login, month, places} | "report-delete" {login, month} | "post" {post, title, body, day} | "post-delete" {post}
        | "page-delete" {page} | "email" {login, email} | "mail" {login, month} | "done" {request, on} | "win" {name, about, body, allowed} | "win-delete" {win}
   POST ?pdf=<login>&month=&at=&last=  one piece of a report's PDF       POST ?photo=<post>  a post's photo (JPEG)
   POST ?page=<login>&month=&place=  one page of a report (JPEG)
   Every answer after a change holds the new lists; "add" and "password" also give the new password, once.

   THE ONE OWNER LOGIN: a file called admin.key one folder ABOVE the website folder, next to groq.key.
   Line 1 is the ID, line 2 is the password (6 characters or more). At the first login the password is scrambled,
   so nobody can read it later. To change either, write both lines again. */
declare(strict_types=1);
require __DIR__ . '/common.php';
require __DIR__ . '/db.php';

const IDLE = 3600; // an open admin page logs out after an hour without use

function admin_file(): string {
    return getenv('VANATHAR_ADMIN') ?: __DIR__ . '/../../admin.key';
}

function everything(): array {
    return ['clients' => client_list(), 'posts' => post_list(), 'requests' => request_list(), 'wins' => win_list()];
}

json_headers();
login_cookie('vanathar-admin');
try {
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($post && !from_our_page()) reply(403, ['error' => 'Use the admin page.']);
    $file = isset($_GET['pdf']) || isset($_GET['photo']) || isset($_GET['page']); // the body is a file, not JSON
    $in = $post && !$file ? json_decode((string) file_get_contents('php://input', length: 200000), true) : [];
    $get = fn(string $k): string => is_array($in) && is_string($in[$k] ?? null) ? $in[$k] : '';
    [$owner, $key] = array_map('trim', preg_split('/\R/', trim((string) @file_get_contents(admin_file()), " \t\r\n\u{FEFF}"), 2)) + ['', ''];
    if ($owner === '' || strlen($key) < 6) reply(503, ['error' => 'The owner login isn\'t set up yet. It needs an ID and a password of 6 characters or more.']);

    if ($get('do') === 'login') {
        if (!allow_visitor('admin', 5, 100, 900)) reply(429, ['error' => 'Too many tries. Please wait 15 minutes.']);
        $hashed = password_get_info($key)['algo'] !== null;
        $fits = $hashed ? password_verify($get('password'), $key) : hash_equals($key, $get('password'));
        if (!$fits || !hash_equals(strtolower($owner), strtolower(trim($get('id'))))) reply(401, ['error' => 'That ID or password isn\'t right.']);
        if (!$hashed) {
            $new = password_hash($key, PASSWORD_DEFAULT);
            if (@file_put_contents(admin_file(), "$owner\n$new\n", LOCK_EX)) $key = $new;
        }
        session_start();
        session_regenerate_id(true);
        $_SESSION = ['admin' => hash('sha256', $owner . $key), 'seen' => time()];
        reply(200, everything());
    }

    if (!isset($_COOKIE[session_name()])) reply(401, ['error' => 'Please log in.']);
    session_start();
    // a new login in admin.key ends every open session
    if (!hash_equals($_SESSION['admin'] ?? '', hash('sha256', $owner . $key)) || time() - ($_SESSION['seen'] ?? 0) > IDLE) { log_out(); reply(401, ['error' => 'Please log in.']); }
    $_SESSION['seen'] = time();
    if ($get('do') === 'logout') { log_out(); reply(200, ['ok' => true]); }
    if (!$post && isset($_GET['page'])) send_jpeg('g' . (int) $_GET['page'] . '.jpg');
    if ($post && $file) {
        $q = fn(string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
        $bytes = (string) file_get_contents('php://input', length: 4 * 1024 * 1024);
        if (isset($_GET['photo'])) save_photo((int) $q('photo'), $bytes);
        elseif (isset($_GET['page'])) add_page($q('page'), $q('month'), $q('place'), $bytes);
        else add_pdf_piece($q('pdf'), $q('month'), (int) $q('at'), $bytes, $q('last') === '1');
        reply(200, isset($_GET['photo']) || $q('last') === '1' ? everything() : ['ok' => true]);
    }
    if ($get('do') === 'page-delete') { delete_page((int) ($in['page'] ?? 0)); reply(200, ['ok' => true]); } // no lists: the owner may be half-way through the form
    $extra = match ($post ? $get('do') : 'list') {
        'list' => [],
        'add' => ['password' => add_client(trim($get('login')), $get('name'))],
        'password' => ['password' => reset_password($get('login'))],
        'active' => is_bool($in['on'] ?? null) ? (array) set_active($get('login'), $in['on']) : throw new RuntimeException('Choose on or off.'),
        'days' => ['saved' => import_days($get('login'), $get('csv'))],
        'report' => (array) save_report($get('login'), $get('month'), is_array($in['places'] ?? null) ? $in['places'] : []),
        'report-delete' => (array) delete_report($get('login'), $get('month')),
        'post' => ['post' => save_post((int) ($in['post'] ?? 0), $get('title'), $get('body'), $get('day'))],
        'email' => (array) set_email($get('login'), $get('email')),
        'mail' => (array) mail_report($get('login'), $get('month')),
        'done' => (array) set_done((int) ($in['request'] ?? 0), ($in['on'] ?? null) === true),
        'win' => (array) add_win($get('name'), $get('about'), $get('body'), ($in['allowed'] ?? null) === true),
        'win-delete' => (array) delete_win((int) ($in['win'] ?? 0)),
        'post-delete' => (array) delete_post((int) ($in['post'] ?? 0)),
        default => throw new RuntimeException('Unknown action.'),
    };
    reply(200, $extra + everything());
} catch (PDOException $e) {
    error_log('admin.php: ' . $e->getMessage());
    reply(503, ['error' => 'The database can\'t be opened right now.']);
} catch (RuntimeException $e) {
    reply(400, ['error' => $e->getMessage()]);
}
