<?php
declare(strict_types=1);
// ONE-TIME Laravel deployer (install.php pattern): token-protected, extracts
// sb-laravel.zip into ../laravel, generates .env from private/config.php,
// runs composer install, publishes the React SPA (web-react-dist) to the
// public_html ROOT (index.html + assets/) and writes the root .htaccess
// (SPA fallback + Laravel prefixes + legacy /app/* 301s). Deletes itself
// + the zip on success.
header('content-type: text/plain');
set_time_limit(0);
$key = $_GET['key'] ?? '';
if (!hash_equals('4K3Tmu23TRLy9oJZRwQagFwwVZMS8vwDzsH0tJqScnc', (string) $key)) { http_response_code(403); exit("forbidden\n"); }
$root = dirname(__DIR__); // domains/app.sbphotobooth.my.id
$app = $root . '/laravel';
$zipFile = __DIR__ . '/sb-laravel.zip';
$cfg = require $root . '/private/config.php';
function run(string $cmd): void { echo '$ ' . $cmd . "\n"; echo (string) shell_exec($cmd . ' 2>&1') . "\n"; flush(); }
if (!is_dir($app)) mkdir($app, 0775, true);
if (true) {
  run('curl -sL --retry 3 -o ' . escapeshellarg($zipFile) . ' https://muse.ai/files/1427821917082728/29763781579897636/y9dinbu5cs3hojmvy3cid3nb/sb-laravel-scrapbook.zip');
  echo is_file($zipFile) ? ('zip downloaded: ' . filesize($zipFile) . " bytes\n") : "zip download failed\n";
}
// Migrasi 2026-12-17 menyisakan DUA salinan Laravel berbagi satu
// database: folder lama (api/g/webhooks booth terpasang) dan
// domains/eventbooth.id/laravel (situs utama + cron drain per
// menit). Deploy yang hanya memperbarui salinan lama membuat cron
// menjalankan kode basi — 2026-12-21 job broadcast.send tertelan
// "done" tanpa dikirim. Paket yang sama diekstrak ke kedua
// salinan; .env masing-masing tidak ada di zip, jadi tetap utuh.
$expectedZipHash = '0a288d4385edc16588955536e5d2d3c7eb391d5f8785e48c6f44adea1678c2e2';
if (!is_file($zipFile) || !hash_equals($expectedZipHash, (string) hash_file('sha256', $zipFile))) { http_response_code(500); exit("zip hash mismatch\n"); }
echo "zip hash ok\n";
$ebApp = dirname($root) . '/eventbooth.id/laravel';
$ebSync = is_dir($ebApp);
if (is_file($zipFile)) {
  $z = new ZipArchive();
  if ($z->open($zipFile) === true) {
    $z->extractTo($app);
    if ($ebSync) $z->extractTo($ebApp);
    $z->close();
    echo "extracted\n";
  } else { exit("zip open failed\n"); }
} else {
  echo "no zip (re-run mode)\n";
}
// Publish the React SPA at the site root (2026-12-11: /app prefix removed;
// Blade dashboard retired). Other web-root files (index.php, cron.php,
// health.php, prototype.html, version.txt) are left untouched.
$dist = $app . '/web-react-dist';
if (is_dir($dist)) {
  $target = __DIR__; // public_html root
  $rm = static function (string $dir) use (&$rm): void {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) as $e) {
      if ($e === '.' || $e === '..') continue;
      $p = $dir . '/' . $e;
      is_dir($p) ? $rm($p) : unlink($p);
    }
    rmdir($dir);
  };
  $cp = static function (string $src, string $dst) use (&$cp): void {
    if (!is_dir($dst)) mkdir($dst, 0775, true);
    foreach (scandir($src) as $e) {
      if ($e === '.' || $e === '..') continue;
      $s = $src . '/' . $e; $d = $dst . '/' . $e;
      is_dir($s) ? $cp($s, $d) : copy($s, $d);
    }
  };
  $rm($target . '/app');    // old SPA location under /app
  $rm($target . '/assets'); // stale hashed bundles from the previous build
  $cp($dist, $target);      // index.html + assets/ into the web root
  // Migrasi 2026-12-17: root eventbooth.id is the live site; mirror the
  // SPA there too (old folder keeps api/g/webhooks + redirector).
  $ebTarget = dirname($root) . '/eventbooth.id/public_html';
  if (is_dir($ebTarget)) {
    $rm($ebTarget . '/assets');
    $cp($dist, $ebTarget);
    echo 'react spa mirrored to eventbooth.id: ' . (is_file($ebTarget . '/index.html') ? 'index.html ok' : 'INDEX MISSING') . "\n";
  } else {
    echo "eventbooth.id public_html not found (mirror skipped)\n";
  }
  // Root .htaccess: MUST stay byte-identical to the .htaccess committed
  // to git main, or the webhook pull restores the repo copy over this one.
  file_put_contents($target . '/.htaccess', <<<'HTACCESS'
# SB Photobooth on shared hosting (Apache / LiteSpeed).
# The React SPA lives at the site root (index.html + assets/); the Laravel
# app lives in ../laravel and index.php is its front controller.
DirectoryIndex index.html index.php
RewriteEngine On
# Legacy /app/* links (already-emailed reset/verify links, old bookmarks)
# move to the root paths, query string preserved.
RewriteRule ^app/(.*)$ /$1 [R=301,L,QSA]
RewriteRule ^app/?$ / [R=301,L,QSA]
# API, public galleries, Google OAuth, webhooks and legacy /dashboard
# redirects go to Laravel.
RewriteRule ^(api|g|auth|webhooks|dashboard)(/|$) index.php [QSA,L]
# Existing static files (health.php, cron.php, prototype.html, assets/...)
# serve directly; everything else is a React SPA route.
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [L]
RewriteRule ^ index.html [L]
# Never serve config, logs or data files
<FilesMatch "(config\.php|.*\.log|.*\.sql|.*\.db)$">
  Require all denied
</FilesMatch>
Options -Indexes
HTACCESS);
  echo 'react spa published at root: ' . (is_file($target . '/index.html') ? 'index.html ok' : 'INDEX MISSING') . "\n";
} else {
  echo "no web-react-dist in package (spa step skipped)\n";
}
$pharOk = static function () use ($app) {
  if (!is_file($app . '/composer.phar')) return false;
  $v = (string) shell_exec('php ' . escapeshellarg($app . '/composer.phar') . ' --version 2>&1');
  return str_contains($v, 'Composer version');
};
if (!$pharOk()) {
  for ($i = 1; $i <= 3 && !$pharOk(); $i++) {
    run('curl -sL --retry 3 -o ' . escapeshellarg($app . '/composer.phar.dl') . ' https://getcomposer.org/download/latest-stable/composer.phar && mv ' . escapeshellarg($app . '/composer.phar.dl') . ' ' . escapeshellarg($app . '/composer.phar'));
  }
  echo $pharOk() ? "composer.phar ok\n" : "composer.phar STILL BROKEN\n";
}
if (!is_file($app . '/.env')) {
  $esc = static fn ($v) => '"' . str_replace(['"', '\\'], ['\\"', '\\\\'], (string) $v) . '"';
  $lines = [
    'APP_NAME="SB Photobooth"',
    'APP_ENV=' . ($cfg['app_env'] ?? 'production'),
    'APP_KEY=base64:' . base64_encode(random_bytes(32)),
    'APP_DEBUG=false',
    'APP_URL=' . ($cfg['app_url'] ?? 'https://app.sbphotobooth.my.id'),
    'LOG_CHANNEL=single',
    'LOG_LEVEL=error',
    'DB_CONNECTION=mysql',
    'DB_HOST=' . ($cfg['db_host'] ?? 'localhost'),
    'DB_PORT=' . ($cfg['db_port'] ?? 3306),
    'DB_DATABASE=' . ($cfg['db_name'] ?? ''),
    'DB_USERNAME=' . ($cfg['db_user'] ?? ''),
    'DB_PASSWORD=' . $esc($cfg['db_pass'] ?? ''),
    'SESSION_DRIVER=file',
    'CACHE_STORE=file',
    'QUEUE_CONNECTION=sync',
    'RESEND_API_KEY=' . ($cfg['resend_api_key'] ?? ''),
    'MAIL_FROM="no-reply@eventbooth.id"',
    'STORAGE_BACKEND=' . ($cfg['storage_backend'] ?? 'local'),
    'FILEJUMP_TOKEN=' . ($cfg['filejump_token'] ?? ''),
    'FILEJUMP_BASE=' . ($cfg['filejump_base'] ?? 'https://filejump.com/api'),
    'CRON_SECRET=' . ($cfg['cron_secret'] ?? ''),
    'STRIPE_SECRET_KEY=' . ($cfg['stripe_secret_key'] ?? ''),
    'STRIPE_WEBHOOK_SECRET=' . ($cfg['stripe_webhook_secret'] ?? ''),
  ];
  file_put_contents($app . '/.env', implode("\n", $lines) . "\n");
  echo ".env written\n";
} else {
  echo ".env exists, kept\n";
}

// Pengirim email: eventbooth.id terverifikasi di Resend sejak
// 2026-12-17. MAIL_FROM lama masih ada di .env kedua salinan dan
// mengalahkan bawaan config, jadi barisnya ditulis ulang di sini
// setiap deploy — kunci lain tidak disentuh. Nama pengirim tetap
// dari APP_NAME (EventBooth).
$setMailFrom = static function (string $envFile): void {
  if (!is_file($envFile)) { echo "MAIL_FROM skipped, no env: $envFile\n"; return; }
  $env = (string) file_get_contents($envFile);
  $line = 'MAIL_FROM="no-reply@eventbooth.id"';
  $env = preg_match('/^MAIL_FROM=.*$/m', $env)
    ? (string) preg_replace('/^MAIL_FROM=.*$/m', $line, $env, 1)
    : rtrim($env, "\n") . "\n" . $line . "\n";
  file_put_contents($envFile, $env);
  echo "MAIL_FROM set to no-reply@eventbooth.id in $envFile\n";
};
$setMailFrom($app . '/.env');
if ($ebSync) $setMailFrom($ebApp . '/.env');
run('cd ' . escapeshellarg($app) . ' && COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=' . escapeshellarg($app . '/.composer') . ' php -d memory_limit=-1 composer.phar install --no-dev --prefer-dist --no-interaction --optimize-autoloader');
run('cd ' . escapeshellarg($app) . ' && php artisan migrate --force && php artisan config:clear && php artisan view:clear');
if ($ebSync) {
  // Salinan eventbooth.id memakai vendor hasil composer install
  // yang sama; migrasi cukup sekali (database bersama).
  run('rm -rf ' . escapeshellarg($ebApp . '/vendor') . ' && cp -a ' . escapeshellarg($app . '/vendor') . ' ' . escapeshellarg($ebApp . '/vendor'));
  run('rm -f ' . escapeshellarg($ebApp) . '/bootstrap/cache/config.php ' . escapeshellarg($ebApp) . '/bootstrap/cache/routes*.php ' . escapeshellarg($ebApp) . '/bootstrap/cache/services.php ' . escapeshellarg($ebApp) . '/bootstrap/cache/packages.php');
  run('cd ' . escapeshellarg($ebApp) . ' && php artisan config:clear && php artisan view:clear');
  $ebVer = trim((string) shell_exec('cd ' . escapeshellarg($ebApp) . ' && php artisan --version 2>&1'));
  echo 'eventbooth.id laravel synced: ' . (str_contains($ebVer, 'Laravel Framework') ? "ok ($ebVer)" : "CHECK FAILED ($ebVer)") . "\n";
} else {
  echo "eventbooth.id laravel not found (sync skipped)\n";
}
$ver = trim((string) shell_exec('cd ' . escapeshellarg($app) . ' && php artisan --version 2>&1'));
echo "artisan: $ver\n";
if (str_contains($ver, 'Laravel Framework')) {
  @unlink(__FILE__);
  @unlink($zipFile);
  echo "DEPLOY OK (deployer + zip removed)\n";
} else {
  echo "DEPLOY INCOMPLETE - rerun deploy.php to continue\n";
}
