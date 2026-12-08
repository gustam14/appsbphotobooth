<?php
declare(strict_types=1);
// Hosting cron entry (every minute): key-checked, then runs the Laravel
// job drain (share emails, retries) via Artisan and echoes its output.
header('content-type: text/plain');
$cfg = require dirname(__DIR__) . '/private/config.php';
$key = $_GET['key'] ?? '';
if (!$key || !hash_equals((string) ($cfg['cron_secret'] ?? ''), (string) $key)) { http_response_code(403); exit("forbidden\n"); }
echo (string) shell_exec('cd ' . escapeshellarg(dirname(__DIR__) . '/laravel') . ' && php artisan jobs:drain 2>&1');
