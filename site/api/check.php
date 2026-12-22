<?php
/* VanaThar Digital: website health check.
   POST {"url": "example.com"} → opens that public page, reads it, asks the size of a few of its pictures and
   whether a few of its own links still work, and returns plain findings as JSON, with a short piece of its text ("page").
   Each finding has "found": what we saw on that page, so nobody has to take our word for it.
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
function fetch(string $url, int $timeout = 8, bool $verify = true, bool $head = false): array {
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
        CURLOPT_NOBODY => $head, // only the headers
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
function try_fetch(string $url, bool $head = false): ?array {
    try { $r = fetch($url, $head ? 3 : 5, true, $head); return $r['error'] ? null : $r; } catch (Stop) { return null; }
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

function read_html(string $html): DOMXPath {
    $doc = new DOMDocument();
    @$doc->loadHTML((preg_match('//u', $html) ? '<?xml encoding="utf-8">' : '') . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    return new DOMXPath($doc);
}

const TALKS = "//body//text()[not(ancestor::script or ancestor::style or ancestor::noscript or ancestor::template)]"; // the words people can read

function tidy(string $s, int $most = 90): string { return mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $s) ?? ''), 0, $most, '…', 'UTF-8'); }

/* The full address of something on the page, without the part after #. */
function resolve(string $to, array $page): string {
    $to = preg_replace('/#.*/s', '', trim($to));
    if ($to === '' || preg_match('#^(https?:)?//#i', $to) || $to[0] === '/') return $to === '' ? '' : absolute($to, $page);
    if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $to)) return ''; // tel:, mailto:, data:
    $dir = preg_replace('#[^/]*$#', '', parse_url($page['url'] ?? '', PHP_URL_PATH) ?: '/');
    return "{$page['scheme']}://{$page['host']}" . $dir . preg_replace('#^\./#', '', $to);
}

/* Asks a few of the page's own links whether they still work, and a few pictures how big they are. Headers only, at most 7 seconds. */
function look_around(array $page): array {
    $x = read_html($page['body']);
    $bare = fn(string $h): string => preg_replace('/^www\./', '', strtolower($h));
    $links = $pictures = [];
    foreach ($x->query('//a/@href') as $a) {
        $u = resolve($a->nodeValue, $page);
        if ($u !== '' && $bare((string) parse_url($u, PHP_URL_HOST)) === $bare($page['host']) && !preg_match('/log-?out|sign-?out|delete|remove|cart/i', $u) && $u !== ($page['url'] ?? '')) $links[$u] = tidy($a->ownerElement->textContent, 40);
    }
    foreach ($x->query('//img/@src') as $i) if (($u = resolve($i->nodeValue, $page)) !== '') $pictures[$u] = basename((string) parse_url($u, PHP_URL_PATH));
    $end = microtime(true) + 7;
    $r = ['links' => 0, 'broken' => [], 'pictures' => 0, 'bytes' => 0, 'big' => []];
    foreach (array_slice($links, 0, 6, true) as $u => $name) {
        if (microtime(true) > $end) break;
        $h = try_fetch($u, true);
        if (!$h) continue;
        $r['links']++;
        if (in_array($h['status'], [404, 410], true) && in_array(try_fetch($u)['status'] ?? 0, [404, 410], true)) $r['broken'][] = $name !== '' ? $name : (parse_url($u, PHP_URL_PATH) ?: $u); // some servers answer header requests wrongly
    }
    foreach (array_slice($pictures, 0, 8, true) as $u => $name) {
        if (microtime(true) > $end) break;
        $size = (int) (try_fetch($u, true)['headers']['content-length'] ?? 0);
        if ($size < 1) continue;
        $r['pictures']++;
        $r['bytes'] += $size;
        if ($size > 400000) $r['big'][] = tidy($name, 40) . ' (' . size_words($size) . ')';
    }
    return $r;
}

function size_words(int $bytes): string { return $bytes >= 1e6 ? round($bytes / 1e6, 1) . ' MB' : round($bytes / 1000) . ' KB'; }

/* Every check: ok is true, false, or null when it could not be judged. weight orders the fixes. found is what we saw. */
function analyse(array $page, ?array $plain, ?array $robots, ?array $sitemap, ?array $around = null): array {
    $html = $page['body'];
    $x = read_html($html);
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
    foreach ($x->query(TALKS) as $t) $words .= ' ' . $t->nodeValue;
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
    $add = function (string $area, ?bool $ok, int $weight, string $service, string $good, string $bad, string $why, string $found = '') use (&$c) {
        $c[] = ['area' => $area, 'ok' => $ok, 'weight' => $weight, 'service' => $service, 'text' => $ok ? $good : $bad, 'why' => $ok ? '' : $why, 'found' => $found];
    };
    $texts = fn(string $q, int $most): array => array_values(array_filter(array_map(fn($n) => tidy($n->textContent, 60), array_slice(iterator_to_array($x->query($q)), 0, $most)), fn($s) => $s !== ''));
    $quote = fn(array $list): string => $list ? '"' . implode('", "', $list) . '"' : '';

    $add('Speed', $page['wait'] < 0.8, $page['wait'] > 2 ? 85 : 60, 'websites', "Server answered in $wait", "Server took $wait to answer", 'Visitors wait this long before anything appears. Under 0.8 seconds is a good target.');
    $add('Speed', !empty($page['headers']['content-encoding']) || strlen($html) < 2000, 45, 'websites', 'Page is compressed', 'Page is not compressed', 'Turning on compression makes the same page download faster.');
    $add('Speed', $slowScripts <= 3, 40, 'websites', 'Few scripts hold the page up', "$slowScripts scripts hold the page up", 'The browser must load these before it can show the page.');
    if ($around && $around['pictures']) $add('Speed', !$around['big'], 58, 'websites', 'Pictures are a good size', count($around['big']) . ' very large picture' . (count($around['big']) === 1 ? '' : 's'), 'Large pictures make people on mobile data wait. Aim for under 400 KB each.', $around['big'] ? implode(', ', array_slice($around['big'], 0, 3)) : "{$around['pictures']} pictures we asked about: " . size_words($around['bytes']) . ' together');

    $add('Google basics', !$hidden && !$blocked, 100, 'seo', 'Google is allowed to list the page', 'Google is told not to list the page', $hidden ? 'A "noindex" setting keeps the page out of search results.' : 'The robots.txt file blocks the whole site.');
    $add('Google basics', $tl >= 15 && $tl <= 65, $tl ? 55 : 90, 'seo', 'Page title is a good length', $tl ? "Page title is too " . ($tl < 15 ? 'short' : 'long') . " ($tl characters)" : 'Page title is missing', 'The title is the headline people see on Google. Aim for 15 to 65 characters.', $tl ? $quote([tidy($title, 110)]) : '');
    $add('Google basics', $dl >= 50 && $dl <= 170, $dl ? 50 : 75, 'seo', 'Page description is a good length', $dl ? "Page description is too " . ($dl < 50 ? 'short' : 'long') . " ($dl characters)" : 'Page description is missing', 'Google often shows this under your title. Aim for 50 to 170 characters.', $dl ? $quote([tidy($desc, 150)]) : '');
    $add('Google basics', $seen($h1 === 1), 48, 'content', 'One clear main heading', $h1 ? "$h1 main headings" : ($drawnByJs ? 'Main heading: could not tell' : 'No main heading found'), $h1 || !$drawnByJs ? 'One main heading tells people and Google what the page is about.' : $unsure, $quote($texts('//h1', 3)));
    $add('Google basics', $noAlt === 0 ? ($imgs || !$drawnByJs ? true : null) : false, 42, 'seo', $imgs ? 'Images have descriptions' : 'No images without descriptions', $noAlt ? "$noAlt of $imgs images have no description" : 'Image descriptions: could not tell', $noAlt ? 'Descriptions help Google Images and people who use screen readers.' : $unsure, $noAlt ? implode(', ', array_filter(array_map(fn($n) => tidy(basename((string) parse_url($n->nodeValue, PHP_URL_PATH)), 40), array_slice(iterator_to_array($x->query('//img[not(@alt)]/@src')), 0, 3)))) : '');
    $add('Google basics', (bool) $hasMap, 35, 'seo', 'Sitemap found', 'No sitemap in the usual places', 'A sitemap helps Google find all your pages.');

    $types = [];
    foreach ($x->query('//script[@type="application/ld+json"]') as $s) if (preg_match_all('/"@type"\s*:\s*"([A-Za-z]{2,40})"/', $s->textContent, $m)) $types = [...$types, ...$m[1]];
    $types = array_values(array_unique($types));
    $add('Google basics', (bool) $types, 30, 'seo', 'Business details written for Google', 'No business details written for Google', 'Hidden labels can tell Google your name, address, phone and opening hours.', implode(', ', array_slice($types, 0, 5)));
    $canonical = resolve((string) $x->query("//link[@rel='canonical']/@href")->item(0)?->nodeValue, $page);
    $other = $canonical !== '' ? (string) parse_url($canonical, PHP_URL_HOST) : '';
    if ($other !== '' && preg_replace('/^www\./', '', strtolower($other)) !== preg_replace('/^www\./', '', $page['host'])) $add('Google basics', false, 88, 'seo', '', 'Google is sent to a different website', 'The page says another address is the real one, so Google may list that one.', $other);

    $heads = $x->query('//h1|//h2|//h3|//h4');
    $jump = '';
    $last = 0;
    foreach ($heads as $h) { $level = (int) $h->nodeName[1]; if ($last && $level > $last + 1 && $jump === '') $jump = '"' . tidy($h->textContent, 60) . '"'; $last = $level; }
    $number = preg_match_all('/[\p{L}\p{N}][\p{L}\p{M}\p{N}\'’-]*/u', $words) ?: 0;
    $about = $quote($texts('//h2', 4));
    $add('Content', $seen($number >= 200), 46, 'content', "Enough to read ($number words)", $drawnByJs ? 'Amount of text: could not tell' : "Very little to read ($number words)", $drawnByJs ? $unsure : 'People and Google need a few paragraphs about what you do, where you are and who you help.');
    $add('Content', $seen($heads->length >= 3), 36, 'content', "Text is split under $heads->length headings", $drawnByJs ? 'Headings: could not tell' : 'Few headings to guide the reader', $drawnByJs ? $unsure : 'Most people skim. Headings help them find the part they need.', $about);
    if ($jump !== '') $add('Content', false, 22, 'content', '', 'Headings skip a level', 'Screen readers use the order of headings like a table of contents.', "The jump is at $jump");
    if (preg_match_all('/(?:©|\(c\)|copyright)[^\d]{0,30}((?:19|20)\d\d)(?:\s*[-–]\s*((?:19|20)\d\d))?/iu', $words, $m, PREG_SET_ORDER)) {
        $year = max(array_map(fn($y) => (int) ($y[2] ?? $y[1]), $m));
        if ($year < (int) date('Y') - 1) $add('Content', false, 34, 'content', '', "The page still says $year", 'An old year makes people wonder if you are still open.', tidy($m[0][0], 60));
    }
    if ($around && $around['links']) $add('Content', !$around['broken'], 70, 'websites', "The {$around['links']} links we tried work", count($around['broken']) . " of {$around['links']} links we tried " . (count($around['broken']) === 1 ? 'is' : 'are') . ' broken', 'People who tap it reach an error page and may leave.', $quote(array_slice($around['broken'], 0, 3)));

    $add('Phones', (bool) preg_match('/width\s*=\s*device-width|initial-scale\s*=\s*1(\.0*)?\s*(,|;|$)/', $viewport), 95, 'websites', 'Set up for phone screens', 'Not set up for phone screens', 'Phones will show a tiny desktop page that people must zoom.');
    $add('Phones', !preg_match('/user-scalable\s*=\s*(no|0)|maximum-scale\s*=\s*1(\.0*)?\s*(,|$)/', $viewport), 38, 'websites', 'People can zoom in', 'Zooming is switched off', 'People with weaker eyesight need to zoom.');

    $add('Contact', $seen($tap > 0), 80, 'websites', 'One-tap call, email or WhatsApp link', $drawnByJs ? 'One-tap contact link: could not tell' : 'No one-tap call, email or WhatsApp link', $drawnByJs ? $unsure : 'A link people can tap makes it easier to get in touch.');
    $add('Contact', $seen($tap > 0 || $forms > 0 || $count("//a[contains(" . sprintf($lower, '@href') . ",'contact')]") > 0), 78, 'websites', 'Clear way to get in touch', $drawnByJs ? 'Way to get in touch: could not tell' : 'No contact form or contact page link', $drawnByJs ? $unsure : 'Interested visitors have no obvious next step.');
    $add('Sharing', $meta('property', 'og:image') !== '', 44, 'social', 'Has a picture for shared links', 'No picture for shared links', 'Links shared on WhatsApp or Facebook may look plain without one.');

    $social = [];
    foreach (['facebook.com' => 'Facebook', 'instagram.com' => 'Instagram', 'youtube.com' => 'YouTube', 'linkedin.com' => 'LinkedIn', 'x.com' => 'X', 'twitter.com' => 'X'] as $site => $name)
        if ($count("//a[contains(@href,'//$site/') or contains(@href,'.$site/')]")) $social[$name] = $name;
    $add('Sharing', $seen((bool) $social), 20, 'social', 'Links to your social pages', $drawnByJs ? 'Social links: could not tell' : 'No links to social pages', $drawnByJs ? $unsure : 'If you have a Facebook or Instagram page, link to it so visitors can follow you.', implode(', ', $social));
    $lang = tidy((string) $x->query('/html/@lang')->item(0)?->nodeValue, 20);
    $add('Phones', $lang !== '', 18, 'websites', 'The page says which language it is in', 'The page doesn\'t say which language it is in', 'Phones use this to read the page aloud and to offer a translation.', $lang);

    $add('Safety', $secure, 98, 'websites', 'Secure connection works', $page['badCert'] ? 'Security certificate has a problem' : 'No secure connection (https)', 'Browsers warn visitors that the site is not secure.');
    if ($page['scheme'] === 'https') $add('Safety', $toHttps, 52, 'websites', 'Old http links move to https', $toHttps === null ? 'Could not test old http links' : 'Old http links stay insecure', $toHttps === null ? 'The plain http address did not answer.' : 'People using an old link land on the insecure version.');
    return $c;
}

/* A short piece of the page's own words, so the AI (ask.php) can tell what the business is. */
function gist(string $html): string {
    $words = '';
    foreach (read_html($html)->query('//title//text() | //meta[@name="description"]/@content | //body//text()[not(ancestor::script or ancestor::style or ancestor::noscript)]') as $t) $words .= ' ' . $t->nodeValue;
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
    'unreachable' => [422, 'We couldn\'t connect to that website. It may be down, or it may refuse automatic visits. If it opens for you, ask us and we\'ll look at it by hand.'],
    'redirects' => [422, 'That website keeps redirecting, so we couldn\'t reach a page.'],
];
$deadline = microtime(true) + TIME_BUDGET;

try {
    if ($typed === '' || strlen($typed) > 500) throw new Stop('address');
    $start = $hasScheme ? $typed : "https://$typed";
    split_url($start);
    if (!allow_visitor('check', PER_VISITOR, PER_SITE, WINDOW)) reply(429, ['error' => 'You\'ve used our free checks for now. Nothing is wrong with the website. Please try again in about ten minutes.']);

    try { $page = open_page($start); }
    catch (Stop $e) {
        if ($hasScheme || $e->getMessage() !== 'unreachable') throw $e;
        $page = open_page("http://$typed"); // no https at all: check the plain version and say so
    }
    if ($page['status'] >= 400) reply(422, ['error' => in_array($page['status'], [401, 403, 406, 429, 503], true) ? "That website doesn't let automatic checks in (error {$page['status']}). That is its own safety setting, not a fault we found. Ask us and we'll look at it by hand." : "That website answered with an error ({$page['status']}), so there is no page to check. Is the address right?"]);
    if (!str_contains(strtolower($page['headers']['content-type'] ?? 'text/html'), 'html') || trim($page['body']) === '') reply(422, ['error' => 'That address didn\'t return a web page we can read.']);

    $root = "{$page['scheme']}://{$page['host']}";
    $checks = analyse(
        $page,
        $page['scheme'] === 'https' ? try_fetch("http://{$page['host']}/") : null,
        try_fetch("$root/robots.txt"),
        try_fetch("$root/sitemap.xml"),
        look_around($page),
    );
    reply(200, ['site' => $page['host'], 'scheme' => $page['scheme'], 'checks' => $checks, 'page' => gist($page['body'])]);
} catch (Stop $e) {
    reply(...[$say[$e->getMessage()][0], ['error' => $say[$e->getMessage()][1]]]);
}
