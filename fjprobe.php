<?php
declare(strict_types=1);
// TEMPORARY FileJump (new platform) API probe — prints HTTP codes and short
// response snippets only, never the token. Delete after diagnosis.
header('content-type: text/plain');
$cfg = require __DIR__ . '/../private/config.php';
$tok = $cfg['filejump_token'] ?? '';
$base = 'https://filejump.com/api';
function call(string $method, string $url, string $tok, $body = null, bool $json = false): array {
  $ch = curl_init($url);
  $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Accept: application/json']];
  if ($body !== null) { $o[CURLOPT_POSTFIELDS] = $json ? json_encode($body) : $body; if ($json) $o[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json'; }
  curl_setopt_array($ch, $o);
  $r = curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
  echo $method . ' ' . $url . ' -> HTTP ' . $c . ' ' . substr((string) $r, 0, 400) . "\n";
  return [ $c, json_decode((string) $r, true) ];
}
[, $files] = call('GET', $base . '/files', $tok);
[, $folder] = call('POST', $base . '/folders', $tok, ['name' => 'SBPhotobooth'], true);
$fid = $folder['id'] ?? $folder['folder']['id'] ?? $folder['data']['id'] ?? null;
echo 'folder_id: ' . var_export($fid, true) . "\n";
if ($fid) {
  $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
  $tmp = tempnam(sys_get_temp_dir(), 'fj'); file_put_contents($tmp, $png);
  [, $up] = call('POST', $base . '/files/upload', $tok, ['file' => new CURLFile($tmp, 'image/png', 'probe.png'), 'folder_id' => (string) $fid]);
  unlink($tmp);
  $fileId = $up['id'] ?? $up['file']['id'] ?? $up['data']['id'] ?? null;
  echo 'file_id: ' . var_export($fileId, true) . "\n";
  if ($fileId) call('POST', $base . '/files/' . $fileId . '/share', $tok, ['allow_download' => true], true);
}
