<?php
declare(strict_types=1);
// ONE-TIME read-only diagnostic v3: why does sessions/sync insert_failed?
// Token-protected; performs NO writes. Delete after use.
header('content-type: text/plain');
$key = $_GET['key'] ?? '';
if (!hash_equals('e98474de3e703b8070e4ca78422427880bfc96cbef2bd96e', (string) $key)) { http_response_code(403); exit("forbidden\n"); }
echo "diag start\n";
try {
    $root = dirname(__DIR__);
    $cfg = require $root . '/private/config.php';
    $override = $cfg['db_dsn_override'] ?? null;
    echo 'dsn_override: ' . (is_string($override) ? ('len ' . strlen($override)) : gettype($override)) . "\n";
    $dsn = (!empty($override) && is_string($override)) ? $override : sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $cfg['db_host'] ?? 'localhost', $cfg['db_port'] ?? 3306, $cfg['db_name'] ?? '');
    $pdo = new PDO($dsn, $cfg['db_user'] ?? '', $cfg['db_pass'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    echo "db connected\n";
} catch (Throwable $e) {
    echo 'CONNECT FAIL: ' . $e->getMessage() . "\n";
    exit;
}
try {
    echo "\n== CHECK_CLAUSE for sessions.mode ==\n";
    $q = $pdo->query("SELECT CONSTRAINT_NAME, CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()");
    foreach ($q as $r) {
        if (str_contains((string) $r['CHECK_CLAUSE'], 'mode') || str_contains((string) $r['CHECK_CLAUSE'], 'live')) {
            echo $r['CONSTRAINT_NAME'] . ' | ' . $r['CHECK_CLAUSE'] . "\n";
        }
    }
} catch (Throwable $e) {
    echo 'CHECK QUERY FAIL: ' . $e->getMessage() . "\n";
}
try {
    echo "\n== SHOW CREATE TABLE sessions ==\n";
    $q = $pdo->query('SHOW CREATE TABLE sessions');
    foreach ($q as $r) { echo $r['Create Table'] . "\n"; }
} catch (Throwable $e) {
    echo 'SHOW FAIL: ' . $e->getMessage() . "\n";
}
try {
    echo "\n== laravel.log: insert failed lines ==\n";
    $log = $root . '/laravel/storage/logs/laravel.log';
    if (is_file($log)) {
        $size = filesize($log);
        $fh = fopen($log, 'r');
        fseek($fh, max(0, $size - 300000));
        $tail = stream_get_contents($fh);
        fclose($fh);
        $found = 0;
        foreach (explode("\n", (string) $tail) as $line) {
            if (str_contains($line, 'insert failed')) { echo substr($line, 0, 900) . "\n"; $found++; }
        }
        if ($found === 0) echo "(no insert failed lines in last 300KB of log)\n";
    } else {
        echo "(log file not found)\n";
    }
} catch (Throwable $e) {
    echo 'LOG FAIL: ' . $e->getMessage() . "\n";
}
echo "\nDIAG DONE\n";
