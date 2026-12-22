<?php
/* VanaThar Digital: the server part of the team area (team/). Roles "team" and "admin" only; admin jobs are marked below.
   GET  ?q=me|home|clients|client|report|changes|site|people|settings|chat   reads; lists come in pages of 25
   GET  ?file=<report>   the full file        GET ?page=<page>   a page picture of an older report
   POST ?piece=<report>&at=&last=&name=   one piece of a PDF or Word file       POST ?photo=<post>   a blog photo
   POST {"do": ...}      one change; every change is written to the change log with who did it */
declare(strict_types=1);
require __DIR__ . '/common.php';
require __DIR__ . '/data.php';
require __DIR__ . '/reading.php';

json_headers();
login_cookie('vanathar-team');
set_time_limit(180); // reading a long report part can take a while
try {
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($post && !from_our_page() || !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) reply(403, ['error' => 'Use the team area.']);
    $me = who_is_in(['team', 'admin'], idle: true);
    $admin = fn(): bool => $me['role'] === 'admin' ? true : throw new RuntimeException('Only an admin can do that.');
    $q = fn(string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
    $n = fn(string $k): int => (int) $q($k);

    if (!$post) {
        if (isset($_GET['file'])) send_report(run('SELECT id, month, file_type FROM reports WHERE id = ?', [$n('file')])->fetch() ?: reply(404, ['error' => 'That report isn\'t here.']));
        if (isset($_GET['page']) && $q('q') === '') send_jpeg('g' . $n('page') . '.jpg');
        reply(200, match ($q('q')) {
            'me' => ['id' => $me['id'], 'name' => $me['name'], 'role' => $me['role'], 'ai' => ai_reads_reports(), 'kinds' => KINDS, 'labels' => LABELS, 'max_pages' => MAX_PAGES, 'max_bytes' => MAX_FILE],
            'home' => (function () {
                require_once __DIR__ . '/backup.php';
                daily_backup();
                return ['waiting' => waiting_reports(), 'requests' => array_slice(request_list(), 0, 10), 'open' => (int) run('SELECT COUNT(*) FROM requests WHERE done = 0')->fetchColumn(),
                    'clients' => (int) run('SELECT COUNT(*) FROM clients WHERE active = 1')->fetchColumn(), 'missing' => run("SELECT c.id, c.name FROM clients c WHERE c.active = 1 AND NOT EXISTS (SELECT 1 FROM reports r WHERE r.client_id = c.id AND r.month = ? AND r.state = 'published') ORDER BY c.name LIMIT 50", [month_before(substr(today(), 0, 7))])->fetchAll(), 'month' => month_before(substr(today(), 0, 7))];
            })(),
            'clients' => team_clients($q('search'), $n('page')),
            'client' => client_detail($n('id')),
            'report' => report_detail($n('id')),
            'changes' => change_list($n('client') ?: null, $n('page')),
            'site' => ['posts' => post_list(), 'wins' => win_list(), 'requests' => request_list()],
            'chat' => ['messages' => chat_list_for($me['id'], $n('client'))],
            'people' => ['people' => $admin() ? run("SELECT id, login, name, email, role, active FROM users WHERE role <> 'client' ORDER BY active DESC, name")->fetchAll() : []],
            'settings' => $admin() ? ['ai' => setting('ai_reports') === 'on', 'key' => groq_key() !== '', 'usage' => run('SELECT area, model, requests, tokens FROM ai_usage WHERE day = CURDATE() ORDER BY area, model')->fetchAll(),
                'limit' => (int) setting('limit ' . PLAN_MODELS[0]) ?: FREE_REQUESTS, 'shares' => SHARES, 'bytes' => array_sum(array_map('filesize', glob(stored('*')) ?: [])), 'old' => old_reports(), 'keep' => KEEP_MONTHS, 'backup' => setting('backup_day')] : [],
            default => throw new RuntimeException('Unknown page.'),
        });
    }

    if (isset($_GET['piece'])) {
        $id = $n('piece');
        report_row($id);
        $type = add_piece($id, $n('at'), (string) file_get_contents('php://input', length: 2 * 1024 * 1024), $q('last') === '1');
        if ($type !== '') {
            new_file($id, $type, $q('name'));
            if ($type === 'docx') keep_text($id, docx_pages(stored("r$id.docx")));
        }
        reply(200, ['type' => $type]);
    }
    if (isset($_GET['photo'])) { save_photo($n('photo'), (string) file_get_contents('php://input', length: 4 * 1024 * 1024)); reply(200, ['ok' => true]); }

    $in = json_decode((string) file_get_contents('php://input', length: 1024 * 1024), true);
    $in = is_array($in) ? $in : [];
    $s = fn(string $k): string => is_string($in[$k] ?? null) ? $in[$k] : '';
    $i = fn(string $k): int => is_int($in[$k] ?? null) ? $in[$k] : 0;
    $on = fn(string $k): bool => ($in[$k] ?? null) === true;
    $list = fn(string $k): array => is_array($in[$k] ?? null) ? $in[$k] : [];
    $report = fn(int $id): array => ['report' => report_detail($id)];
    $of_metric = fn(int $id): int => metric_row($id)['report_id'];
    $of_place = fn(int $id): int => place_row($id)['report_id'];
    reply(200, (array) match ($s('do')) {
        // clients and their logins
        'client-add' => new_client(trim($s('login')), $s('name'), $s('kind'), $s('email')),
        'client-change' => change_client($i('id'), $s('name'), $s('kind'), $on('active')),
        'client-metrics' => choose_metrics($i('id'), $list('names')),
        'name-forget' => forget_name($i('id'), $s('written')),
        'days' => ['saved' => import_days_id($i('id'), $s('csv'))],
        'user-add' => ['password' => ($i('client') || $admin()) ? add_user(trim($s('login')), $s('name'), $s('email'), $i('client') ? 'client' : $s('role'), $i('client') ? client_row($i('client'))['id'] : null) : ''],
        'user-change' => user_change($i('id'), $s('name'), $s('email'), $on('active'), $s('role')),
        'user-password' => ['password' => user_password($i('id'))],
        'my-password' => (function () use ($me, $s) {
            if (!allow_visitor('mine', 10, 100, 900) || !find_user($me['login'], $s('old'), [$me['role']])) throw new RuntimeException('Your old password isn\'t right.');
            set_password($me['id'], $me['role'], $s('new'));
            log_change(null, "$me[login] changed their own password");
        })(),
        // reports
        'report-start' => ['id' => start_report($i('client'), $s('month'), $on('replace'))],
        'report-text' => (function () use ($i, $list) { keep_text($i('id'), array_combine(range(1, max(1, count($list('pages')))), array_values($list('pages')) ?: [''])); return read_step_state($i('id')); })(),
        'report-read' => read_step($i('id')),
        'report-stop' => (function () use ($i, $report) { run("UPDATE reports SET state = 'review' WHERE id = ? AND state = 'reading'", [$i('id')]); return $report($i('id')); })(),
        'report-publish' => (function () use ($i, $on, $report) { publish($i('id'), $on('on')); return $report($i('id')); })(),
        'report-summary' => (function () use ($i, $s, $report) { set_summary($i('id'), $s('text')); return $report($i('id')); })(),
        'report-mail' => ['sent' => mail_ready($i('id'))],
        'report-delete' => $admin() ? delete_report_id($i('id')) : null,
        'metric-set' => (function () use ($i, $s, $in, $report, $of_metric) { $r = $of_metric($i('id')); set_metric($i('id'), $in['value'] ?? ''); return $report($r); })(),
        'metric-name' => (function () use ($i, $s, $report, $of_metric) { $r = $of_metric($i('id')); rename_metric($i('id'), $s('name')); return $report($r); })(),
        'metric-delete' => (function () use ($i, $report, $of_metric) { $r = $of_metric($i('id')); delete_metric($i('id')); return $report($r); })(),
        'metric-add' => (function () use ($i, $s, $in, $report, $of_place) { add_metric($i('place'), $s('name'), $in['value'] ?? '', $s('unit')); return $report($of_place($i('place'))); })(),
        'place-add' => (function () use ($i, $s, $report) { add_place($i('report'), $s('name'), $s('kind')); return $report($i('report')); })(),
        'place-change' => (function () use ($i, $s, $report, $of_place) { change_place($i('id'), $s('name'), $s('kind'), $s('next')); return $report($of_place($i('id'))); })(),
        'place-delete' => (function () use ($i, $report, $of_place) { $r = $of_place($i('id')); delete_place($i('id')); return $report($r); })(),
        // chat
        'chat' => (function () use ($me, $i, $s) {
            require_once __DIR__ . '/chat.php';
            if (!allow_visitor('chat', 60, 200, 86400)) throw new RuntimeException('That\'s a lot for one day. Please go on tomorrow.');
            return chat($me['id'], $i('client'), $s('text'));
        })(),
        'chat-decide' => (function () use ($me, $i, $on) { require_once __DIR__ . '/chat.php'; return ['done' => decide($me['id'], $i('id'), $on('yes'))]; })(),
        // the website and settings
        'post' => ['id' => save_post($i('id'), $s('title'), $s('body'), $s('day'))],
        'post-delete' => delete_post($i('id')),
        'win' => add_win($s('name'), $s('about'), $s('body'), $on('allowed')),
        'win-delete' => delete_win($i('id')),
        'request-done' => set_done($i('id'), $on('on')),
        'ai' => (function () use ($admin, $on) {
            $admin();
            if ($on('on') && groq_key() === '') throw new RuntimeException('There is no AI key on the server yet.');
            setting('ai_reports', $on('on') ? 'on' : 'off');
            log_change(null, 'Switched AI reading of client reports ' . ($on('on') ? 'on' : 'off'));
        })(),
        default => throw new RuntimeException('Unknown action.'),
    });
} catch (PDOException $e) {
    error_log('team.php: ' . $e->getMessage());
    reply(503, ['error' => 'The database can\'t be opened right now. Please try again soon.']);
} catch (RuntimeException $e) {
    reply(400, ['error' => $e->getMessage()]);
}

function chat_list_for(int $user, int $client): array {
    require_once __DIR__ . '/chat.php';
    client_row($client);
    return chat_list($user, $client);
}

function read_step_state(int $id): array {
    $r = report_row($id);
    return ['done' => $r['state'] !== 'reading', 'read' => $r['read_to'], 'pages' => $r['page_count'], 'words' => (bool) run('SELECT 1 FROM chunks WHERE report_id = ? LIMIT 1', [$id])->fetchColumn()];
}
