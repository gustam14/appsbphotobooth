<?php
declare(strict_types=1);
// Safe health check for staging deploy: reports NO secrets, only whether things are wired.
header('content-type: application/json');
$cfgFile = __DIR__ . '/../private/config.php';
$out = [
  'ok' => true,
  'php' => PHP_VERSION,
  'pdo_mysql' => extension_loaded('pdo_mysql'),
  'curl' => extension_loaded('curl'),
  'config_present' => file_exists($cfgFile),
  'db' => 'not_checked',
];
if ($out['config_present']) { $c = include $cfgFile; $out['storage_backend'] = $c['storage_backend'] ?? 'local'; $out['filejump_configured'] = !empty($c['filejump_token']); }
if ($out['config_present'] && $out['pdo_mysql']) {
  try {
    $cfg = require $cfgFile;
    $dsn = !empty($cfg['db_dsn_override']) ? $cfg['db_dsn_override']
      : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['db_host'], $cfg['db_port'] ?? 3306, $cfg['db_name']);
    $pdo = new PDO($dsn, $cfg['db_user'] ?? null, $cfg['db_pass'] ?? null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $n = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
    $out['db'] = 'connected';
    $out['tables'] = (int) $n;
    $out['schema_ok'] = ((int) $n >= 23);
  } catch (Throwable $e) {
    $out['db'] = 'connection_failed';
    $out['ok'] = false;
  }
}
echo json_encode($out, JSON_PRETTY_PRINT);
