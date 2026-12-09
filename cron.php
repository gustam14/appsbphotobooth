<?php
declare(strict_types=1);
// Hosting cron entry (every minute): key-checked, then runs the Laravel
// job drain (share emails, retries) via Artisan and echoes its output.
header('content-type: text/plain');
$cfg = require dirname(__DIR__) . '/private/config.php';
// The DirectAdmin cron entry invokes this file from the CLI with the key as
// the first argument (php cron.php <key>); web calls pass ?key= instead.
$key = PHP_SAPI === 'cli' ? (string) ($argv[1] ?? '') : (string) ($_GET['key'] ?? '');
if (!$key || !hash_equals((string) ($cfg['cron_secret'] ?? ''), (string) $key)) { http_response_code(403); exit("forbidden\n"); }
echo (string) shell_exec('cd ' . escapeshellarg(dirname(__DIR__) . '/laravel') . ' && php artisan jobs:drain 2>&1');
