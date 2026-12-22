<?php
/* VanaThar Digital: website health check.
   POST {"url": "example.com"} → opens that public home page once, reads it, and returns plain findings as JSON,
   with a short piece of its text ("page").
   Nothing about the website is stored. A scrambled visitor address is kept only to limit how often the check runs.

   Safety: this fetches addresses typed by strangers, so every request (redirects too) goes through fetch(),
   which only allows public IPv4 addresses on ports 80/443 and connects to the exact address it checked. */
declare(strict_types=1);
require_once __DIR__ . '/common.php';

const WINDOW = 600;       // seconds
const PER_VISITOR = 5;    // checks per visitor per window
const PER_SITE = 60;      // checks for everyone together per window
const MAX_BYTES = 2000000;
const TIME_BUDGET = 22;   // seconds for all requests together

final class Stop extends RuntimeException {}

/* ---------- Safe fetching ---------- */

function is_public_ip(string $ip): bool {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    $n = ip2long($ip);
    // Ranges PHP's filter lets through: carrier NAT, protocol/test networks, 6to4 relay, multicast.
    foreach (['100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4'] as $range) {
        [$net, $bits] = explode('/', $range);
        $mask = -1 << (32 - (int) $bits);
        if (($n & $mask) === (ip2long($net) & $mask)) return false;
    }
    return true;
}

/* Returns [scheme, host, port, path] for an allowed address, or stops. */
function split_url(string $url): array {
    $p = parse_url($url);
    $scheme = strtolower($p['scheme'] ?? '');
    $host = strtolower(rtrim($p['host'] ?? '', '.'));
    if (!in_array($scheme, ['http', 'https'], true) || isset($p['user']) || isset($p['pass'])) throw new Stop('address');
    if (preg_match('/[^\x00-\x7f]/', $host) && function_exists('idn_to_ascii')) $host = (string) idn_to_ascii($host);
    // A real domain name: letters in the last part, so no raw IP addresses and no "localhost".
    if (strlen($host) > 253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/', $host)) throw new Stop('address');
    $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);
    if (!in_array($port, [80, 443], true)) throw new Stop('address');
    $path = ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
    return [$scheme, $host, $port, str_replace(["\r", "\n", ' '], ['', '', '%20'], $path)];
}

/* One request, no redirects followed. */
function fetch(string $url, int $timeout = 8, bool $verify = true): array {
    global $deadline;
    $left = (int) floor($deadline - microtime(true));
    if ($left < 1) throw new Stop('slow');
    [$scheme, $host, $port, $path] = split_url($url);
    $ips = gethostbynamel($host) ?: []; // ponytail: IPv4 only; add AAAA plus IPv6 range checks if an IPv6-only site ever matters
    if (!$ips) throw new Stop('notfound');
    foreach ($ips as $ip) if (!is_public_ip($ip)) throw new Stop('address');

    $headers = [];
    $body = '';
    $cut = false;
    $c = curl_init("$scheme://$host:$port$path");
    curl_setopt_array($c, [
        CURLOPT_RESOLVE => ["$host:$port:{$ips[0]}"], // connect to the address just checked, never a second lookup
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_PROXY => '',
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => min(5, $left),
        CURLOPT_TIMEOUT => min($timeout, $left),
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; WebsiteHealthCheck/1.0)',
        CURLOPT_HTTPHEADER => ["Host: $host", 'Accept: text/html,*/*;q=0.5'],
        CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$headers) {
            if (count($headers) < 200 && str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $headers[strtolower(trim($k))] = trim($v);
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$body, &$cut) {
            $body .= $chunk;
            if (strlen($body) > MAX_BYTES) { $cut = true; return 0; } // enough; stop the download
            return strlen($chunk);
        },
    ]);
    curl_exec($c);
    return [
        'url' => "$scheme://$host$path", 'host' => $host, 'scheme' => $scheme,
        'error' => $cut ? 0 : curl_errno($c),
        'status' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE),
        'wait' => curl_getinfo($c, CURLINFO_STARTTRANSFER_TIME) - curl_getinfo($c, CURLINFO_PRETRANSFER_TIME),
        'headers' => $headers, 'body' => $body,
    ];
}

function is_cert_error(int $errno): bool { return in_array($errno, [51, 58, 60, 77, 83], true); }

/* Opens a page and follows up to 4 redirects, checking each address again. */
function open_page(string $url): array {
    $badCert = false;
    for ($i = 0; $i < 5; $i++) {
        $r = fetch($url);
        if (is_cert_error($r['error'])) { $badCert = true; $r = fetch($url, 8, false); } // read it anyway; nothing private is sent
        if ($r['error'] === 28) throw new Stop('slow');
        if ($r['error']) throw new Stop('unreachable');
        if ($r['status'] < 300 || $r['status'] >= 400 || empty($r['headers']['location'])) return $r + ['badCert' => $badCert];
        $url = absolute($r['headers']['location'], $r);
    }
    throw new Stop('redirects');
}

function absolute(string $to, array $from): string {
    if (preg_match('#^https?://#i', $to)) return $to;
    if (str_starts_with($to, '//')) return $from['scheme'] . ':' . $to;
    if (str_starts_with($to, '/')) return "{$from['scheme']}://{$from['host']}$to";
    return "{$from['scheme']}://{$from['host']}/" . ltrim($to, './');
}

/* A side request that may fail without spoiling the check. */
function try_fetch(string $url): ?array {
    try { $r = fetch($url, 5); return $r['error'] ? null : $r; } catch (Stop) { return null; }
}

/* ---------- Reading the page ---------- */

/* True when robots.txt tells every search engine to stay away from the whole site. */
function robots_blocks_all(string $txt): bool {
    $applies = false; $inRules = false; $blocked = false;
    foreach (preg_split('/\R/', $txt) as $line) {
        $line = trim(preg_replace('/#.*/', '', $line));
        if (!preg_match('/^([a-z-]+)\s*:\s*(.*)$/i', $line, $m)) continue;
        $key = strtolower($m[1]);
        if ($key === 'user-agent') {
            if ($inRules) { $applies = false; $inRules = false; }
            if (in_array(strtolower($m[2]), ['*', 'googlebot'], true)) $applies = true;
        } elseif ($key === 'disallow' || $key === 'allow') {
            $inRules = true;
            if ($applies && $m[2] === '/') $blocked = $key === 'disallow';
        }
    }
    return $blocked;
}

/* Every check: ok is true, false, or null when it could not be judged. weight orders the fixes. */
function analyse(array $page, ?array $plain, ?array $robots, ?array $sitemap): array {
    $doc = new DOMDocument();
    $html = $page['body'];
    $utf8 = preg_match('//u', $html) ? '<?xml encoding="utf-8">' : '';
    @$doc->loadHTML($utf8 . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $x = new DOMXPath($doc);
    $lower = "translate(%s,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')";
    $meta = function (string $attr, string $name) use ($x, $lower): string {
        $n = $x->query('//meta[' . sprintf($lower, "@$attr") . "='$name']/@content")->item(0);
        return $n ? trim($n->nodeValue) : '';
    };
    $count = fn(string $q): int => $x->query($q)->length;
    $len = fn(string $s): int => preg_match_all('/./us', $s) ?: strlen($s);

    $title = trim(preg_replace('/\s+/u', ' ', $x->query('//head/title | //title[not(ancestor::svg)]')->item(0)?->textContent ?? '') ?? '');
    $desc = $meta('name', 'description');
    $viewport = strtolower($meta('name', 'viewport'));
    $robotsMeta = strtolower($meta('name', 'robots') . ' ' . $meta('name', 'googlebot') . ' ' . ($page['headers']['x-robots-tag'] ?? ''));
    $h1 = $count('//h1');
    $imgs = $count('//img');
    $noAlt = $count('//img[not(@alt)]');
    $slowScripts = $count('//head//script[@src][not(@async)][not(@defer)][not(@type="module")]');
    $tap = $count("//a[starts-with(@href,'tel:') or starts-with(@href,'mailto:') or contains(@href,'wa.me/') or contains(@href,'api.whatsapp.com')]");
    $forms = $count("//form[.//textarea or .//input[@type='email' or @type='tel']]");

    $words = '';
    foreach ($x->query('//body//text()[not(ancestor::script or ancestor::style or ancestor::noscript)]') as $t) $words .= ' ' . $t->nodeValue;
    // Pages drawn by JavaScript look empty from here, so what is missing can't be called missing.
    $drawnByJs = $len(trim(preg_replace('/\s+/u', ' ', $words) ?? '')) < 250 && $count('//script') > 0;
    $seen = fn(bool $ok): ?bool => $ok ? true : ($drawnByJs ? null : false);
    $unsure = 'This page is drawn by JavaScript, so we could not tell from outside.';

    $wait = $page['wait'] < 0.1 ? 'under 0.1s' : round($page['wait'], 1) . 's';
    $tl = $len($title);
    $dl = $len($desc);
    $secure = $page['scheme'] === 'https' && !$page['badCert'];
    $toHttps = $plain ? str_starts_with(strtolower($plain['headers']['location'] ?? ''), 'https://') : null;
    $hidden = (bool) preg_match('/\b(noindex|none)\b/', preg_replace('/max-[a-z]+-preview\s*:\s*\w+/', '', $robotsMeta));
    $blocked = $robots && $robots['status'] === 200 && robots_blocks_all($robots['body']);
    $hasMap = ($robots && $robots['status'] === 200 && preg_match('/^\s*sitemap\s*:/im', $robots['body']))
        || ($sitemap && $sitemap['status'] === 200 && preg_match('/<(urlset|sitemapindex)\b/i', $sitemap['body']));

    $c = [];
    $add = function (string $area, ?bool $ok, int $weight, string $service, string $good, string $bad, string $why) use (&$c) {
        $c[] = ['area' => $area, 'ok' => $ok, 'weight' => $weight, 'service' => $service, 'text' => $ok ? $good : $bad, 'why' => $ok ? '' : $why];
    };

    $add('Speed', $page['wait'] < 0.8, $page['wait'] > 2 ? 85 : 60, 'websites', "Answers quickly ($wait)", "Slow to answer ($wait)", 'Visitors wait this long before anything appears. Under 0.8 seconds is a good target.');
    $add('Speed', !empty($page['headers']['content-encoding']) || strlen($html) < 2000, 45, 'websites', 'Page is compressed', 'Page is not compressed', 'Turning on compression makes the same page download faster.');
    $add('Speed', $slowScripts <= 3, 40, 'websites', 'Few scripts hold the page up', "$slowScripts scripts hold the page up", 'The browser must load these before it can show the page.');

    $add('Google basics', !$hidden && !$blocked, 100, 'seo', 'Google is allowed to list the page', 'Google is told not to list the page', $hidden ? 'A "noindex" setting keeps the page out of search results.' : 'The robots.txt file blocks the whole site.');
    $add('Google basics', $tl >= 15 && $tl <= 65, $tl ? 55 : 90, 'seo', 'Page title is a good length', $tl ? "Page title is too " . ($tl < 15 ? 'short' : 'long') . " ($tl characters)" : 'Page title is missing', 'The title is the headline people see on Google. Aim for 15 to 65 characters.');
    $add('Google basics', $dl >= 50 && $dl <= 170, $dl ? 50 : 75, 'seo', 'Page description is a good length', $dl ? "Page description is too " . ($dl < 50 ? 'short' : 'long') . " ($dl characters)" : 'Page description is missing', 'Google often shows this under your title. Aim for 50 to 170 characters.');
    $add('Google basics', $seen($h1 === 1), 48, 'content', 'One clear main heading', $h1 ? "$h1 main headings" : ($drawnByJs ? 'Main heading: could not tell' : 'No main heading found'), $h1 || !$drawnByJs ? 'One main heading tells people and Google what the page is about.' : $unsure);
    $add('Google basics', $noAlt === 0 ? ($imgs || !$drawnByJs ? true : null) : false, 42, 'seo', $imgs ? 'Images have descriptions' : 'No images without descriptions', $noAlt ? "$noAlt of $imgs images have no description" : 'Image descriptions: could not tell', $noAlt ? 'Descriptions help Google Images and people who use screen readers.' : $unsure);
    $add('Google basics', (bool) $hasMap, 35, 'seo', 'Sitemap found', 'No sitemap in the usual places', 'A sitemap helps Google find all your pages.');

    $add('Phones', (bool) preg_match('/width\s*=\s*device-width|initial-scale\s*=\s*1(\.0*)?\s*(,|;|$)/', $viewport), 95, 'websites', 'Set up for phone screens', 'Not set up for phone screens', 'Phones will show a tiny desktop page that people must zoom.');
    $add('Phones', !preg_match('/user-scalable\s*=\s*(no|0)|maximum-scale\s*=\s*1(\.0*)?\s*(,|$)/', $viewport), 38, 'websites', 'People can zoom in', 'Zooming is switched off', 'People with weaker eyesight need to zoom.');

    $add('Contact', $seen($tap > 0), 80, 'websites', 'One-tap call, email or WhatsApp link', $drawnByJs ? 'One-tap contact link: could not tell' : 'No one-tap call, email or WhatsApp link', $drawnByJs ? $unsure : 'A link people can tap makes it easier to get in touch.');
    $add('Contact', $seen($tap > 0 || $forms > 0 || $count("//a[contains(" . sprintf($lower, '@href') . ",'contact')]") > 0), 78, 'websites', 'Clear way to get in touch', $drawnByJs ? 'Way to get in touch: could not tell' : 'No contact form or contact page link', $drawnByJs ? $unsure : 'Interested visitors have no obvious next step.');
    $add('Sharing', $meta('property', 'og:image') !== '', 44, 'social', 'Has a picture for shared links', 'No picture for shared links', 'Links shared on WhatsApp or Facebook may look plain without one.');

    $add('Safety', $secure, 98, 'websites', 'Secure connection works', $page['badCert'] ? 'Security certificate has a problem' : 'No secure connection (https)', 'Browsers warn visitors that the site is not secure.');
    if ($page['scheme'] === 'https') $add('Safety', $toHttps, 52, 'websites', 'Old http links move to https', $toHttps === null ? 'Could not test old http links' : 'Old http links stay insecure', $toHttps === null ? 'The plain http address did not answer.' : 'People using an old link land on the insecure version.');
    return $c;
}

/* A short piece of the page's own words, so the AI (ask.php) can tell what the business is. */
function gist(string $html): string {
    $doc = new DOMDocument();
    @$doc->loadHTML((preg_match('//u', $html) ? '<?xml encoding="utf-8">' : '') . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $words = '';
    foreach ((new DOMXPath($doc))->query('//title//text() | //meta[@name="description"]/@content | //body//text()[not(ancestor::script or ancestor::style or ancestor::noscript)]') as $t) $words .= ' ' . $t->nodeValue;
    return mb_substr(trim(preg_replace('/\s+/u', ' ', $words) ?? ''), 0, 900);
}

/* ---------- Request ---------- */

if (defined('CHECK_TEST')) return; // tools/test_check.php loads the functions only

json_headers();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); reply(405, ['error' => 'Use the form on the home page.']); }
if (!from_our_page()) reply(403, ['error' => 'Use the form on the home page.']);

$in = json_decode((string) file_get_contents('php://input', false, null, 0, 4000), true);
$typed = is_array($in) && is_string($in['url'] ?? null) ? trim($in['url']) : '';
$hasScheme = (bool) preg_match('#^[a-z][a-z0-9+.-]*://#i', $typed);

$say = [
    'address' => [400, 'That doesn\'t look like a public website address. Try something like example.com.'],
    'notfound' => [422, 'We couldn\'t find that website. Please check the spelling.'],
    'slow' => [422, 'That website took too long to answer, so we stopped. Please try again later.'],
    'unreachable' => [422, 'We couldn\'t connect to that website. It may be down or refusing automatic visits.'],
    'redirects' => [422, 'That website keeps redirecting, so we couldn\'t reach a page.'],
];
$deadline = microtime(true) + TIME_BUDGET;

try {
    if ($typed === '' || strlen($typed) > 500) throw new Stop('address');
    $start = $hasScheme ? $typed : "https://$typed";
    split_url($start);
    if (!allow_visitor('check', PER_VISITOR, PER_SITE, WINDOW)) reply(429, ['error' => 'That\'s a lot of checks in a short time. Please try again in about ten minutes.']);

    try { $page = open_page($start); }
    catch (Stop $e) {
        if ($hasScheme || $e->getMessage() !== 'unreachable') throw $e;
        $page = open_page("http://$typed"); // no https at all: check the plain version and say so
    }
    if ($page['status'] >= 400) reply(422, ['error' => "That website answered with an error ({$page['status']}). It may be blocking automatic visits, so we can't judge it fairly."]);
    if (!str_contains(strtolower($page['headers']['content-type'] ?? 'text/html'), 'html') || trim($page['body']) === '') reply(422, ['error' => 'That address didn\'t return a web page we can read.']);

    $root = "{$page['scheme']}://{$page['host']}";
    $checks = analyse(
        $page,
        $page['scheme'] === 'https' ? try_fetch("http://{$page['host']}/") : null,
        try_fetch("$root/robots.txt"),
        try_fetch("$root/sitemap.xml"),
    );
    reply(200, ['site' => $page['host'], 'scheme' => $page['scheme'], 'checks' => $checks, 'page' => gist($page['body'])]);
} catch (Stop $e) {
    reply(...[$say[$e->getMessage()][0], ['error' => $say[$e->getMessage()][1]]]);
}
