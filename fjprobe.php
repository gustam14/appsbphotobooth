<?php
declare(strict_types=1);
// TEMPORARY FileJump API probe — reports HTTP codes and short response
// snippets only, never the token. Delete after diagnosis.
header('content-type: text/plain');
$cfg = require __DIR__ . '/../private/config.php';
$tok = $cfg['filejump_token'] ?? '';
echo 'token_present: ' . ($tok ? 'yes len=' . strlen($tok) : 'no') . "\n";
function call(string $url, string $tok, ?array $post = null): void {
  $ch = curl_init($url);
  $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Accept: application/json']];
  if ($post !== null) { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = $post; }
  curl_setopt_array($ch, $o);
  $r = curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
  echo $url . ' -> HTTP ' . $c . ' ' . substr((string) $r, 0, 220) . "\n";
}
foreach (['https://drive.filejump.com/api/v1', 'https://filejump.com/api/v1'] as $base) {
  call($base . '/drive/file-entries?perPage=1', $tok);
}
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$tmp = tempnam(sys_get_temp_dir(), 'fj'); file_put_contents($tmp, $png);
call('https://drive.filejump.com/api/v1/uploads', $tok, ['file' => new CURLFile($tmp, 'image/png', 'probe.png'), 'relativePath' => 'SBPhotobooth/probe/probe.png']);
unlink($tmp);
