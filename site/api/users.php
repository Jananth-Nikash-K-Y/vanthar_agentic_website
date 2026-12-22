<?php
/* Logins for everyone: clients, the team and admins. Used by auth.php, client.php, team.php and admin.php. */
declare(strict_types=1);
require_once __DIR__ . '/db.php';

const IDLE = 3600; // an open team page logs out after an hour without use
const ALGO = PASSWORD_DEFAULT;
const RESET_MINUTES = 30;
// scrambled passwords that nobody has, so a wrong name takes as long as a wrong password
const NOBODY_ARGON = '$argon2id$v=19$m=65536,t=4,p=1$4Ak1e7XjmaS29KZj7Aa4sQ$6PHOr5Zz02I8i8dO/wGQ+vE5sKR833TmEed95t4Upmo';
const NOBODY_BCRYPT = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

function hash_password(string $p): string {
    return defined('PASSWORD_ARGON2ID') ? password_hash($p, PASSWORD_ARGON2ID) : password_hash($p, ALGO);
}

function new_password(): string {
    $letters = 'abcdefghjkmnpqrstuvwxyz23456789'; // no l, 1, o or 0: easy to mix up
    return implode('-', array_map(fn() => implode('', array_map(fn() => $letters[random_int(0, strlen($letters) - 1)], range(1, 4))), range(1, 4)));
}

/* The person when the name (or email) and password fit and the login is on. A wrong name takes as long as a wrong password. */
function find_user(string $login, string $password, array $roles): ?array {
    $in = implode(', ', array_fill(0, count($roles), '?'));
    $found = run("SELECT u.* FROM users u LEFT JOIN clients c ON c.id = u.client_id WHERE u.login = ? AND u.role IN ($in) AND (c.id IS NULL OR c.active = 1)", [$login, ...$roles])->fetchAll();
    if (!$found && str_contains($login, '@')) $found = run("SELECT u.* FROM users u LEFT JOIN clients c ON c.id = u.client_id WHERE u.email = ? AND u.role IN ($in) AND (c.id IS NULL OR c.active = 1)", [$login, ...$roles])->fetchAll();
    $u = count($found) === 1 ? $found[0] : null; // two logins with one email: only the login name works
    $fits = password_verify($password, $u['pass_hash'] ?? (defined('PASSWORD_ARGON2ID') ? NOBODY_ARGON : NOBODY_BCRYPT));
    if (!$u || !$fits || !$u['active']) return null;
    if (password_needs_rehash($u['pass_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : ALGO)) {
        run('UPDATE users SET pass_hash = ? WHERE id = ?', [$u['pass_hash'] = hash_password($password), $u['id']]);
    }
    return $u;
}

function log_in(array $u): void {
    session_start();
    session_regenerate_id(true);
    $_SESSION = ['user' => $u['id'], 'key' => hash('sha256', $u['pass_hash']), 'seen' => time()];
}

/* Whoever is logged in on this cookie, if their role fits. Anyone else gets a 401. */
function who_is_in(array $roles, bool $idle = false): array {
    if (!isset($_COOKIE[session_name()])) reply(401, ['error' => 'Please log in.']);
    session_start();
    $u = run('SELECT u.id, u.login, u.name, u.role, u.client_id, u.pass_hash FROM users u LEFT JOIN clients c ON c.id = u.client_id WHERE u.id = ? AND u.active = 1 AND (c.id IS NULL OR c.active = 1)', [$_SESSION['user'] ?? 0])->fetch();
    // a new password or a switched-off login ends every open session
    if (!$u || !in_array($u['role'], $roles, true) || !hash_equals($_SESSION['key'] ?? '', hash('sha256', $u['pass_hash'])) || $idle && time() - ($_SESSION['seen'] ?? 0) > IDLE) { log_out(); reply(401, ['error' => 'Please log in.']); }
    $_SESSION['seen'] = time();
    session_write_close(); // a long job must not hold up the page
    header('Cache-Control: no-store, private');
    unset($u['pass_hash']);
    actor($u);
    return $u;
}

/* Who is making a change, for the change log. */
function actor(?array $u = null): array {
    static $now = ['id' => null, 'name' => 'Terminal'];
    if ($u) $now = $u;
    return $now;
}

function log_change(?int $client, string $what, mixed $old = null, mixed $new = null, string $via = 'form'): void {
    $text = fn(mixed $v): ?string => $v === null ? null : mb_substr((string) $v, 0, 2000);
    run('INSERT INTO changes (at, user_id, who, client_id, via, what, old_value, new_value) VALUES (NOW(), ?, ?, ?, ?, ?, ?, ?)', [actor()['id'], actor()['name'], $client, $via, mb_substr($what, 0, 250), $text($old), $text($new)]);
}

/* THE OWNER'S KEY FILE: admin.key in the private folder. Line 1 is the login name, line 2 a password of 6 characters or more.
   At the next login on the team page that person becomes an admin (or gets the new password), and the file keeps only the scrambled one.
   This is also the way back in when nobody remembers a password. */
function read_owner_file(): void {
    $file = getenv('VANATHAR_ADMIN') ?: private_dir() . '/admin.key';
    [$owner, $key] = array_map('trim', preg_split('/\R/', trim((string) @file_get_contents($file), " \t\r\n\u{FEFF}"), 2)) + ['', ''];
    if ($owner === '' || strlen($key) < 6) return;
    $scrambled = password_get_info($key)['algo'] !== null;
    $u = run('SELECT id, role FROM users WHERE login = ?', [$owner])->fetch();
    if ($scrambled && $u || $u && $u['role'] === 'client') return;
    $hash = $scrambled ? $key : hash_password($key);
    if ($u) run("UPDATE users SET pass_hash = ?, active = 1, role = 'admin' WHERE id = ?", [$hash, $u['id']]);
    else run("INSERT INTO users (login, name, role, pass_hash) VALUES (?, ?, 'admin', ?)", [$owner, mb_substr($owner, 0, 80), $hash]);
    if (!$scrambled) @file_put_contents($file, "$owner\n$hash\n", LOCK_EX);
}

/* ---------- Password reset ---------- */

/* Makes a one-time code for every login that has this email or login name, and mails it. Says nothing about whether there was one. */
function ask_reset(string $who): void {
    foreach (run("SELECT u.id, u.name, u.login, u.email, u.role FROM users u LEFT JOIN clients c ON c.id = u.client_id WHERE (u.login = ? OR u.email = ?) AND u.email <> '' AND u.active = 1 AND (c.id IS NULL OR c.active = 1) LIMIT 5", [$who, $who])->fetchAll() as $u) {
        if (run('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND ends > NOW() + INTERVAL ' . (RESET_MINUTES - 5) . ' MINUTE', [$u['id']])->fetchColumn()) continue; // one mail in five minutes
        $code = bin2hex(random_bytes(32));
        run('INSERT INTO password_resets (code_hash, user_id, ends) VALUES (?, ?, NOW() + INTERVAL ' . RESET_MINUTES . ' MINUTE)', [hash('sha256', $code), $u['id']]);
        send_mail($u['email'], 'Choose a new password', "Hello $u[name],\n\nSomeone asked for a new password for your login \"$u[login]\".\n\nChoose it here within " . RESET_MINUTES . " minutes:\n" . site_url() . "/reset#$code\n\nIf it wasn't you, ignore this mail. Your old password still works.\n\nVanaThar Digital\n");
    }
}

/* Returns the role, so the page knows where to log in next. */
function use_reset(string $code, string $password): string {
    return all_or_nothing(function () use ($code, $password): string {
        $r = run('SELECT r.code_hash, u.id, u.role, u.client_id, u.login FROM password_resets r JOIN users u ON u.id = r.user_id WHERE r.code_hash = ? AND r.used = 0 AND r.ends > NOW() AND u.active = 1 FOR UPDATE', [hash('sha256', $code)])->fetch();
        if (!$r) throw new RuntimeException('This link is too old or was used already. Please ask for a new one.');
        set_password($r['id'], $r['role'], $password);
        run('UPDATE password_resets SET used = 1 WHERE user_id = ?', [$r['id']]);
        log_change($r['client_id'], "$r[login] chose a new password by email", via: 'mail');
        return $r['role'];
    });
}

function set_password(int $id, string $role, string $password): void {
    $least = $role === 'client' ? 8 : 10;
    if (mb_strlen($password) < $least || strlen($password) > 200) throw new RuntimeException("Use a password of at least $least characters.");
    run('UPDATE users SET pass_hash = ? WHERE id = ?', [hash_password($password), $id]);
}

/* ---------- Mail ---------- */

function site_url(): string { return rtrim(config()['SITE_URL'] ?? 'https://vanathar.com', '/'); } // never from the request, or a stranger could change the link

function send_mail(string $to, string $subject, string $text): bool {
    $from = config()['MAIL_FROM'] ?? 'grow@vanathar.com';
    return mail($to, $subject, $text, ['From' => "VanaThar Digital <$from>", 'Content-Type' => 'text/plain; charset=utf-8'], "-f$from");
}

/* ---------- Managing logins ---------- */

function clean_login(string $login): string {
    if (!preg_match('/^[a-z0-9._-]{3,40}$/iD', $login)) throw new RuntimeException('Use a login name of 3 to 40 letters, numbers, dots or dashes.');
    if (run('SELECT 1 FROM users WHERE login = ?', [$login])->fetchColumn()) throw new RuntimeException("\"$login\" is already there.");
    return $login;
}

function clean_email(string $email): string {
    $email = trim($email);
    if ($email !== '' && (strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL))) throw new RuntimeException('That email address doesn\'t look right.');
    return $email;
}

function clean_name(string $name): string {
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    if ($name === '' || mb_strlen($name) > 80) throw new RuntimeException('Give a name of up to 80 letters.');
    return $name;
}

/* Returns the new password. It is shown once and only its scrambled form is kept. */
function add_user(string $login, string $name, string $email, string $role, ?int $client): string {
    if (!in_array($role, ['client', 'team', 'admin'], true) || ($role === 'client') !== ($client !== null)) throw new RuntimeException('Choose what this person may do.');
    [$login, $name, $email] = [clean_login($login), clean_name($name), clean_email($email)];
    run('INSERT INTO users (login, email, name, role, client_id, pass_hash) VALUES (?, ?, ?, ?, ?, ?)', [$login, $email, $name, $role, $client, hash_password($p = new_password())]);
    log_change($client, "Added the login $login ($role)");
    return $p;
}

/* A login the person may manage: the team only client logins, an admin everyone. */
function managed_user(int $id): array {
    $u = run('SELECT id, login, name, email, role, client_id, active FROM users WHERE id = ?', [$id])->fetch();
    if (!$u || $u['role'] !== 'client' && (actor()['role'] ?? '') !== 'admin') throw new RuntimeException('That login isn\'t here.');
    return $u;
}

function user_password(int $id): string {
    $u = managed_user($id);
    run('UPDATE users SET pass_hash = ? WHERE id = ?', [hash_password($p = new_password()), $id]);
    log_change($u['client_id'], "Made a new password for $u[login]");
    return $p;
}

function user_change(int $id, string $name, string $email, bool $active, string $role): void {
    $u = managed_user($id);
    if ($u['role'] === 'client') $role = 'client';
    if (!in_array($role, $u['role'] === 'client' ? ['client'] : ['team', 'admin'], true)) throw new RuntimeException('Choose what this person may do.');
    if ($u['id'] === actor()['id'] && (!$active || $role !== 'admin')) throw new RuntimeException('You can\'t switch off your own login.'); // so there is always one admin
    run('UPDATE users SET name = ?, email = ?, active = ?, role = ? WHERE id = ?', [$name = clean_name($name), $email = clean_email($email), (int) $active, $role, $id]);
    log_change($u['client_id'], "Changed the login $u[login]", implode(', ', [$u['name'], $u['email'] ?: 'no email', $u['active'] ? 'on' : 'off', $u['role']]), implode(', ', [$name, $email ?: 'no email', $active ? 'on' : 'off', $role]));
}
