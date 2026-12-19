<?php
/* Shared by check.php and ask.php. Opening this file directly shows nothing. */
declare(strict_types=1);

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
