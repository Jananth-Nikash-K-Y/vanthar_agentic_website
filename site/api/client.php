<?php
/* VanaThar Digital: a logged-in client's own numbers. Logging in and out is in auth.php.
   The client always comes from the login, never from the address or the request.
   GET               → {"name", "start", "phone": [...], "computer": [...], "enquiries": [...], "months": [...], "report": {"now", "before"} or null, "requests": [...]}, or 401
   GET ?month=2026-11 → {"now", "before"}, one published month and the one before it
   GET ?pdf=<report> → that report's full file      GET ?page=<page> → one page of an older report as a picture
   POST {"ask","body"}  → {"requests": [...]}, a suggestion or problem
   POST {"question"}    → {"answer", "from": [{"month", "page", "report", "file"}]}, from the client's own published reports */
declare(strict_types=1);
require __DIR__ . '/common.php';
require __DIR__ . '/data.php';

json_headers();
login_cookie('vanathar');
try {
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($post && !from_our_page() || !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) reply(403, ['error' => 'Use the report page.']);
    $u = who_is_in(['client']);
    $id = $u['client_id'];
    $q = fn(string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
    if (!$post) {
        if (isset($_GET['page'])) {
            $page = run("SELECT p.id FROM pages p JOIN reports r ON r.id = p.report_id WHERE p.id = ? AND r.client_id = ? AND r.state = 'published'", [(int) $q('page'), $id])->fetchColumn();
            send_jpeg($page ? "g$page.jpg" : 'none');
        }
        if (isset($_GET['pdf'])) {
            $r = run("SELECT id, month, file_type FROM reports WHERE id = ? AND client_id = ? AND state = 'published'", [(int) $q('pdf'), $id])->fetch();
            $r ? send_report($r) : reply(404, ['error' => 'That report isn\'t here.']);
        }
        if (isset($_GET['month'])) reply(200, published_report($id, $q('month')) ?? reply(404, ['error' => 'That report isn\'t here.']));
        $months = published_months($id);
        $c = client_row($id);
        reply(200, ['name' => $c['name'], 'kind' => $c['kind']] + client_days($id) + ['months' => $months, 'report' => $months ? published_report($id, $months[0]) : null, 'requests' => client_requests($id)]);
    }
    $in = json_decode((string) file_get_contents('php://input', length: 8000), true);
    if (is_string($in['ask'] ?? null) && is_string($in['body'] ?? null)) {
        add_request($id, $in['ask'], $in['body']);
        reply(200, ['requests' => client_requests($id)]);
    }
    if (is_string($in['question'] ?? null)) {
        if (!allow_visitor('question', 30, 500, 86400)) reply(429, ['error' => 'That\'s many questions for one day. Please ask us on WhatsApp.']);
        require_once __DIR__ . '/reading.php';
        reply(200, answer_client($id, $in['question']));
    }
    reply(400, ['error' => 'Unknown action.']);
} catch (PDOException $e) {
    error_log('client.php: ' . $e->getMessage());
    reply(503, ['error' => 'We can\'t open this right now. Please try again soon.']);
} catch (RuntimeException $e) {
    reply(400, ['error' => $e->getMessage()]);
}
