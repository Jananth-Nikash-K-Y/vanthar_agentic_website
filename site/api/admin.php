<?php
/* VanaThar Digital: the owner's page (admin.html). Adds clients and their daily numbers.
   GET → {"clients": [...]}, or 401 when not logged in
   POST {"do": "login", "password"} | "logout" | "add" {login, name} | "password" {login} | "active" {login, on} | "days" {login, csv}
   Every answer after a change holds the new client list; "add" and "password" also give the new password, once.

   PASSWORD: put it (12 letters or more) in a file called admin.key one folder ABOVE the website folder, next to groq.key.
   At the first login this file scrambles it, so nobody can read it later. To change it, write a new one in the file. */
declare(strict_types=1);
require __DIR__ . '/common.php';
require __DIR__ . '/db.php';

function admin_key(): string {
    return trim((string) @file_get_contents(getenv('VANATHAR_ADMIN') ?: __DIR__ . '/../../admin.key'));
}

json_headers();
login_cookie('vanathar-admin');
try {
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($post && !from_our_page()) reply(403, ['error' => 'Use the admin page.']);
    $in = $post ? json_decode((string) file_get_contents('php://input', length: 200000), true) : [];
    $get = fn(string $k): string => is_array($in) && is_string($in[$k] ?? null) ? $in[$k] : '';
    $key = admin_key();
    if (strlen($key) < 12) reply(503, ['error' => 'The admin password isn\'t set up yet. It needs 12 letters or more.']);

    if ($get('do') === 'login') {
        if (!allow_visitor('admin', 5, 100, 900)) reply(429, ['error' => 'Too many tries. Please wait 15 minutes.']);
        $hashed = password_get_info($key)['algo'] !== null;
        if (!($hashed ? password_verify($get('password'), $key) : hash_equals($key, $get('password')))) reply(401, ['error' => 'That password isn\'t right.']);
        if (!$hashed) {
            $new = password_hash($key, PASSWORD_DEFAULT);
            if (@file_put_contents(getenv('VANATHAR_ADMIN') ?: __DIR__ . '/../../admin.key', $new, LOCK_EX) === strlen($new)) $key = $new;
        }
        session_start();
        session_regenerate_id(true);
        $_SESSION = ['admin' => hash('sha256', $key)];
        reply(200, ['clients' => client_list()]);
    }

    if (!isset($_COOKIE[session_name()])) reply(401, ['error' => 'Please log in.']);
    session_start();
    // a new password in admin.key ends every open session
    if (!hash_equals($_SESSION['admin'] ?? '', hash('sha256', $key))) { log_out(); reply(401, ['error' => 'Please log in.']); }
    if ($get('do') === 'logout') { log_out(); reply(200, ['ok' => true]); }
    $extra = match ($post ? $get('do') : 'list') {
        'list' => [],
        'add' => ['password' => add_client(trim($get('login')), $get('name'))],
        'password' => ['password' => reset_password($get('login'))],
        'active' => is_bool($in['on'] ?? null) ? (array) set_active($get('login'), $in['on']) : throw new RuntimeException('Choose on or off.'),
        'days' => ['saved' => import_days($get('login'), $get('csv'))],
        default => throw new RuntimeException('Unknown action.'),
    };
    reply(200, $extra + ['clients' => client_list()]);
} catch (PDOException $e) {
    error_log('admin.php: ' . $e->getMessage());
    reply(503, ['error' => 'The database can\'t be opened right now.']);
} catch (RuntimeException $e) {
    reply(400, ['error' => $e->getMessage()]);
}
