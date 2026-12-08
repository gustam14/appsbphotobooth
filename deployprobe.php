<?php
declare(strict_types=1);
// TEMPORARY deploy-mechanism probe. Delete after use.
header('content-type: text/plain');
echo 'PHP_BINARY: ' . PHP_BINARY . "\n";
echo 'max_execution_time: ' . ini_get('max_execution_time') . "\n";
echo 'which: ' . trim((string) shell_exec('which php php8.2 php-cli 2>&1')) . "\n";
echo 'php -v: ' . trim((string) shell_exec('php -v 2>&1 | head -1')) . "\n";
echo 'PHP_BINARY -v: ' . trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -v 2>&1 | head -1')) . "\n";
$tmp = sys_get_temp_dir() . '/composer.phar';
if (!file_exists($tmp)) shell_exec('curl -sL -o ' . escapeshellarg($tmp) . ' https://getcomposer.org/download/latest-stable/composer.phar');
echo 'composer via php: ' . trim((string) shell_exec('php ' . escapeshellarg($tmp) . ' --version 2>&1 | head -1')) . "\n";
echo 'zip ext: ' . (class_exists('ZipArchive') ? 'yes' : 'no') . "\n";
