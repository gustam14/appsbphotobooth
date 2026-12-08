<?php
declare(strict_types=1);
/* Background jobs for shared hosting — there is no long-running worker on shared hosting.
   Set a cPanel cron job every 1 minute:
     php -q /home/YOURUSER/public_html/cron.php YOUR_CRON_SECRET
   or (if php CLI path differs) curl -s "https://booth.example.com/cron.php?key=YOUR_CRON_SECRET"
   It drains the `jobs` table: share emails (Resend API if configured, else local mail log),
   with 3 attempts then dead-letter. Idempotent: a job is marked processing with attempts+1 first. */
$cfg = require __DIR__ . '/../private/config.php';
$key = $argv[1] ?? ($_GET['key'] ?? '');
if (!$key || !hash_equals($cfg['cron_secret'] ?? '', $key)) { http_response_code(403); exit("forbidden\n"); }
$dsn = !empty($cfg['db_dsn_override']) ? $cfg['db_dsn_override'] : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['db_host'], $cfg['db_port'] ?? 3306, $cfg['db_name']);
$pdo = new PDO($dsn, $cfg['db_user'] ?? null, $cfg['db_pass'] ?? null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if (str_starts_with($dsn, 'mysql:')) $pdo->exec("SET time_zone = '+00:00'");

function sendMail(array $cfg, string $to, string $subject, string $text): array {
  if (empty($cfg['resend_api_key'])) { @file_put_contents(__DIR__ . '/../private/mail-outbox.log', json_encode(['at' => gmdate('c'), 'to' => $to, 'subject' => $subject, 'text' => $text, 'provider' => 'local-outbox']) . "\n", FILE_APPEND); return ['provider' => 'local-outbox', 'id' => null]; }
  $ch = curl_init('https://api.resend.com/emails');
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cfg['resend_api_key'], 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['from' => $cfg['mail_from'], 'to' => $to, 'subject' => $subject, 'text' => $text]), CURLOPT_RETURNTRANSFER => true]);
  $resp = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
  if ($code >= 300) throw new RuntimeException('resend_' . $code);
  $j = json_decode($resp ?: '{}', true); return ['provider' => 'resend', 'id' => $j['id'] ?? null];
}

$jobs = $pdo->query("SELECT * FROM jobs WHERE status='queued' AND attempts<3 AND run_after<=UTC_TIMESTAMP(3) ORDER BY created_at LIMIT 20")->fetchAll();
foreach ($jobs as $j) {
  $pdo->prepare("UPDATE jobs SET status='processing', attempts=attempts+1 WHERE id=?")->execute([$j['id']]);
  $p = json_decode($j['payload'], true) ?: [];
  try {
    if ($j['kind'] === 'share.email') {
      $r = sendMail($cfg, $p['recipient'], 'Your photo is ready', 'View and download your photo: ' . ($p['galleryUrl'] ?? ''));
      $pdo->prepare("UPDATE shares SET status=?, provider_message_id=? WHERE id=?")->execute([$r['provider'] === 'resend' ? 'sent' : 'sent_dev_outbox', $r['id'], $p['shareId']]);
    } elseif ($j['kind'] === 'mail') { sendMail($cfg, $p['to'], $p['subject'], $p['text']); }
    $pdo->prepare("UPDATE jobs SET status='done' WHERE id=?")->execute([$j['id']]);
    echo "done {$j['kind']} {$j['id']}\n";
  } catch (Throwable $e) {
    $dead = ($j['attempts'] + 1) >= 3;
    $pdo->prepare("UPDATE jobs SET status=?, last_error=? WHERE id=?")->execute([$dead ? 'dead' : 'queued', substr($e->getMessage(), 0, 480), $j['id']]);
    if ($dead && $j['kind'] === 'share.email') $pdo->prepare("UPDATE shares SET status='failed' WHERE id=?")->execute([$p['shareId']]);
    echo "fail {$j['kind']} {$j['id']}: {$e->getMessage()}\n";
  }
}
echo "cron ok, " . count($jobs) . " jobs\n";
