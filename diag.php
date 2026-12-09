<?php
declare(strict_types=1);
// ONE-TIME diagnostic: runs the app's own jobs:drain once and prints its
// output line, so we can see whether the Midtrans reconciler fires.
// Token-protected, deletes itself after running.
header('content-type: text/plain');
set_time_limit(0);
$key = $_GET['key'] ?? '';
if (!hash_equals('e2d7EUZXU2tjjfHoigFpE4FRWeiYbXZ', (string) $key)) { http_response_code(403); exit("forbidden\n"); }
$app = dirname(__DIR__) . '/laravel';
echo shell_exec('cd ' . escapeshellarg($app) . ' && php artisan jobs:drain 2>&1');
@unlink(__FILE__);
echo "\nDIAG DONE (diag.php removed)\n";
