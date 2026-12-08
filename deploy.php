<?php
declare(strict_types=1);
// ONE-TIME Laravel deployer (install.php pattern): token-protected, extracts
// sb-laravel.zip into ../laravel, generates .env from private/config.php,
// runs composer install. Deletes itself + the zip on success.
header('content-type: text/plain');
set_time_limit(0);
$key = $_GET['key'] ?? '';
if (!hash_equals('tpf6CAVem58jQnkMS983HWDtIOBX6Ey', (string) $key)) { http_response_code(403); exit("forbidden\n"); }
$root = dirname(__DIR__); // domains/app.sbphotobooth.my.id
$app = $root . '/laravel';
$zipFile = __DIR__ . '/sb-laravel.zip';
$cfg = require $root . '/private/config.php';
function run(string $cmd): void { echo "$ " . $cmd . "\n"; echo (string) shell_exec($cmd . ' 2>&1') . "\n"; flush(); }
if (!is_dir($app)) mkdir($app, 0775, true);
if (is_file($zipFile)) {
  $z = new ZipArchive(); if ($z->open($zipFile) === true) { $z->extractTo($app); $z->close(); echo "extracted\n"; } else { exit("zip open failed\n"); }
} else echo "no zip (re-run mode)\n";
if (!is_file($app . '/composer.phar')) { run('curl -sL -o ' . escapeshellarg($app . '/composer.phar') . ' https://getcomposer.org/download/latest-stable/composer.phar'); }
if (!is_file($app . '/.env')) {
  $esc = fn($v) => '"' . str_replace(['"', '\'], ['\"', '\\'], (string) $v) . '"';
  $env = "APP_NAME=\"SB Photobooth\"\nAPP_ENV=" . ($cfg['app_env'] ?? 'production') . "\nAPP_KEY=base64:" . base64_encode(random_bytes(32)) . "\nAPP_DEBUG=false\nAPP_URL=" . ($cfg['app_url'] ?? 'https://app.sbphotobooth.my.id') . "\nLOG_CHANNEL=single\nLOG_LEVEL=error\nDB_CONNECTION=mysql\nDB_HOST=" . ($cfg['db_host'] ?? 'localhost') . "\nDB_PORT=" . ($cfg['db_port'] ?? 3306) . "\nDB_DATABASE=" . ($cfg['db_name'] ?? '') . "\nDB_USERNAME=" . ($cfg['db_user'] ?? '') . "\nDB_PASSWORD=" . $esc($cfg['db_pass'] ?? '') . "\nSESSION_DRIVER=file\nCACHE_STORE=file\nQUEUE_CONNECTION=sync\nRESEND_API_KEY=" . ($cfg['resend_api_key'] ?? '') . "\nMAIL_FROM=" . $esc($cfg['mail_from'] ?? '') . "\nSTORAGE_BACKEND=" . ($cfg['storage_backend'] ?? 'local') . "\nFILEJUMP_TOKEN=" . ($cfg['filejump_token'] ?? '') . "\nFILEJUMP_BASE=" . ($cfg['filejump_base'] ?? 'https://filejump.com/api') . "\nCRON_SECRET=" . ($cfg['cron_secret'] ?? '') . "\nSTRIPE_SECRET_KEY=" . ($cfg['stripe_secret_key'] ?? '') . "\nSTRIPE_WEBHOOK_SECRET=" . ($cfg['stripe_webhook_secret'] ?? '') . "\n";
  file_put_contents($app . '/.env', $env); echo ".env written\n";
} else echo ".env exists, kept\n";
run('cd ' . escapeshellarg($app) . ' && COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=' . escapeshellarg($app . '/.composer') . ' php -d memory_limit=-1 composer.phar install --no-dev --prefer-dist --no-interaction --optimize-autoloader');
run('cd ' . escapeshellarg($app) . ' && php artisan config:clear && php artisan view:clear');
$ver = trim((string) shell_exec('cd ' . escapeshellarg($app) . ' && php artisan --version 2>&1'));
echo "artisan: $ver\n";
if (str_contains($ver, 'Laravel Framework')) { @unlink(__FILE__); @unlink($zipFile); echo "DEPLOY OK (deployer + zip removed)\n"; } else echo "DEPLOY INCOMPLETE - rerun deploy.php to continue\n";
