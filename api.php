<?php
declare(strict_types=1);
/* Booth Clone API — PHP + MySQL (shared/cloud hosting build).
   Same /api/v1 contracts as architecture.md and the Node dev backend (backend/server.js).
   One authorisation rule: every owner-scoped query filters owner_id = current operator
   (MySQL has no RLS — this replaces Supabase RLS). Official provider APIs only, user's own keys.
   Booth app never touches MySQL directly; it syncs through this API with a device token. */

$configFile = __DIR__ . '/../private/config.php';
if (!file_exists($configFile)) { http_response_code(500); exit(json_encode(['error' => 'config_missing', 'detail' => 'Create private/config.php from config.example.php'])); }
$cfg = require $configFile;
$DEV = ($cfg['app_env'] ?? 'production') === 'development';

/* ---------- db ---------- */
try {
  $dsn = !empty($cfg['db_dsn_override']) ? $cfg['db_dsn_override']
    : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['db_host'], $cfg['db_port'] ?? 3306, $cfg['db_name']);
  $pdo = new PDO($dsn, $cfg['db_user'] ?? null, $cfg['db_pass'] ?? null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  if (str_starts_with($dsn, 'mysql:')) $pdo->exec("SET time_zone = '+00:00'");
} catch (Throwable $e) { http_response_code(500); exit(json_encode(['error' => 'db_unavailable'])); }

/* ---------- helpers ---------- */
function out(int $code, array $obj): void { http_response_code($code); header('content-type: application/json'); echo json_encode($obj); exit; }
function uuid(): string { $b = random_bytes(16); $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); $b[8] = chr((ord($b[8]) & 0x3f) | 0x80); return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4)); }
function nowUtc(): string { return gmdate('Y-m-d H:i:s.v'); }
function sha(string $s): string { return hash('sha256', $s); }
function isEmail(string $s): bool { return strlen($s) <= 254 && filter_var($s, FILTER_VALIDATE_EMAIL) !== false; }
function canAccess(?array $user, ?string $ownerId): bool { return $user !== null && $ownerId !== null && $user['id'] === $ownerId; }
function bodyJson(): array { $raw = file_get_contents('php://input'); if ($raw === false || strlen($raw) > 2_000_000) out(413, ['error' => 'too_large']); $j = json_decode($raw, true); return is_array($j) ? $j : []; }
/* simple file-based rate limit (shared hosting has no Redis): auth + share buckets */
function rateLimit(string $bucket, int $max, int $windowSec): bool {
  $dir = sys_get_temp_dir() . '/bc_rl'; @mkdir($dir); $f = $dir . '/' . sha($bucket . '|' . ($_SERVER['REMOTE_ADDR'] ?? '?')) . '.json';
  $now = time(); $hits = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; $hits = array_values(array_filter($hits, fn($t) => $now - $t < $windowSec)); $hits[] = $now; file_put_contents($f, json_encode($hits)); return count($hits) <= $max;
}
function makeToken(PDO $pdo, string $userId, string $kind, int $mins): string { $tok = bin2hex(random_bytes(32)); $pdo->prepare("INSERT INTO auth_tokens (id,user_id,kind,token_hash,expires_at) VALUES (?,?,?,?,?)")->execute([uuid(), $userId, $kind, sha($tok), gmdate('Y-m-d H:i:s.v', time() + $mins * 60)]); return $tok; }
function useToken(PDO $pdo, string $tok, string $kind): ?array { $st = $pdo->prepare("SELECT * FROM auth_tokens WHERE token_hash=? AND kind=? AND used=0 AND expires_at>?"); $st->execute([sha($tok), $kind, nowUtc()]); $r = $st->fetch(); if (!$r) return null; $pdo->prepare("UPDATE auth_tokens SET used=1 WHERE id=?")->execute([$r['id']]); return $r; }
function queueJob(PDO $pdo, string $kind, array $payload): void { $pdo->prepare("INSERT INTO jobs (id,kind,payload) VALUES (?,?,?)")->execute([uuid(), $kind, json_encode($payload)]); }
function mailLog(array $cfg, string $to, string $subject, string $text): void { @file_put_contents(__DIR__ . '/../private/mail-outbox.log', json_encode(['at' => nowUtc(), 'to' => $to, 'subject' => $subject, 'text' => $text]) . "\n", FILE_APPEND); }
/* Real sending via Resend when a key is configured; otherwise the dev outbox log.
   Never fails the request: auth flows must not leak whether mail worked. */
function sendMail(array $cfg, string $to, string $subject, string $text): void {
  if (empty($cfg['resend_api_key'])) { mailLog($cfg, $to, $subject, $text); return; }
  $ch = curl_init('https://api.resend.com/emails');
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cfg['resend_api_key'], 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['from' => $cfg['mail_from'] ?? 'SB Photobooth <no-reply@sbphotobooth.my.id>', 'to' => $to, 'subject' => $subject, 'text' => $text]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
  $resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
  if ($code >= 300 || $resp === false) { error_log('sendMail failed: resend_' . $code . ' to ' . $to); mailLog($cfg, $to, $subject . ' [SEND FAILED resend_' . $code . ']', $text); }
}
function currentUser(PDO $pdo): ?array { $tok = null; if (!empty($_COOKIE['bc_session'])) $tok = $_COOKIE['bc_session']; elseif (preg_match('/^Bearer (.+)$/', $_SERVER['HTTP_AUTHORIZATION'] ?? '', $m)) $tok = $m[1]; if (!$tok) return null;
  $st = $pdo->prepare("SELECT o.* FROM login_sessions s JOIN operators o ON o.id=s.user_id WHERE s.token_hash=? AND s.expires_at>?"); $st->execute([sha($tok), nowUtc()]); return $st->fetch() ?: null; }
function currentDevice(PDO $pdo): ?array { if (!preg_match('/^Bearer (.+)$/', $_SERVER['HTTP_AUTHORIZATION'] ?? '', $m)) return null; $st = $pdo->prepare("SELECT * FROM devices WHERE device_token_hash=? AND is_active=1"); $st->execute([sha($m[1])]); return $st->fetch() ?: null; }

/* ---------- routing ---------- */
$path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$seg = array_values(array_filter(explode('/', $path), fn($s) => $s !== ''));
/* support /api.php/api/v1/... and pretty /api/v1/... (with .htaccess rewrite) */
$apiPos = array_search('api', $seg, true); if ($apiPos !== false) $seg = array_slice($seg, $apiPos);
if (end($seg) === 'api.php') array_pop($seg);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* public gallery */
if ($method === 'GET' && ($seg[0] ?? '') === 'g' && !empty($seg[1])) {
  $st = $pdo->prepare("SELECT * FROM galleries WHERE public_slug=?"); $st->execute([$seg[1]]); $g = $st->fetch();
  if (!$g || ($g['expires_at'] && $g['expires_at'] < nowUtc())) out(404, ['error' => 'gallery_not_found_or_expired']);
  $s = $pdo->prepare("SELECT id,mode,completed_at FROM booth_sessions WHERE event_id=? ORDER BY completed_at DESC LIMIT 100"); $s->execute([$g['event_id']]);
  $c = $pdo->prepare("SELECT c.id,c.session_id,c.web_url,c.original_url FROM captures c JOIN booth_sessions bs ON bs.id=c.session_id WHERE bs.event_id=?"); $c->execute([$g['event_id']]);
  out(200, ['gallery' => ['eventId' => $g['event_id'], 'expiresAt' => $g['expires_at']], 'sessions' => $s->fetchAll(), 'captures' => $c->fetchAll()]);
}
/* stripe webhook (raw body, signature verified, idempotent) */
if ($method === 'POST' && ($seg[0] ?? '') === 'webhooks' && ($seg[1] ?? '') === 'stripe') {
  $raw = file_get_contents('php://input'); $secret = $cfg['stripe_webhook_secret'] ?? '';
  if (!$secret) out(501, ['error' => 'webhook_secret_not_configured']);
  if (!preg_match('/t=(\d+),v1=([0-9a-f]+)/', $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '', $m)) out(400, ['error' => 'bad_signature_header']);
  $expected = hash_hmac('sha256', $m[1] . '.' . $raw, $secret);
  if (!hash_equals($expected, $m[2])) out(400, ['error' => 'signature_mismatch']);
  $ev = json_decode($raw, true); if (!$ev || empty($ev['id'])) out(400, ['error' => 'bad_event']);
  $chk = $pdo->prepare("SELECT 1 FROM webhook_events WHERE provider='stripe' AND event_id=?"); $chk->execute([$ev['id']]);
  if ($chk->fetch()) out(200, ['received' => true, 'duplicate' => true]);
  $pdo->prepare("INSERT INTO webhook_events (id,provider,event_id) VALUES (?,?,?)")->execute([uuid(), 'stripe', $ev['id']]);
  $obj = $ev['data']['object'] ?? []; $type = $ev['type'] ?? '';
  if ($type === 'payment_intent.succeeded') $pdo->prepare("UPDATE payments SET status='paid' WHERE stripe_payment_intent_id=?")->execute([$obj['id'] ?? '']);
  if ($type === 'payment_intent.payment_failed') $pdo->prepare("UPDATE payments SET status='failed' WHERE stripe_payment_intent_id=?")->execute([$obj['id'] ?? '']);
  if ($type === 'checkout.session.expired') $pdo->prepare("UPDATE payments SET status='expired' WHERE stripe_payment_intent_id=?")->execute([$obj['payment_intent'] ?? '']);
  if ($type === 'customer.subscription.updated' || $type === 'customer.subscription.deleted') $pdo->prepare("UPDATE subscriptions SET status=?, stripe_subscription_id=? WHERE stripe_customer_id=?")->execute([$type === 'customer.subscription.deleted' ? 'cancelled' : ($obj['status'] ?? 'active'), $obj['id'] ?? '', $obj['customer'] ?? '']);
  if ($type === 'invoice.payment_failed') $pdo->prepare("UPDATE subscriptions SET status='past_due' WHERE stripe_customer_id=?")->execute([$obj['customer'] ?? '']);
  out(200, ['received' => true]);
}
if (($seg[0] ?? '') !== 'api') out(404, ['error' => 'not_found']);
$R = implode('/', array_slice($seg, 2)); // after api/v1
$body = in_array($method, ['POST', 'PATCH', 'PUT'], true) ? bodyJson() : [];

/* ===== auth ===== */
if ($R === 'auth/signup' && $method === 'POST') {
  if (!rateLimit('signup', 5, 3600)) out(429, ['error' => 'rate_limited']);
  if (!isEmail($body['email'] ?? '') || strlen($body['password'] ?? '') < 10 || strlen($body['password'] ?? '') > 128) out(422, ['error' => 'email_and_password_10plus_required']);
  $email = strtolower($body['email']); $st = $pdo->prepare("SELECT 1 FROM operators WHERE email=?"); $st->execute([$email]); if ($st->fetch()) out(409, ['error' => 'email_in_use']);
  $id = uuid(); $pdo->prepare("INSERT INTO operators (id,email,password_hash) VALUES (?,?,?)")->execute([$id, $email, password_hash($body['password'], PASSWORD_DEFAULT)]);
  $pdo->prepare("INSERT INTO subscriptions (id,owner_id) VALUES (?,?)")->execute([uuid(), $id]);
  $tok = makeToken($pdo, $id, 'verify', 24 * 60); $vurl = ($cfg['app_url'] ?? '') . '/api/v1/auth/verify?token=' . $tok;
  sendMail($cfg, $email, 'Verify your SB Photobooth account', "Welcome to SB Photobooth.\n\nVerify your email address by opening this link (valid 24 hours):\n" . $vurl . "\n\nIf you did not sign up, ignore this email.");
  out(201, ['id' => $id, 'verified' => false] + ($DEV ? ['dev_verify_token' => $tok] : []));
}
if ($R === 'auth/verify' && $method === 'POST') { $r = useToken($pdo, $body['token'] ?? '', 'verify'); if (!$r) out(400, ['error' => 'invalid_or_expired_token']); $pdo->prepare("UPDATE operators SET email_verified_at=? WHERE id=?")->execute([nowUtc(), $r['user_id']]); out(200, ['verified' => true]); }
if ($R === 'auth/verify' && $method === 'GET') { $r = useToken($pdo, $_GET['token'] ?? '', 'verify'); header('Content-Type: text/html; charset=utf-8');
  if (!$r) { http_response_code(400); exit('<!doctype html><title>Verification failed</title><p style="font-family:sans-serif">This verification link is invalid or has expired. Sign in and request a new one.</p>'); }
  $pdo->prepare("UPDATE operators SET email_verified_at=? WHERE id=?")->execute([nowUtc(), $r['user_id']]);
  exit('<!doctype html><title>Email verified</title><p style="font-family:sans-serif">Your email is verified. You can now sign in to SB Photobooth.</p>'); }
if ($R === 'auth/verify/resend' && $method === 'POST') {
  if (!rateLimit('verifyresend', 5, 3600)) out(429, ['error' => 'rate_limited']);
  $st = $pdo->prepare("SELECT * FROM operators WHERE email=?"); $st->execute([strtolower($body['email'] ?? '')]); $u = $st->fetch();
  if ($u && !$u['email_verified_at']) { $tok = makeToken($pdo, $u['id'], 'verify', 24 * 60); $vurl = ($cfg['app_url'] ?? '') . '/api/v1/auth/verify?token=' . $tok;
    sendMail($cfg, $u['email'], 'Verify your SB Photobooth account', "Verify your email address by opening this link (valid 24 hours):\n" . $vurl . "\n\nIf you did not sign up, ignore this email."); }
  out(200, ['ok' => true]); // always 200: no account enumeration
}
if ($R === 'auth/login' && $method === 'POST') {
  if (!rateLimit('login', 10, 900)) out(429, ['error' => 'rate_limited']);
  $st = $pdo->prepare("SELECT * FROM operators WHERE email=?"); $st->execute([strtolower($body['email'] ?? '')]); $u = $st->fetch();
  if (!$u || !password_verify($body['password'] ?? '', $u['password_hash'])) out(401, ['error' => 'invalid_credentials']);
  if (!$u['email_verified_at']) out(403, ['error' => 'email_not_verified']);
  $tok = bin2hex(random_bytes(32)); $pdo->prepare("INSERT INTO login_sessions (id,user_id,token_hash,expires_at) VALUES (?,?,?,?)")->execute([uuid(), $u['id'], sha($tok), gmdate('Y-m-d H:i:s.v', time() + 30 * 86400)]);
  setcookie('bc_session', $tok, ['httponly' => true, 'path' => '/', 'samesite' => 'Lax', 'expires' => time() + 2592000, 'secure' => !$DEV]);
  out(200, ['id' => $u['id'], 'email' => $u['email']]);
}
if ($R === 'auth/logout' && $method === 'POST') { if (!empty($_COOKIE['bc_session'])) $pdo->prepare("DELETE FROM login_sessions WHERE token_hash=?")->execute([sha($_COOKIE['bc_session'])]); setcookie('bc_session', '', ['path' => '/', 'expires' => time() - 3600]); out(200, ['ok' => true]); }
if ($R === 'auth/password-reset' && $method === 'POST') {
  if (!rateLimit('pwreset', 5, 3600)) out(429, ['error' => 'rate_limited']);
  $st = $pdo->prepare("SELECT * FROM operators WHERE email=?"); $st->execute([strtolower($body['email'] ?? '')]); $u = $st->fetch();
  if ($u) { $tok = makeToken($pdo, $u['id'], 'reset', 60); sendMail($cfg, $u['email'], 'Reset your SB Photobooth password', "A password reset was requested for your SB Photobooth account.\n\nYour reset token (valid 60 minutes):\n" . $tok . "\n\nIf you did not request this, ignore this email."); if ($DEV) out(200, ['ok' => true, 'dev_reset_token' => $tok]); }
  out(200, ['ok' => true]); // always 200: no account enumeration
}
if ($R === 'auth/password-reset/confirm' && $method === 'POST') { $r = useToken($pdo, $body['token'] ?? '', 'reset'); if (!$r || strlen($body['password'] ?? '') < 10) out(400, ['error' => 'invalid_token_or_password']);
  $pdo->prepare("UPDATE operators SET password_hash=? WHERE id=?")->execute([password_hash($body['password'], PASSWORD_DEFAULT), $r['user_id']]); $pdo->prepare("DELETE FROM login_sessions WHERE user_id=?")->execute([$r['user_id']]); out(200, ['ok' => true]); }
if ($R === 'me' && $method === 'GET') { $u = currentUser($pdo); if (!$u) out(401, ['error' => 'unauthorized']); $st = $pdo->prepare("SELECT status,plan_devices_included AS devices_included FROM subscriptions WHERE owner_id=?"); $st->execute([$u['id']]); out(200, ['id' => $u['id'], 'email' => $u['email'], 'subscription' => $st->fetch()]); }

/* ===== device pairing ===== */
if ($R === 'auth/device-code' && $method === 'POST') { $code = (string) random_int(100000, 999999);
  $pdo->prepare("INSERT INTO pairing_codes (code,device_name,expires_at) VALUES (?,?,?)")->execute([$code, $body['device_name'] ?? null, gmdate('Y-m-d H:i:s.v', time() + 600)]);
  out(201, ['code' => $code, 'expires_in_minutes' => 10]); }
if ($R === 'devices' && $method === 'POST') {
  $u = currentUser($pdo); if (!$u) out(401, ['error' => 'unauthorized']);
  $st = $pdo->prepare("SELECT * FROM pairing_codes WHERE code=? AND expires_at>? AND claimed_by IS NULL"); $st->execute([$body['code'] ?? '', nowUtc()]); $pc = $st->fetch();
  if (!$pc) out(400, ['error' => 'invalid_or_used_code']);
  $sub = $pdo->prepare("SELECT plan_devices_included FROM subscriptions WHERE owner_id=?"); $sub->execute([$u['id']]); $incl = (int) ($sub->fetchColumn() ?: 2);
  $cnt = $pdo->prepare("SELECT COUNT(*) FROM devices WHERE owner_id=? AND is_active=1"); $cnt->execute([$u['id']]); if ((int) $cnt->fetchColumn() >= $incl) out(402, ['error' => 'device_limit_reached', 'included' => $incl]);
  $id = uuid(); $tok = bin2hex(random_bytes(32));
  $pdo->prepare("INSERT INTO devices (id,owner_id,name,device_token_hash,camera_settings) VALUES (?,?,?,?,?)")->execute([$id, $u['id'], $pc['device_name'] ?? ($body['name'] ?? 'Booth'), sha($tok), '{}']);
  $pdo->prepare("UPDATE pairing_codes SET claimed_by=?, device_id=? WHERE code=?")->execute([$u['id'], $id, $pc['code']]);
  out(201, ['device_id' => $id, 'device_token' => $tok]);
}

/* ===== everything below: operator or device auth ===== */
$user = currentUser($pdo); $device = $user ? null : currentDevice($pdo);
if (!$user && !$device) out(401, ['error' => 'unauthorized']);
$ownerId = $user ? $user['id'] : $device['owner_id'];
if ($device) $pdo->prepare("UPDATE devices SET last_seen_at=? WHERE id=?")->execute([nowUtc(), $device['id']]);

if ($R === 'events' && $method === 'GET') { $st = $pdo->prepare("SELECT * FROM events WHERE owner_id=? ORDER BY created_at DESC"); $st->execute([$ownerId]); out(200, ['events' => $st->fetchAll()]); }
if ($R === 'events' && $method === 'POST') { if (empty($body['name']) || strlen($body['name']) > 60) out(422, ['error' => 'name_required_max60']); $id = uuid();
  $pdo->prepare("INSERT INTO events (id,owner_id,name,starts_at,timezone,branding,settings) VALUES (?,?,?,?,?,?,?)")->execute([$id, $ownerId, $body['name'], $body['date'] ?? null, $body['timezone'] ?? 'UTC', json_encode(['color' => $body['color'] ?? null, 'photos' => $body['photos'] ?? 3, 'paper' => $body['paper'] ?? '4x6']), '{}']);
  $st = $pdo->prepare("SELECT * FROM events WHERE id=?"); $st->execute([$id]); out(201, $st->fetch()); }
if (preg_match('#^events/([0-9a-f-]{36})$#', $R, $m) && $method === 'PATCH') { $st = $pdo->prepare("SELECT * FROM events WHERE id=?"); $st->execute([$m[1]]); $ev = $st->fetch();
  if (!$ev || !canAccess(['id' => $ownerId], $ev['owner_id'])) out(404, ['error' => 'not_found']);
  $pdo->prepare("UPDATE events SET name=?, sync_version=sync_version+1 WHERE id=?")->execute([$body['name'] ?? $ev['name'], $ev['id']]); $st->execute([$ev['id']]); out(200, $st->fetch()); }
if (preg_match('#^events/([0-9a-f-]{36})/publish$#', $R, $m) && $method === 'POST') { $st = $pdo->prepare("SELECT * FROM events WHERE id=?"); $st->execute([$m[1]]); $ev = $st->fetch();
  if (!$ev || $ev['owner_id'] !== $ownerId) out(404, ['error' => 'not_found']);
  $pdo->prepare("UPDATE events SET status='published', sync_version=sync_version+1 WHERE id=?")->execute([$ev['id']]);
  $g = $pdo->prepare("SELECT public_slug,expires_at FROM galleries WHERE event_id=?"); $g->execute([$ev['id']]);
  if (!$g->fetch()) { $slugv = substr(strtr(base64_encode(random_bytes(9)), '+/', '-_'), 0, 12); $pdo->prepare("INSERT INTO galleries (id,event_id,owner_id,public_slug,branding,expires_at) VALUES (?,?,?,?,?,?)")->execute([uuid(), $ev['id'], $ownerId, $slugv, '{}', gmdate('Y-m-d H:i:s.v', time() + 90 * 86400)]); $g->execute([$ev['id']]); }
  out(200, ['published' => true, 'gallery' => $g->fetch()]); }
if ($R === 'templates' && $method === 'GET') { $st = $pdo->prepare("SELECT * FROM templates WHERE owner_id IS NULL OR owner_id=?"); $st->execute([$ownerId]); out(200, ['templates' => $st->fetchAll()]); }
if ($R === 'templates' && $method === 'POST') { if (empty($body['name'])) out(422, ['error' => 'name_required']); $id = uuid();
  $pdo->prepare("INSERT INTO templates (id,owner_id,name,category,paper_size,layout) VALUES (?,?,?,?,?,?)")->execute([$id, $ownerId, $body['name'], $body['category'] ?? null, $body['paper_size'] ?? '4x6', json_encode($body['layout'] ?? [])]);
  $st = $pdo->prepare("SELECT * FROM templates WHERE id=?"); $st->execute([$id]); out(201, $st->fetch()); }
if (preg_match('#^devices/([0-9a-f-]{36})/sync-bundle$#', $R, $m) && $method === 'GET') { if (!$device || $device['id'] !== $m[1]) out(403, ['error' => 'device_mismatch']);
  $e = $pdo->prepare("SELECT * FROM events WHERE owner_id=? AND status IN ('published','live')"); $e->execute([$ownerId]); $t = $pdo->prepare("SELECT * FROM templates WHERE owner_id IS NULL OR owner_id=?"); $t->execute([$ownerId]);
  out(200, ['events' => $e->fetchAll(), 'templates' => $t->fetchAll()]); }

if ($R === 'sessions/sync' && $method === 'POST') { $accepted = []; $dups = []; $errors = [];
  foreach (($body['sessions'] ?? []) as $s) { if (empty($s['id']) || empty($s['event_id'])) continue;
    $st = $pdo->prepare("SELECT owner_id FROM events WHERE id=?"); $st->execute([$s['event_id']]); if ($st->fetchColumn() !== $ownerId) continue;
    $ex = $pdo->prepare("SELECT 1 FROM booth_sessions WHERE id=?"); $ex->execute([$s['id']]); if ($ex->fetch()) { $dups[] = $s['id']; continue; }
    try { $pdo->prepare("INSERT INTO booth_sessions (id,event_id,device_id,owner_id,mode,status,local_sequence,started_at,completed_at) VALUES (?,?,?,?,?,'completed',?,?,?)")
      ->execute([$s['id'], $s['event_id'], $device ? $device['id'] : ($s['device_id'] ?? null), $ownerId, $s['mode'] ?? 'photo', $s['local_sequence'] ?? 0, $s['started_at'] ?? nowUtc(), $s['completed_at'] ?? nowUtc()]);
      foreach (($s['captures'] ?? []) as $i => $c) $pdo->prepare("INSERT IGNORE INTO captures (id,session_id,owner_id,type,sequence_index,original_url) VALUES (?,?,?,?,?,?)")->execute([$c['id'] ?? uuid(), $s['id'], $ownerId, $c['type'] ?? 'photo', $i, $c['url'] ?? null]);
      $accepted[] = $s['id']; } catch (Throwable $e) { $errors[] = ['id' => $s['id'], 'error' => 'insert_failed']; error_log('sessions/sync insert failed for ' . $s['id'] . ': ' . $e->getMessage()); } }
  out(200, ['accepted' => $accepted, 'duplicates' => $dups, 'errors' => $errors]); }

/* Media upload: the booth posts a web copy of one capture (multipart form:
   session_id, capture_id, file). The original stays on the booth PC; only the
   web copy lives on the hosting, under media/<event>/<session>/. The capture
   row is upserted so sessions synced before media upload existed still get
   their photos into the gallery. Storage backend is local disk for now; the
   super-admin storage settings (FileJump / Google Drive) will swap the
   store step behind this same endpoint. */
if ($R === 'media/upload' && $method === 'POST') {
  $sid = $_POST['session_id'] ?? ''; $cid = $_POST['capture_id'] ?? '';
  if (!preg_match('/^[0-9a-f-]{36}$/', $sid) || !preg_match('/^[0-9a-f-]{36}$/', $cid)) out(422, ['error' => 'session_and_capture_id_required']);
  if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) out(422, ['error' => 'file_required']);
  if ($_FILES['file']['size'] > 12 * 1024 * 1024) out(413, ['error' => 'file_too_large_max_12mb']);
  $finfo = new finfo(FILEINFO_MIME_TYPE); $mime = $finfo->file($_FILES['file']['tmp_name']);
  if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) out(422, ['error' => 'image_only']);
  $sx = $pdo->prepare("SELECT event_id FROM booth_sessions WHERE id=? AND owner_id=?"); $sx->execute([$sid, $ownerId]); $evId = $sx->fetchColumn();
  if (!$evId) out(422, ['error' => 'session_not_found']);
  $ext = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
  $stg = [];
  try { foreach ($pdo->query("SELECT `key`,`value` FROM settings") as $r) $stg[$r['key']] = $r['value']; } catch (Throwable $e) { /* settings table not created yet: config only */ }
  $backend = $stg['storage_backend'] ?? $cfg['storage_backend'] ?? 'local';
  if ($backend === 'filejump') {
    /* FileJump backend (super-admin storage setting), NEW platform API
       (filejump.com/api, per filejump.com/kb/api-guide): the file is forwarded
       to the operator's FileJump account — it only passes through this host
       and is never stored on the hosting disk. Files land in
       SBPhotobooth/<event>/<session>/ and a public share link becomes the
       gallery URL. Any failure returns 502 so the booth retries on its next
       sync; the original file stays on the booth PC either way. */
    $tok = $stg['filejump_token'] ?? $cfg['filejump_token'] ?? '';
    if (!$tok) out(501, ['error' => 'filejump_not_configured']);
    $base = rtrim($stg['filejump_base'] ?? $cfg['filejump_base'] ?? 'https://filejump.com/api', '/');
    $fj = function (string $method, string $path, $body = null, bool $json = false) use ($base, $tok) {
      $ch = curl_init($base . $path);
      $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Accept: application/json']];
      if ($body !== null) { $o[CURLOPT_POSTFIELDS] = $json ? json_encode($body) : $body; if ($json) $o[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json'; }
      curl_setopt_array($ch, $o);
      $r = curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
      return [$c, json_decode((string) $r, true), (string) $r];
    };
    $fjFolder = function (string $name, ?int $parent) use ($fj) {
      [, $list] = $fj('GET', '/folders');
      foreach (($list['data'] ?? []) as $f) if (($f['name'] ?? null) === $name && ($f['parent_id'] ?? null) === $parent) return (int) $f['id'];
      [$c, $made, $raw] = $fj('POST', '/folders', ['name' => $name, 'parent_id' => $parent], true);
      $id = $made['data']['id'] ?? null;
      if (!$id) { error_log('filejump folder failed: HTTP ' . $c . ' body: ' . substr($raw, 0, 300)); out(502, ['error' => 'filejump_folder_failed']); }
      return (int) $id;
    };
    $rootId = $fjFolder('SBPhotobooth', null);
    $evFolder = $fjFolder($evId, $rootId);
    $sessFolder = $fjFolder($sid, $evFolder);
    [$code, $up, $raw] = $fj('POST', '/files/upload', ['file' => new CURLFile($_FILES['file']['tmp_name'], $mime, $cid . '.' . $ext), 'folder_id' => (string) $sessFolder]);
    $fileId = $up['data']['id'] ?? null;
    if ($code !== 201 || !$fileId) { error_log('filejump upload failed: HTTP ' . $code . ' body: ' . substr($raw, 0, 300)); out(502, ['error' => 'filejump_upload_failed']); }
    [$code, $share, $raw] = $fj('POST', '/files/' . $fileId . '/share', ['allow_download' => true], true);
    $url = $share['data']['url'] ?? null;
    if ($code !== 200 || !$url) { error_log('filejump share failed: HTTP ' . $code . ' body: ' . substr($raw, 0, 300)); out(502, ['error' => 'filejump_link_failed']); }
  } else {
    $rel = 'media/' . $evId . '/' . $sid . '/' . $cid . '.' . $ext;
    $abs = __DIR__ . '/' . $rel;
    if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0775, true)) out(500, ['error' => 'storage_unavailable']);
    if (!move_uploaded_file($_FILES['file']['tmp_name'], $abs)) out(500, ['error' => 'store_failed']);
    $url = rtrim($cfg['app_url'] ?? '', '/') . '/' . $rel;
  }
  $pdo->prepare("INSERT INTO captures (id,session_id,owner_id,type,sequence_index,web_url,processing_status) VALUES (?,?,?,'photo',0,?,'done') ON DUPLICATE KEY UPDATE web_url=VALUES(web_url), processing_status='done'")
      ->execute([$cid, $sid, $ownerId, $url]);
  out(201, ['url' => $url]);
}

/* ===== devices (operator only) ===== */
if ($R === 'devices' && $method === 'GET') { if (!$user) out(403, ['error' => 'operator_only']);
  $st = $pdo->prepare("SELECT id,name,is_active,last_seen_at,created_at FROM devices WHERE owner_id=? ORDER BY created_at"); $st->execute([$ownerId]); out(200, ['devices' => $st->fetchAll()]); }
if (preg_match('#^devices/([0-9a-f-]{36})$#', $R, $m) && $method === 'DELETE') { if (!$user) out(403, ['error' => 'operator_only']);
  $pdo->prepare("UPDATE devices SET is_active=0 WHERE id=? AND owner_id=?")->execute([$m[1], $ownerId]); out(200, ['deactivated' => true]); }

/* ===== super-admin settings (operator only) =====
   Storage backend + FileJump token live in the settings table and override
   private/config.php. The token is write-only: GET reports only whether one
   is set, never its value. */
if ($R === 'admin/settings' && $method === 'GET') { if (!$user) out(403, ['error' => 'operator_only']);
  $stg = [];
  try { foreach ($pdo->query("SELECT `key`,`value` FROM settings") as $r) $stg[$r['key']] = $r['value']; } catch (Throwable $e) {}
  out(200, ['storage_backend' => $stg['storage_backend'] ?? $cfg['storage_backend'] ?? 'local',
            'filejump_configured' => !empty($stg['filejump_token'] ?? $cfg['filejump_token'] ?? ''),
            'filejump_base' => $stg['filejump_base'] ?? $cfg['filejump_base'] ?? 'https://filejump.com/api']); }
if ($R === 'admin/settings' && $method === 'PUT') { if (!$user) out(403, ['error' => 'operator_only']);
  try { $pdo->query("SELECT 1 FROM settings LIMIT 1"); } catch (Throwable $e) { out(501, ['error' => 'settings_table_missing']); }
  $up = $pdo->prepare("INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)");
  if (isset($body['storage_backend'])) { if (!in_array($body['storage_backend'], ['local', 'filejump'], true)) out(422, ['error' => 'bad_backend']); $up->execute(['storage_backend', $body['storage_backend']]); }
  if (!empty($body['filejump_token'])) $up->execute(['filejump_token', $body['filejump_token']]);
  if (isset($body['filejump_base']) && preg_match('#^https://#', $body['filejump_base'])) $up->execute(['filejump_base', rtrim($body['filejump_base'], '/')]);
  out(200, ['saved' => true]); }

if ($R === 'shares' && $method === 'POST') {
  if (!rateLimit('share', 30, 60)) out(429, ['error' => 'rate_limited']);
  if (empty($body['idempotency_key']) || !in_array($body['channel'] ?? '', ['email', 'sms', 'qr', 'whatsapp'], true)) out(422, ['error' => 'idempotency_key_and_valid_channel_required']);
  if ($body['channel'] === 'email' && !isEmail($body['recipient'] ?? '')) out(422, ['error' => 'valid_email_required']);
  $ex = $pdo->prepare("SELECT * FROM shares WHERE idempotency_key=?"); $ex->execute([$body['idempotency_key']]); if ($row = $ex->fetch()) out(200, ['share' => $row, 'duplicate' => true]);
  if (empty($body['session_id'])) out(422, ['error' => 'session_id_required']);
  $sx = $pdo->prepare("SELECT 1 FROM booth_sessions WHERE id=? AND owner_id=?"); $sx->execute([$body['session_id'], $ownerId]); if (!$sx->fetch()) out(422, ['error' => 'session_not_found']);
  $id = uuid(); $pdo->prepare("INSERT INTO shares (id,idempotency_key,session_id,owner_id,channel,recipient) VALUES (?,?,?,?,?,?)")->execute([$id, $body['idempotency_key'], $body['session_id'], $ownerId, $body['channel'], $body['recipient'] ?? null]);
  if ($body['channel'] === 'email') queueJob($pdo, 'share.email', ['shareId' => $id, 'recipient' => $body['recipient'], 'galleryUrl' => $body['gallery_url'] ?? null]);
  $st = $pdo->prepare("SELECT * FROM shares WHERE id=?"); $st->execute([$id]); out(201, ['share' => $st->fetch()]); }

if ($R === 'print-jobs/sync' && $method === 'POST') { $n = 0;
  foreach (($body['jobs'] ?? []) as $j) { if (empty($j['client_job_id']) || empty($j['session_id'])) continue;
    $pdo->prepare("INSERT INTO print_jobs (id,client_job_id,session_id,device_id,owner_id,paper_size,status) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status)")
      ->execute([$j['id'] ?? uuid(), $j['client_job_id'], $j['session_id'], $device ? $device['id'] : $j['device_id'], $ownerId, $j['paper_size'] ?? '4x6', $j['status'] ?? 'queued']); $n++; }
  out(200, ['synced' => $n]); }

if ($R === 'payments/session-checkout' && $method === 'POST') {
  $key = $cfg['stripe_secret_key'] ?? ''; if (!$key) out(501, ['error' => 'stripe_not_configured', 'detail' => 'Add your own STRIPE test key in private/config.php']);
  if (!str_starts_with($key, 'sk_test_')) out(400, ['error' => 'test_mode_only_until_deploy']);
  if (!is_int($body['amount_cents'] ?? null) || $body['amount_cents'] <= 0) out(422, ['error' => 'amount_cents_positive_integer_required']);
  $form = http_build_query(['mode' => 'payment', 'success_url' => $body['success_url'] ?? (($cfg['app_url'] ?? '') . '/paid'), 'cancel_url' => $body['cancel_url'] ?? (($cfg['app_url'] ?? '') . '/cancelled'),
    'line_items' => [[ 'quantity' => 1, 'price_data' => ['currency' => strtolower($body['currency'] ?? 'usd'), 'unit_amount' => $body['amount_cents'], 'product_data' => ['name' => $body['label'] ?? 'Photo booth print']]]]]);
  $ch = curl_init('https://api.stripe.com/v1/checkout/sessions'); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $form, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key], CURLOPT_RETURNTRANSFER => true]);
  $resp = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch); $j = json_decode($resp ?: '{}', true);
  if ($code >= 300) out(502, ['error' => 'stripe_error', 'detail' => $j['error']['code'] ?? null]);
  $id = uuid(); $pdo->prepare("INSERT INTO payments (id,owner_id,session_id,type,amount_cents,currency,stripe_payment_intent_id,status) VALUES (?,?,?,?,?,?,?, 'waiting')")
    ->execute([$id, $ownerId, $body['session_id'] ?? null, $body['type'] ?? 'per_print', $body['amount_cents'], strtoupper($body['currency'] ?? 'USD'), $j['payment_intent'] ?? $j['id']]);
  out(201, ['payment_id' => $id, 'checkout_url' => $j['url'], 'qr_payload' => $j['url']]); }
if (preg_match('#^payments/([0-9a-f-]{36})/status$#', $R, $m) && $method === 'GET') { $st = $pdo->prepare("SELECT id,status,amount_cents,currency,type FROM payments WHERE id=? AND owner_id=?"); $st->execute([$m[1], $ownerId]); $p = $st->fetch(); if (!$p) out(404, ['error' => 'not_found']); out(200, $p); }

out(404, ['error' => 'route_not_found', 'route' => $R]);
