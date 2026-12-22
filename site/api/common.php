<?php
/* Shared by the files in this folder. Opening this file directly shows nothing. */
declare(strict_types=1);

/* The folder for everything that must never be downloaded: config.php, keys, the client files and the backups.
   Live: one folder above public_html. The preview site sits inside public_html, so it has its own folder outside it. */
function private_dir(): string {
    return getenv('VANATHAR_PRIVATE') ?: (basename(dirname(__DIR__)) === 'preview' ? __DIR__ . '/../../../vanathar-staging' : __DIR__ . '/../..');
}

function config(): array {
    static $c;
    return $c ??= is_file(private_dir() . '/config.php') ? (array) require private_dir() . '/config.php' : [];
}

function reply(int $status, array $body): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function json_headers(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
}

/* Only our own pages may post here, so other sites can't use up the limits. */
function from_our_page(): bool {
    $host = parse_url($_SERVER['HTTP_ORIGIN'] ?? '', PHP_URL_HOST);
    return $host && $host === explode(':', $_SERVER['HTTP_HOST'] ?? '')[0];
}

/* A login cookie that scripts and other sites can't use. Start the session after calling this. */
function login_cookie(string $name): void {
    session_name($name);
    session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => !in_array(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0], ['localhost', '127.0.0.1'], true)]);
    ini_set('session.use_strict_mode', '1');
}

function log_out(): void {
    $_SESSION = [];
    session_destroy();
    setcookie(session_name(), '', ['expires' => 1] + array_diff_key(session_get_cookie_params(), ['lifetime' => 0]));
}

/* Keeps one small file per tool: scrambled visitor address => times of recent uses. Old entries are dropped each time. */
function allow_visitor(string $tool, int $perVisitor, int $perSite, int $window): bool {
    $f = fopen(sys_get_temp_dir() . "/vanathar-$tool-" . md5(__DIR__) . '.json', 'c+');
    if (!$f || !flock($f, LOCK_EX)) return false;
    $d = json_decode(stream_get_contents($f), true) ?: [];
    $salt = $d['salt'] ?? bin2hex(random_bytes(16));
    $since = time() - $window;
    $hits = array_filter(array_map(fn($t) => array_values(array_filter($t, fn($s) => $s > $since)), $d['hits'] ?? []));
    $who = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', $salt);
    $ok = count($hits[$who] ?? []) < $perVisitor && array_sum(array_map('count', $hits)) < $perSite;
    if ($ok) $hits[$who][] = time();
    ftruncate($f, 0);
    rewind($f);
    fwrite($f, json_encode(['salt' => $salt, 'hits' => $hits]));
    fclose($f);
    return $ok;
}
