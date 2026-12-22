<?php
/* A copy of the whole database once a day, made when the team first uses the site that day. No other program is needed.
   Kept in backups/ in the private folder: one file a day, the newest 14. Restore: php tools/client.php restore <file> */
declare(strict_types=1);
require_once __DIR__ . '/db.php';

const KEEP_BACKUPS = 14;

function backup_dir(): string {
    $dir = private_dir() . '/backups';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    return $dir;
}

/* One line for each row: ["table", {row}]. */
function write_backup(string $file): int {
    $n = 0;
    $z = gzopen("$file.part", 'wb6') ?: throw new RuntimeException('The backup can\'t be written.');
    db()->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT'); // every table from the same moment
    foreach (array_keys(TABLES) as $t) foreach (run("SELECT * FROM $t") as $row) { gzwrite($z, json_encode([$t, $row], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n"); $n++; }
    db()->exec('COMMIT');
    gzwrite($z, json_encode(['end', $n]) . "\n");
    gzclose($z);
    chmod("$file.part", 0600);
    rename("$file.part", $file);
    return $n;
}

function daily_backup(): void {
    if (setting('backup_day') === ($day = date('Y-m-d'))) return;
    setting('backup_day', $day);
    try {
        write_backup(backup_dir() . "/vanathar-$day.gz");
        foreach (array_slice(array_reverse(glob(backup_dir() . '/vanathar-*.gz') ?: []), KEEP_BACKUPS) as $old) unlink($old);
        // things nobody needs any more
        run('DELETE FROM password_resets WHERE ends < NOW() - INTERVAL 1 DAY');
        run('DELETE FROM pending_actions WHERE ends < NOW() - INTERVAL 1 DAY');
        run('DELETE FROM ai_answers WHERE at < NOW() - INTERVAL 90 DAY');
        run('DELETE FROM chat_messages WHERE at < NOW() - INTERVAL 180 DAY');
    } catch (Throwable $e) { setting('backup_day', 'failed'); error_log('backup.php: ' . $e->getMessage()); }
}

/* Puts a backup back: everything in the database is replaced. Checks the whole file first, and does all of it or nothing. */
function restore_backup(string $file): int {
    $rows = [];
    $z = @gzopen($file, 'rb') ?: throw new RuntimeException('That backup can\'t be opened.');
    while (($line = gzgets($z)) !== false) $rows[] = json_decode($line, true);
    gzclose($z);
    $end = array_pop($rows);
    if (($end[0] ?? '') !== 'end' || $end[1] !== count($rows)) throw new RuntimeException('That backup isn\'t complete. Nothing was changed.');
    db()->beginTransaction();
    try {
        db()->exec('SET foreign_key_checks = 0');
        foreach (array_reverse(array_keys(TABLES)) as $t) run("DELETE FROM $t");
        foreach ($rows as [$t, $row]) {
            if (!isset(TABLES[$t]) || array_filter(array_keys($row), fn($c) => !preg_match('/^\w+$/D', $c))) throw new RuntimeException('That backup is damaged. Nothing was changed.');
            run("INSERT INTO $t (" . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
        }
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; } finally { db()->exec('SET foreign_key_checks = 1'); }
    return count($rows);
}
