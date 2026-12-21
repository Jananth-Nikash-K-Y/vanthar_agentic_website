<?php
/* The same jobs as the admin page, in a terminal. Run it in a terminal; see AGENT.md.
   php tools/client.php add <login> "<name>"        prints a new password once
   php tools/client.php password <login>            makes a new password
   php tools/client.php on|off <login>              switches a login on or off
   php tools/client.php import <login> <file.csv>   day,phone,computer,enquiries (a day already there is replaced)
   php tools/client.php list */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../site/api/db.php';

[, $do, $login, $third] = $argv + [null, 'help', '', ''];
try {
    echo match ($do) {
        'add' => "Added $login. Password, shown only once: " . add_client($login, $third),
        'password' => "New password for $login, shown only once: " . reset_password($login),
        'on', 'off' => set_active($login, $do === 'on') ?? "$login is $do.",
        'import' => import_days($login, (string) @file_get_contents($third)) . " days saved for $login.",
        'list' => implode("\n", array_map(fn($c) => "$c[login] | $c[name] | " . ($c['active'] ? 'on' : 'off') . " | $c[days] days in a row, latest " . ($c['last'] ?? 'none'), client_list())),
        default => 'Use: add, password, on, off, import or list. See the top of this file.',
    }, "\n";
} catch (RuntimeException $e) { // database errors are RuntimeExceptions too
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
