<?php
declare(strict_types=1);
/* ONE-TIME schema installer. Requires the secret key, imports schema.sql (placed next to
   this file) using the DB credentials from ../private/config.php, verifies the table
   count, then DELETES ITSELF and schema.sql. Safe to leave minutes, not days. */
header('content-type: application/json');
const INSTALL_KEY = 'E2LoWroufBnHd4AVDBF13jm1';
if (!hash_equals(INSTALL_KEY, $_GET['key'] ?? '')) { http_response_code(403); exit(json_encode(['error' => 'forbidden'])); }
$cfgFile = __DIR__ . '/../private/config.php';
if (!file_exists($cfgFile)) exit(json_encode(['error' => 'config_missing', 'detail' => 'Create ../private/config.php first']));
$cfg = require $cfgFile;
try {
  $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['db_host'], $cfg['db_port'] ?? 3306, $cfg['db_name']);
  $pdo = new PDO($dsn, $cfg['db_user'], $cfg['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) { exit(json_encode(['error' => 'db_connection_failed', 'detail' => 'Check db_name/db_user/db_pass in config.php and that the user is added to the database'])); }
$sqlFile = __DIR__ . '/schema.sql';
if (!file_exists($sqlFile)) exit(json_encode(['error' => 'schema_file_missing']));
$sql = file_get_contents($sqlFile);
/* split on semicolon at end of line — our schema has no stored procedures/triggers */
$stmts = array_filter(array_map('trim', preg_split('/;\s*\n/', $sql)));
$ran = 0; $errors = [];
foreach ($stmts as $s) {
  if ($s === '' || str_starts_with($s, '--')) continue;
  try { $pdo->exec($s); $ran++; } catch (Throwable $e) { $errors[] = substr($e->getMessage(), 0, 160); }
}
$n = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
$result = ['statements_ran' => $ran, 'errors' => $errors, 'tables_now' => $n, 'schema_ok' => $n >= 23];
if ($n >= 23) { @unlink($sqlFile); @unlink(__FILE__); $result['installer_deleted'] = true; }
echo json_encode($result, JSON_PRETTY_PRINT);
