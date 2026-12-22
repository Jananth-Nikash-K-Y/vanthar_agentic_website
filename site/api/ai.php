<?php
/* The only file that talks to Groq. Keeps the key away from the browser, counts what we use, shares the free limit
   between the public site, the clients and the team, and keeps answers so the same thing is never asked twice.
   KEY: groq.key in the private folder (one folder above the website), so it can never be downloaded. */
declare(strict_types=1);
require_once __DIR__ . '/common.php';

const PLAN_MODELS = ['openai/gpt-oss-120b', 'openai/gpt-oss-20b']; // second one is used when the first is busy or full
const FREE_REQUESTS = 100;  // a day for each model, until Groq tells us the real number
const SHARES = ['team' => 0.60, 'public' => 0.25, 'client' => 0.15]; // of the day's free requests

function groq_key(): string {
    $file = private_dir() . '/groq.key';
    return is_readable($file) ? trim((string) file_get_contents($file)) : '';
}

/* How the last call ended: status, and how many seconds Groq wants us to wait. */
function groq_state(?array $new = null): array {
    static $s = ['status' => 0, 'wait' => 0, 'limit' => 0];
    return $s = $new ?? $s;
}

/* One call to Groq. Returns the decoded answer, or null for any failure. */
function groq(string $path, array|string $body, int $timeout): ?array {
    $c = curl_init((getenv('GROQ_BASE') ?: 'https://api.groq.com/openai/v1') . $path); // GROQ_BASE is for tests only
    $headers = ['Authorization: Bearer ' . groq_key()];
    if (is_string($body)) $headers[] = 'Content-Type: application/json';
    $got = [];
    curl_setopt_array($c, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$got) { [$k, $v] = explode(':', $line, 2) + ['', '']; $got[strtolower(trim($k))] = trim($v); return strlen($line); },
    ]);
    $out = curl_exec($c);
    $status = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    groq_state(['status' => $status, 'wait' => (int) ceil((float) ($got['retry-after'] ?? 0)), 'limit' => (int) ($got['x-ratelimit-limit-requests'] ?? 0)]);
    if ($status !== 200) { error_log("groq $path status $status"); return null; } // never log what people said
    return json_decode((string) $out, true);
}

/* Runs a database job. When the database can't be opened, the public site still works without the counting. */
function counted(callable $job, mixed $else = null): mixed {
    try { require_once __DIR__ . '/db.php'; return $job(); } catch (PDOException $e) { error_log('ai.php: ' . $e->getMessage()); return $else; }
}

/* True while this area still has some of today's free requests for the model. */
function has_room(string $area, string $model): bool {
    return counted(fn() => (int) run('SELECT COALESCE(SUM(requests), 0) FROM ai_usage WHERE day = CURDATE() AND area = ? AND model = ?', [$area, $model])->fetchColumn() < SHARES[$area] * ((int) setting("limit $model") ?: FREE_REQUESTS), true);
}

function count_use(string $area, string $model, int $tokens): void {
    counted(function () use ($area, $model, $tokens) {
        run('INSERT INTO ai_usage VALUES (CURDATE(), ?, ?, 1, ?) ON DUPLICATE KEY UPDATE requests = requests + 1, tokens = tokens + VALUES(tokens)', [$area, $model, $tokens]);
        $limit = groq_state()['limit'];
        if ($limit > 0 && (int) setting("limit $model") !== $limit) setting("limit $model", (string) $limit);
    });
}

/* Asks the first model, then the second. $good turns the message into the answer, or null when it can't be used. */
function ask_ai(string $area, array $messages, callable $good, array $more = [], array $timeouts = [12, 8]): mixed {
    $wait = 0;
    foreach (PLAN_MODELS as $i => $model) {
        if (!has_room($area, $model)) { $wait = max($wait, 3600); continue; }
        $body = $more + ['model' => $model, 'messages' => $messages, 'reasoning_effort' => 'low', 'temperature' => 0.3, 'max_completion_tokens' => 1500];
        $r = groq('/chat/completions', (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $timeouts[$i]);
        count_use($area, $model, (int) ($r['usage']['total_tokens'] ?? 0));
        $answer = $r ? $good($r['choices'][0]['message'] ?? []) : null;
        if ($answer !== null) { ai_wait(0); return $answer; }
        if (groq_state()['status'] === 429) $wait = max($wait, groq_state()['wait'] ?: 60);
    }
    ai_wait($wait);
    return null;
}

/* Seconds to wait before asking again, after an ask_ai() that gave nothing. 0 = it wasn't a limit. */
function ai_wait(?int $new = null): int {
    static $w = 0;
    return $w = $new ?? $w;
}

function json_shape(string $name, array $properties): array {
    return ['response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => $name, 'strict' => true, 'schema' => shape($properties)]]];
}
function shape(array $properties): array { return ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($properties), 'properties' => (object) $properties]; }

/* An answer about a client's report, kept so the same question isn't sent twice. */
function kept(string $key, ?int $client, callable $make): mixed {
    $hash = hash('sha256', $key);
    $old = run('SELECT answer FROM ai_answers WHERE request_hash = ?', [$hash])->fetchColumn();
    if ($old !== false) return json_decode($old, true);
    $new = $make();
    if ($new !== null) run('INSERT IGNORE INTO ai_answers VALUES (?, ?, ?, NOW())', [$hash, $client, json_encode($new, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
    return $new;
}

/* True when every number above 10 in the answer was in the facts: the AI must not make up numbers. */
function numbers_known(string $answer, string $facts): bool {
    $find = fn(string $s): array => preg_match_all('/\d+/', preg_replace('/(?<=\d),(?=\d)/', '', $s), $m) ? $m[0] : [];
    return !array_filter(array_diff($find($answer), $find($facts)), fn($n) => (int) $n > 10);
}

/* Client reports go to Groq only after an admin has switched this on in the team area. */
function ai_reads_reports(): bool { return groq_key() !== '' && setting('ai_reports') === 'on'; }

/* Phone numbers, emails, UPI names, PAN, Aadhaar and card numbers are taken out before anything is kept or sent.
   ponytail: patterns only; people's names can't be found this way, so the upload page asks the team to leave them out. */
function hide_private(string $s): string {
    return preg_replace([
        '/[\w.+-]+@[\w-]+(?:\.[\w-]+)*/u',                           // email, UPI
        '/\b[A-Z]{5}\d{4}[A-Z]\b/',                                 // PAN
        '/(?<![\d,.])(?:\d{4}[ -]){3}\d{1,7}(?!,?\d)|(?<![\d,.])\d{15,19}(?![,.]?\d)/', // cards
        '/(?<![\d,.])\d{4}[ -]\d{4}[ -]\d{4}(?!,?\d)/',           // Aadhaar
        '/(?<![\d,.])(?:\+91[ -]?|0)?[6-9]\d{4}[ -]?\d{5}(?![,.]?\d)/', // Indian mobile
        '/(?<!\d)\+\d{1,3}[ -]?\d{3,5}[ -]?\d{3,5}(?:[ -]?\d{2,5})?(?!\d)/', // other countries
    ], ['[email]', '[id]', '[card]', '[id]', '[phone]', '[phone]'], $s) ?? '';
}
