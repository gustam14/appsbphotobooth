<?php
declare(strict_types=1);
// TEMPORARY Laravel log reader (deploy-token protected). Delete after diagnosis.
header('content-type: text/plain');
if (!hash_equals('tpf6CAVem58jQnkMS983HWDtIOBX6Ey', (string) ($_GET['key'] ?? ''))) { http_response_code(403); exit("forbidden\n"); }
$log = dirname(__DIR__) . '/laravel/storage/logs/laravel.log';
if (!is_file($log)) exit("no log file\n");
$lines = file($log);
echo implode('', array_slice($lines, -120));
