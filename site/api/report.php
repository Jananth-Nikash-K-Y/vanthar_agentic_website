<?php
/* VanaThar Digital: live numbers for the demo report.
   GET → {"start": "YYYY-MM-DD", "computer": [98 daily views], "phone": [98 daily views]}
   The numbers are public: people reading the "Thar Desert" page on Wikipedia, up to yesterday (Wikimedia open data, CC0).
   Our server asks once every few hours and keeps the answer, so visitors are never sent to Wikimedia. */
declare(strict_types=1);
require_once __DIR__ . '/common.php';

const DAYS = 98;
const KEEP = 14400;     // ask again after four hours
const RETRY = 300;      // after a failure, wait five minutes

/* Turns the two Wikimedia answers into one complete run of days, or null when too much is missing. */
function merge_days(?array $computer, ?array $phone): ?array {
    $by = fn(?array $r): array => array_column(array_map(fn($i) => [substr((string) ($i['timestamp'] ?? ''), 0, 8), (int) ($i['views'] ?? 0)], is_array($r['items'] ?? null) ? $r['items'] : []), 1, 0);
    [$c, $p] = [$by($computer), $by($phone)];
    $both = array_keys(array_intersect_key($c, $p));
    if (count($both) < DAYS) return null;
    sort($both);
    $days = array_slice($both, -DAYS);
    $first = DateTimeImmutable::createFromFormat('!Ymd', (string) $days[0], new DateTimeZone('UTC'));
    if (!$first || $first->modify('+' . (DAYS - 1) . ' days')->format('Ymd') !== (string) $days[DAYS - 1]) return null; // a day is missing
    return ['start' => $first->format('Y-m-d'), 'computer' => array_map(fn($d) => $c[$d], $days), 'phone' => array_map(fn($d) => $p[$d], $days)];
}

function views(string $device): ?array {
    $from = gmdate('Ymd', time() - (DAYS + 4) * 86400);
    $c = curl_init("https://wikimedia.org/api/rest_v1/metrics/pageviews/per-article/en.wikipedia/$device/user/Thar_Desert/daily/$from/" . gmdate('Ymd', time() - 86400));
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 5, CURLOPT_USERAGENT => 'website-report-demo/1.0']);
    $out = curl_exec($c);
    return curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200 ? json_decode((string) $out, true) : null;
}

if (defined('REPORT_TEST')) return; // tools/test_check.php loads the functions only

json_headers();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Allow: GET'); reply(405, ['error' => 'Read only.']); }
$file = sys_get_temp_dir() . '/vanathar-report-' . md5(__DIR__) . '.json';
$old = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
if (!is_array($old) || ($old['next'] ?? 0) < time()) {
    $new = merge_days(views('desktop'), views('mobile-web'));
    $old = ['data' => $new ?? $old['data'] ?? null, 'next' => time() + ($new ? KEEP : RETRY)];
    file_put_contents($file, json_encode($old), LOCK_EX);
}
$old['data'] ? reply(200, $old['data']) : reply(503, ['error' => 'No live numbers right now.']);
