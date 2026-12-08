<?php
declare(strict_types=1);
// TEMPORARY Laravel-readiness probe — versions/extensions only, no secrets. Delete after use.
header('content-type: text/plain');
echo 'php: ' . PHP_VERSION . "\n";
foreach (['mbstring','openssl','tokenizer','xml','ctype','json','bcmath','fileinfo','curl','pdo_mysql','zip'] as $e) echo 'ext ' . $e . ': ' . (extension_loaded($e) ? 'yes' : 'NO') . "\n";
echo 'shell_exec: ' . (function_exists('shell_exec') && !in_array('shell_exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true) ? 'available' : 'disabled') . "\n";
if (function_exists('shell_exec')) {
  echo 'composer: ' . trim((string) shell_exec('composer --version 2>&1 | head -1')) . "\n";
  echo 'git: ' . trim((string) shell_exec('git --version 2>&1 | head -1')) . "\n";
}
echo 'docroot writable: ' . (is_writable(__DIR__) ? 'yes' : 'no') . "\n";
echo 'parent (app root) writable: ' . (is_writable(dirname(__DIR__)) ? 'yes' : 'no') . "\n";
echo 'private dir writable: ' . (is_writable(dirname(__DIR__) . '/private') ? 'yes' : 'no') . "\n";
