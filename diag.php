<?php
declare(strict_types=1);
// ONE-TIME read-only diagnostic: why does sessions/sync insert_failed?
// Token-protected; performs NO writes. Delete after use.
header('content-type: text/plain');
$key = $_GET['key'] ?? '';
if (!hash_equals('e98474de3e703b8070e4ca78422427880bfc96cbef2bd96e', (string) $key)) { http_response_code(403); exit("forbidden\n"); }
$root = dirname(__DIR__);
$cfg = require $root . '/private/config.php';
$dsn = $cfg['db_dsn_override'] ?? sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $cfg['db_host'] ?? 'localhost', $cfg['db_port'] ?? 3306, $cfg['db_name'] ?? '');
$pdo = new PDO($dsn, $cfg['db_user'] ?? '', $cfg['db_pass'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

echo "== CHECK constraints (sessions, captures, event_modes) ==\n";
$q = $pdo->query("SELECT tc.TABLE_NAME, tc.CONSTRAINT_NAME, cc.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME WHERE tc.CONSTRAINT_SCHEMA = DATABASE() AND tc.TABLE_NAME IN ('sessions','captures','event_modes') AND tc.CONSTRAINT_TYPE = 'CHECK'");
foreach ($q as $r) { echo $r['TABLE_NAME'] . ' | ' . $r['CONSTRAINT_NAME'] . ' | ' . $r['CHECK_CLAUSE'] . "\n"; }

echo "\n== SHOW CREATE TABLE sessions ==\n";
$q = $pdo->query('SHOW CREATE TABLE sessions');
foreach ($q as $r) { echo $r['Create Table'] . "\n"; }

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
        if (str_contains($line, 'insert failed')) { echo substr($line, 0, 600) . "\n"; $found++; }
    }
    if ($found === 0) echo "(no insert failed lines in last 300KB of log)\n";
} else {
    echo "(log file not found at expected path)\n";
}
echo "\nDIAG DONE\n";
