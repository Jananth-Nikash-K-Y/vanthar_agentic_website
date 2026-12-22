<?php
/* VanaThar Digital: Google's own test of a website (Lighthouse, through the free PageSpeed service), as if opened on a phone.
   GET                    → {"on": true|false}   is a key set up?
   POST {"url"}           → {"scores": {"speed": 43, "search": 77, "easy": 91, "safe": 100}, "shows": 6.2, "fix": ["..."]}
   When the test can't finish, the answer is {"fallback": true} and the page simply leaves it out.

   KEY: put it in a file called google.key one folder ABOVE the website folder, next to groq.key. */
declare(strict_types=1);
const CHECK_TEST = true; // from check.php we only need split_url(), not its own request handling
require __DIR__ . '/check.php';

function lighthouse_result(mixed $r): ?array {
    $l = $r['lighthouseResult'] ?? null;
    $scores = [];
    foreach (['speed' => 'performance', 'search' => 'seo', 'easy' => 'accessibility', 'safe' => 'best-practices'] as $ours => $theirs) {
        $s = $l['categories'][$theirs]['score'] ?? null;
        if (!is_numeric($s)) return null;
        $scores[$ours] = (int) round($s * 100);
    }
    $fix = [];
    foreach ($l['categories']['performance']['auditRefs'] ?? [] as $a) {
        $x = $l['audits'][$a['id'] ?? ''] ?? [];
        if (($a['group'] ?? '') !== 'metrics' && is_numeric($x['score'] ?? null) && $x['score'] < 0.5 && is_string($x['title'] ?? null)) $fix[] = mb_substr($x['title'], 0, 80);
    }
    $ms = $l['audits']['largest-contentful-paint']['numericValue'] ?? null;
    return ['scores' => $scores, 'shows' => is_numeric($ms) ? round($ms / 1000, 1) : null, 'fix' => array_slice($fix, 0, 3)];
}

json_headers();
$key = trim((string) @file_get_contents(__DIR__ . '/../../google.key'));
if ($_SERVER['REQUEST_METHOD'] === 'GET') reply(200, ['on' => $key !== '']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !from_our_page()) reply(403, ['error' => 'Use the form on the home page.']);
if ($key === '') reply(200, ['fallback' => true]);
$in = json_decode((string) file_get_contents('php://input', length: 4000), true);
try { [$scheme, $host, , $path] = split_url(is_string($in['url'] ?? null) && strlen($in['url']) <= 500 ? $in['url'] : ''); }
catch (Stop) { reply(400, ['fallback' => true]); }
if (!allow_visitor('google', 10, 300, 86400)) reply(200, ['fallback' => true]);

set_time_limit(90);
$ask = http_build_query(['url' => "$scheme://$host" . strtok($path, '?'), 'strategy' => 'mobile', 'key' => $key]); // the part after "?" can be private, so it stays here
foreach (['performance', 'seo', 'accessibility', 'best-practices'] as $c) $ask .= "&category=$c";
$c = curl_init((getenv('PSI_BASE') ?: 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed') . "?$ask"); // PSI_BASE is for tests only
curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 70]);
$out = curl_exec($c);
$status = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
if ($status !== 200) error_log("lighthouse status $status"); // never log the address or the key
reply(200, ($status === 200 ? lighthouse_result(json_decode((string) $out, true)) : null) ?? ['fallback' => true]);
