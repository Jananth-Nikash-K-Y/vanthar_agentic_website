<?php
/* The same jobs as the admin page, in a terminal. Run it in a terminal; see AGENT.md.
   php tools/client.php add <login> "<name>"        prints a new password once
   php tools/client.php password <login>            makes a new password
   php tools/client.php on|off <login>              switches a login on or off
   php tools/client.php import <login> <file.csv>   day,phone,computer,enquiries (a day already there is replaced)
   php tools/client.php list
   php tools/client.php backup                      saves a copy of the database now
   php tools/client.php restore <file.gz>           puts a copy back: everything in the database is replaced */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../site/api/data.php';
require_once __DIR__ . '/../site/api/backup.php';

[, $do, $login, $third] = $argv + [null, 'help', '', ''];
try {
    echo match ($do) {
        'add' => "Added $login. Password, shown only once: " . add_client($login, $third),
        'password' => "New password for $login, shown only once: " . reset_password($login),
        'on', 'off' => set_active($login, $do === 'on') ?? "$login is $do.",
        'import' => import_days($login, (string) @file_get_contents($third)) . " days saved for $login.",
        'list' => implode("\n", array_map(fn($c) => "$c[login] | $c[name] | " . ($c['active'] ? 'on' : 'off') . " | $c[days] days in a row, latest " . ($c['last'] ?? 'none'), client_list())),
        'backup' => write_backup($file = backup_dir() . '/vanathar-' . date('Y-m-d-His') . '.gz') . " rows saved in $file",
        'restore' => restore_backup((string) $login) . ' rows put back.',
        default => 'Use: add, password, on, off, import, list, backup or restore. See the top of this file.',
    }, "\n";
} catch (RuntimeException $e) { // database errors are RuntimeExceptions too
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
