<?php
/* VanaThar Digital: logging in and out, and choosing a new password. Clients and the team have separate cookies.
   POST {"do": "login", "area": "client"|"team", "login", "password"} → {"ok": true}, or 401
   POST {"do": "logout", "area"} → {"ok": true}
   POST {"do": "forgot", "who": login name or email} → always {"ok": true}
   POST {"do": "reset", "code", "password"} → {"role"} */
declare(strict_types=1);
require __DIR__ . '/common.php';
require __DIR__ . '/users.php';

json_headers();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !from_our_page()) reply(403, ['error' => 'Use the login page.']);
$in = json_decode((string) file_get_contents('php://input', length: 8000), true);
$get = fn(string $k): string => is_array($in) && is_string($in[$k] ?? null) ? $in[$k] : '';
$team = $get('area') === 'team';
login_cookie($team ? 'vanathar-team' : 'vanathar');
$too_many = fn() => reply(429, ['error' => 'Too many tries. Please wait 15 minutes.']);
try {
    switch ($get('do')) {
        case 'logout':
            session_start();
            log_out();
            reply(200, ['ok' => true]);
        case 'login':
            if (!allow_visitor($team ? 'admin' : 'login', $team ? 5 : 10, $team ? 100 : 200, 900)) $too_many();
            if ($team) read_owner_file();
            $u = $get('password') !== '' ? find_user(trim($get('login')), $get('password'), $team ? ['team', 'admin'] : ['client']) : null;
            if (!$u) reply(401, ['error' => 'That name or password isn\'t right.']);
            log_in($u);
            reply(200, ['ok' => true]);
        case 'forgot':
            if (!allow_visitor('forgot', 5, 60, 3600)) $too_many();
            $who = trim($get('who'));
            if ($who === '' || strlen($who) > 200) reply(400, ['error' => 'Type your login name or email.']);
            // answer first: the time it takes must not tell whether the login exists
            echo json_encode(['ok' => true]);
            foreach (['litespeed_finish_request', 'fastcgi_finish_request'] as $f) if (function_exists($f)) { $f(); break; }
            ask_reset($who);
            exit;
        case 'reset':
            if (!allow_visitor('reset', 10, 100, 3600)) $too_many();
            reply(200, ['role' => use_reset($get('code'), $get('password'))]);
        default:
            reply(400, ['error' => 'Unknown action.']);
    }
} catch (PDOException $e) {
    error_log('auth.php: ' . $e->getMessage());
    reply(503, ['error' => 'We can\'t open this right now. Please try again soon.']);
} catch (RuntimeException $e) {
    reply(400, ['error' => $e->getMessage()]);
}
