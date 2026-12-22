<?php
/* VanaThar Digital: the clients the owner chose to show on the website, for js/wins.js. GET → {"wins": [...]} */
declare(strict_types=1);
require __DIR__ . '/common.php';
require __DIR__ . '/data.php';

json_headers();
try { reply(200, ['wins' => win_list()]); }
catch (PDOException) { reply(200, ['wins' => []]); }
