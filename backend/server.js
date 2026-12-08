"use strict";
/* Booth Clone backend — replica-backend step.
   Zero-dependency Node (>=22, node:sqlite). Production target per architecture.md is
   Next.js + Supabase Postgres (replica/schema.sql); this server implements the SAME
   /api/v1 contracts so the M1 screens swap data layers without changes, and runs
   locally with no keys. External providers activate only when the USER puts their
   own test-mode keys in .env.local (see .env.example). Official APIs only. */
const http = require("node:http");
const crypto = require("node:crypto");
const fs = require("node:fs");
const path = require("node:path");
const { DatabaseSync } = require("node:sqlite");

/* ---------- env (tiny .env.local loader, no values in code) ---------- */
for (const f of [".env.local", ".env"]) {
  const p = path.join(__dirname, f);
  if (fs.existsSync(p)) for (const line of fs.readFileSync(p, "utf8").split("\n")) {
    const m = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$/i); if (m && !process.env[m[1]]) process.env[m[1]] = m[2];
  }
}
const PORT = +(process.env.PORT || 8787);
const DEV = (process.env.NODE_ENV || "development") !== "production";
const STRIPE_KEY = process.env.STRIPE_SECRET_KEY || "";
const STRIPE_WH = process.env.STRIPE_WEBHOOK_SECRET || "";
const RESEND_KEY = process.env.RESEND_API_KEY || "";
const MAIL_FROM = process.env.MAIL_FROM || "Booth Clone <onboarding@example.local>";

/* ---------- db ---------- */
const db = new DatabaseSync(path.join(__dirname, "data", "booth.db"));
db.exec(`
CREATE TABLE IF NOT EXISTS operators(id TEXT PRIMARY KEY,email TEXT UNIQUE NOT NULL,pass_hash TEXT NOT NULL,verified INTEGER NOT NULL DEFAULT 0,created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS auth_tokens(id TEXT PRIMARY KEY,user_id TEXT NOT NULL,kind TEXT NOT NULL,token_hash TEXT NOT NULL,expires_at TEXT NOT NULL,used INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS sessions_auth(id TEXT PRIMARY KEY,user_id TEXT NOT NULL,token_hash TEXT NOT NULL,created_at TEXT NOT NULL,expires_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS devices(id TEXT PRIMARY KEY,owner_id TEXT NOT NULL,name TEXT,device_token_hash TEXT UNIQUE,platform TEXT NOT NULL DEFAULT 'windows',is_active INTEGER NOT NULL DEFAULT 1,last_seen_at TEXT,created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS pairing_codes(code TEXT PRIMARY KEY,device_name TEXT,claimed_by TEXT,device_id TEXT,expires_at TEXT NOT NULL,created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS events(id TEXT PRIMARY KEY,owner_id TEXT NOT NULL,name TEXT NOT NULL,date TEXT,timezone TEXT NOT NULL DEFAULT 'UTC',color TEXT,photos INTEGER NOT NULL DEFAULT 3,paper TEXT NOT NULL DEFAULT '4x6',status TEXT NOT NULL DEFAULT 'draft',sync_version INTEGER NOT NULL DEFAULT 1,created_at TEXT NOT NULL,updated_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS templates(id TEXT PRIMARY KEY,owner_id TEXT,name TEXT NOT NULL,category TEXT,source TEXT NOT NULL DEFAULT 'custom',paper_size TEXT NOT NULL DEFAULT '4x6',layout TEXT NOT NULL DEFAULT '{}',created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS galleries(id TEXT PRIMARY KEY,event_id TEXT UNIQUE NOT NULL,owner_id TEXT NOT NULL,public_slug TEXT UNIQUE NOT NULL,expires_at TEXT,created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS booth_sessions(id TEXT PRIMARY KEY,event_id TEXT NOT NULL,device_id TEXT,owner_id TEXT NOT NULL,mode TEXT NOT NULL DEFAULT 'photo',status TEXT NOT NULL DEFAULT 'completed',local_sequence INTEGER,started_at TEXT,completed_at TEXT,created_at TEXT NOT NULL,UNIQUE(event_id,device_id,local_sequence));
CREATE TABLE IF NOT EXISTS captures(id TEXT PRIMARY KEY,session_id TEXT NOT NULL,owner_id TEXT NOT NULL,type TEXT NOT NULL DEFAULT 'photo',sequence_index INTEGER NOT NULL DEFAULT 0,url TEXT,created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS print_jobs(id TEXT PRIMARY KEY,client_job_id TEXT NOT NULL,session_id TEXT,device_id TEXT,owner_id TEXT NOT NULL,paper_size TEXT,status TEXT NOT NULL DEFAULT 'queued',created_at TEXT NOT NULL,UNIQUE(device_id,client_job_id));
CREATE TABLE IF NOT EXISTS shares(id TEXT PRIMARY KEY,idempotency_key TEXT UNIQUE NOT NULL,session_id TEXT,owner_id TEXT NOT NULL,channel TEXT NOT NULL,recipient TEXT,status TEXT NOT NULL DEFAULT 'queued',provider_id TEXT,created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS payments(id TEXT PRIMARY KEY,owner_id TEXT NOT NULL,session_id TEXT,type TEXT NOT NULL,amount_cents INTEGER NOT NULL,currency TEXT NOT NULL DEFAULT 'USD',provider TEXT NOT NULL DEFAULT 'stripe',stripe_payment_intent_id TEXT UNIQUE,status TEXT NOT NULL DEFAULT 'waiting',checkout_url TEXT,created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS webhook_events(id TEXT PRIMARY KEY,provider TEXT NOT NULL,event_id TEXT UNIQUE NOT NULL,processed_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS jobs(id TEXT PRIMARY KEY,kind TEXT NOT NULL,payload TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'queued',attempts INTEGER NOT NULL DEFAULT 0,last_error TEXT,created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS subscriptions(owner_id TEXT PRIMARY KEY,status TEXT NOT NULL DEFAULT 'trialing',devices_included INTEGER NOT NULL DEFAULT 2,stripe_customer_id TEXT,stripe_subscription_id TEXT,updated_at TEXT NOT NULL);
`);

/* ---------- helpers ---------- */
const uid = () => crypto.randomUUID();
const now = () => new Date().toISOString();
const sha = s => crypto.createHash("sha256").update(s).digest("hex");
const slug = () => crypto.randomBytes(9).toString("base64url"); // 12-char gallery slug
function hashPass(pw) { const salt = crypto.randomBytes(16); const h = crypto.scryptSync(pw, salt, 64); return salt.toString("hex") + ":" + h.toString("hex"); }
function checkPass(pw, stored) { const [s, h] = stored.split(":"); const calc = crypto.scryptSync(pw, Buffer.from(s, "hex"), 64); return crypto.timingSafeEqual(calc, Buffer.from(h, "hex")); }
const isEmail = s => typeof s === "string" && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s) && s.length <= 254;
const str = (v, max, req = true) => typeof v === "string" && v.length <= max && (!req || v.length > 0);
function canAccess(user, ownerId) { return !!user && user.id === ownerId; } // THE authorisation function: every owner-scoped query goes through this / owner_id filter
function send(res, code, obj, headers = {}) { const b = JSON.stringify(obj); res.writeHead(code, { "content-type": "application/json", ...headers }); res.end(b); }
function readBody(req, limit = 2_000_000) { return new Promise((res, rej) => { let n = 0; const chunks = []; req.on("data", c => { n += c.length; if (n > limit) { rej(new Error("too_large")); req.destroy(); } else chunks.push(c); }); req.on("end", () => res(Buffer.concat(chunks))); req.on("error", rej); }); }
async function jsonBody(req) { const b = await readBody(req); if (!b.length) return {}; return JSON.parse(b.toString("utf8")); }

/* rate limit: in-memory, per ip+bucket */
const rl = new Map();
function rateLimit(req, bucket, max, windowMs) { const key = bucket + ":" + (req.socket.remoteAddress || "?"); const t = Date.now(); const arr = (rl.get(key) || []).filter(x => t - x < windowMs); arr.push(t); rl.set(key, arr); return arr.length <= max; }

/* auth: http-only secure-in-prod session cookie, or Bearer device token */
function getUser(req) { const m = (req.headers.cookie || "").match(/bc_session=([A-Za-z0-9_-]+)/); const tok = m ? m[1] : (req.headers.authorization || "").replace(/^Bearer /, ""); if (!tok) return null;
  const row = db.prepare("SELECT u.* FROM sessions_auth s JOIN operators u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at>?").get(sha(tok), now()); return row || null; }
function getDevice(req) { const tok = (req.headers.authorization || "").replace(/^Bearer /, ""); if (!tok) return null;
  return db.prepare("SELECT * FROM devices WHERE device_token_hash=? AND is_active=1").get(sha(tok)) || null; }
function sessionCookie(res, tok) { res.setHeader("set-cookie", `bc_session=${tok}; HttpOnly; Path=/; SameSite=Lax; Max-Age=2592000${DEV ? "" : "; Secure"}`); }
function makeToken(userId, kind, mins) { const tok = crypto.randomBytes(32).toString("base64url"); db.prepare("INSERT INTO auth_tokens VALUES(?,?,?,?,?,0)").run(uid(), userId, kind, sha(tok), new Date(Date.now() + mins * 60000).toISOString()); return tok; }
function useToken(tok, kind) { const r = db.prepare("SELECT * FROM auth_tokens WHERE token_hash=? AND kind=? AND used=0 AND expires_at>?").get(sha(tok), kind, now()); if (!r) return null; db.prepare("UPDATE auth_tokens SET used=1 WHERE id=?").run(r.id); return r; }
function queueJob(kind, payload) { db.prepare("INSERT INTO jobs VALUES(?,?,?, 'queued',0,NULL,?)").run(uid(), kind, JSON.stringify(payload), now()); }
function mailOutbox(to, subject, text) { // dev/no-key path: written to a local log, NEVER claimed as sent
  fs.appendFileSync(path.join(__dirname, "data", "mail-outbox.log"), JSON.stringify({ at: now(), to, subject, text, provider: RESEND_KEY ? "resend" : "local-outbox" }) + "\n"); }

/* ---------- jobs worker: share dispatch + mail ---------- */
async function sendEmail(to, subject, text) {
  if (!RESEND_KEY) { mailOutbox(to, subject, text); return { provider: "local-outbox", id: null }; }
  const r = await fetch("https://api.resend.com/emails", { method: "POST", headers: { authorization: `Bearer ${RESEND_KEY}`, "content-type": "application/json" }, body: JSON.stringify({ from: MAIL_FROM, to, subject, text }) });
  if (!r.ok) throw new Error("resend_" + r.status); const j = await r.json(); return { provider: "resend", id: j.id };
}
setInterval(async () => {
  const jobs = db.prepare("SELECT * FROM jobs WHERE status='queued' AND attempts<3 LIMIT 10").all();
  for (const j of jobs) { const p = JSON.parse(j.payload);
    try { if (j.kind === "share.email") { const out = await sendEmail(p.recipient, "Your photo is ready", `View and download your photo: ${p.galleryUrl || "(gallery link in the booth app)"}`);
        db.prepare("UPDATE shares SET status=?,provider_id=? WHERE id=?").run(out.provider === "resend" ? "sent" : "sent_dev_outbox", out.id, p.shareId); }
      if (j.kind === "mail") await sendEmail(p.to, p.subject, p.text);
      db.prepare("UPDATE jobs SET status='done' WHERE id=?").run(j.id);
    } catch (e) { const a = j.attempts + 1; db.prepare("UPDATE jobs SET attempts=?,last_error=?,status=? WHERE id=?").run(a, String(e.message), a >= 3 ? "dead" : "queued", j.id); if (a >= 3 && j.kind === "share.email") db.prepare("UPDATE shares SET status='failed' WHERE id=?").run(p.shareId); } }
}, 3000).unref();

/* ---------- server ---------- */
const server = http.createServer(async (req, res) => {
  const u = new URL(req.url, "http://x"); const seg = u.pathname.split("/").filter(Boolean);
  try {
    /* ===== public gallery S18 ===== */
    if (req.method === "GET" && seg[0] === "g" && seg[1]) { const g = db.prepare("SELECT * FROM galleries WHERE public_slug=?").get(seg[1]);
      if (!g || (g.expires_at && g.expires_at < now())) return send(res, 404, { error: "gallery_not_found_or_expired" });
      const sessions = db.prepare("SELECT s.id,s.mode,s.completed_at FROM booth_sessions s WHERE s.event_id=? ORDER BY s.completed_at DESC LIMIT 100").all(g.event_id);
      const caps = db.prepare("SELECT c.id,c.session_id,c.url FROM captures c JOIN booth_sessions s ON s.id=c.session_id WHERE s.event_id=?").all(g.event_id);
      return send(res, 200, { gallery: { eventId: g.event_id, expiresAt: g.expires_at }, sessions, captures: caps }); }

    if (seg[0] !== "api") return send(res, 404, { error: "not_found" });
    const body = ["POST", "PATCH", "PUT"].includes(req.method) ? await jsonBody(req).catch(() => null) : {};
    if (body === null) return send(res, 400, { error: "invalid_json_or_too_large" });
    const R = seg.slice(2).join("/"); // route after /api/v1

    /* ===== auth ===== */
    if (R === "auth/signup" && req.method === "POST") { if (!rateLimit(req, "signup", 5, 3600e3)) return send(res, 429, { error: "rate_limited" });
      if (!isEmail(body.email) || !str(body.password, 128) || body.password.length < 10) return send(res, 422, { error: "email_and_password_10plus_required" });
      if (db.prepare("SELECT 1 FROM operators WHERE email=?").get(body.email.toLowerCase())) return send(res, 409, { error: "email_in_use" });
      const id = uid(); db.prepare("INSERT INTO operators VALUES(?,?,?,0,?)").run(id, body.email.toLowerCase(), hashPass(body.password), now());
      db.prepare("INSERT INTO subscriptions(owner_id,updated_at) VALUES(?,?)").run(id, now());
      const tok = makeToken(id, "verify", 24 * 60); queueJob("mail", { to: body.email, subject: "Verify your email", text: `Verification token (dev log only): ${tok}` }); mailOutbox(body.email, "Verify your email", `token:${tok}`);
      return send(res, 201, { id, verified: false, ...(DEV ? { dev_verify_token: tok } : {}) }); }
    if (R === "auth/verify" && req.method === "POST") { const r = useToken(body.token || "", "verify"); if (!r) return send(res, 400, { error: "invalid_or_expired_token" });
      db.prepare("UPDATE operators SET verified=1 WHERE id=?").run(r.user_id); return send(res, 200, { verified: true }); }
    if (R === "auth/login" && req.method === "POST") { if (!rateLimit(req, "login", 10, 15 * 60e3)) return send(res, 429, { error: "rate_limited" });
      const user = db.prepare("SELECT * FROM operators WHERE email=?").get((body.email || "").toLowerCase());
      if (!user || !checkPass(body.password || "", user.pass_hash)) return send(res, 401, { error: "invalid_credentials" });
      if (!user.verified) return send(res, 403, { error: "email_not_verified" });
      const tok = crypto.randomBytes(32).toString("base64url"); db.prepare("INSERT INTO sessions_auth VALUES(?,?,?,?,?)").run(uid(), user.id, sha(tok), now(), new Date(Date.now() + 30 * 864e5).toISOString());
      sessionCookie(res, tok); return send(res, 200, { id: user.id, email: user.email }); }
    if (R === "auth/logout" && req.method === "POST") { const m = (req.headers.cookie || "").match(/bc_session=([A-Za-z0-9_-]+)/); if (m) db.prepare("DELETE FROM sessions_auth WHERE token_hash=?").run(sha(m[1]));
      res.setHeader("set-cookie", "bc_session=; HttpOnly; Path=/; Max-Age=0"); return send(res, 200, { ok: true }); }
    if (R === "auth/logout-all" && req.method === "POST") { const user = getUser(req); if (!user) return send(res, 401, { error: "unauthorized" }); db.prepare("DELETE FROM sessions_auth WHERE user_id=?").run(user.id); return send(res, 200, { ok: true }); }
    if (R === "auth/password-reset" && req.method === "POST") { if (!rateLimit(req, "pwreset", 5, 3600e3)) return send(res, 429, { error: "rate_limited" });
      const user = db.prepare("SELECT * FROM operators WHERE email=?").get((body.email || "").toLowerCase()); // always 200: no account enumeration
      if (user) { const tok = makeToken(user.id, "reset", 60); mailOutbox(user.email, "Password reset", `token:${tok}`); if (DEV) return send(res, 200, { ok: true, dev_reset_token: tok }); }
      return send(res, 200, { ok: true }); }
    if (R === "auth/password-reset/confirm" && req.method === "POST") { const r = useToken(body.token || "", "reset"); if (!r || !str(body.password, 128) || body.password.length < 10) return send(res, 400, { error: "invalid_token_or_password" });
      db.prepare("UPDATE operators SET pass_hash=? WHERE id=?").run(hashPass(body.password), r.user_id); db.prepare("DELETE FROM sessions_auth WHERE user_id=?").run(r.user_id); return send(res, 200, { ok: true }); }
    if (R === "auth/delete-account" && req.method === "POST") { const user = getUser(req); if (!user) return send(res, 401, { error: "unauthorized" });
      if (!checkPass(body.password || "", user.pass_hash)) return send(res, 401, { error: "invalid_credentials" });
      for (const t of ["events", "templates", "booth_sessions", "captures", "shares", "print_jobs", "payments", "devices", "galleries"]) db.prepare(`DELETE FROM ${t} WHERE owner_id=?`).run(user.id);
      db.prepare("DELETE FROM sessions_auth WHERE user_id=?").run(user.id); db.prepare("DELETE FROM subscriptions WHERE owner_id=?").run(user.id); db.prepare("DELETE FROM operators WHERE id=?").run(user.id);
      return send(res, 200, { deleted: true }); }
    if (R === "me" && req.method === "GET") { const user = getUser(req); if (!user) return send(res, 401, { error: "unauthorized" }); return send(res, 200, { id: user.id, email: user.email, subscription: db.prepare("SELECT * FROM subscriptions WHERE owner_id=?").get(user.id) }); }

    /* ===== device pairing (device-code flow) ===== */
    if (R === "auth/device-code" && req.method === "POST") { const code = String(crypto.randomInt(100000, 999999));
      db.prepare("INSERT INTO pairing_codes VALUES(?,?,NULL,NULL,?,?)").run(code, body.device_name || null, new Date(Date.now() + 10 * 60000).toISOString(), now()); return send(res, 201, { code, expires_in_minutes: 10 }); }
    if (R === "devices" && req.method === "POST") { const user = getUser(req); if (!user) return send(res, 401, { error: "unauthorized" });
      const pc = db.prepare("SELECT * FROM pairing_codes WHERE code=? AND expires_at>?").get(body.code || "", now()); if (!pc || pc.claimed_by) return send(res, 400, { error: "invalid_or_used_code" });
      const sub = db.prepare("SELECT * FROM subscriptions WHERE owner_id=?").get(user.id); const active = db.prepare("SELECT COUNT(*) n FROM devices WHERE owner_id=? AND is_active=1").get(user.id).n;
      if (active >= (sub ? sub.devices_included : 2)) return send(res, 402, { error: "device_limit_reached", included: sub.devices_included });
      const id = uid(), tok = crypto.randomBytes(32).toString("base64url");
      db.prepare("INSERT INTO devices(id,owner_id,name,device_token_hash,created_at) VALUES(?,?,?,?,?)").run(id, user.id, pc.device_name || body.name || "Booth", sha(tok), now());
      db.prepare("UPDATE pairing_codes SET claimed_by=?,device_id=? WHERE code=?").run(user.id, id, pc.code);
      return send(res, 201, { device_id: id, device_token: tok }); }

    /* everything below needs operator OR device auth */
    const user = getUser(req), device = user ? null : getDevice(req);
    if (!user && !device) return send(res, 401, { error: "unauthorized" });
    const ownerId = user ? user.id : device.owner_id;
    if (device) db.prepare("UPDATE devices SET last_seen_at=? WHERE id=?").run(now(), device.id);

    /* ===== events / templates / screens ===== */
    if (R === "events" && req.method === "GET") return send(res, 200, { events: db.prepare("SELECT * FROM events WHERE owner_id=? ORDER BY created_at DESC").all(ownerId) });
    if (R === "events" && req.method === "POST") { if (!str(body.name, 60)) return send(res, 422, { error: "name_required_max60" });
      const id = uid(); db.prepare("INSERT INTO events(id,owner_id,name,date,timezone,color,photos,paper,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)").run(id, ownerId, body.name, body.date || null, body.timezone || "UTC", body.color || null, [1, 3, 4].includes(body.photos) ? body.photos : 3, ["4x6", "strip"].includes(body.paper) ? body.paper : "4x6", now(), now());
      return send(res, 201, db.prepare("SELECT * FROM events WHERE id=?").get(id)); }
    const evM = R.match(/^events\/([0-9a-f-]{36})$/); 
    if (evM && req.method === "PATCH") { const ev = db.prepare("SELECT * FROM events WHERE id=?").get(evM[1]); if (!ev || !canAccess({ id: ownerId }, ev.owner_id)) return send(res, 404, { error: "not_found" });
      const name = str(body.name, 60, false) ? body.name : ev.name; db.prepare("UPDATE events SET name=?,color=?,photos=?,paper=?,sync_version=sync_version+1,updated_at=? WHERE id=?").run(name, body.color ?? ev.color, body.photos ?? ev.photos, body.paper ?? ev.paper, now(), ev.id);
      return send(res, 200, db.prepare("SELECT * FROM events WHERE id=?").get(ev.id)); }
    const pubM = R.match(/^events\/([0-9a-f-]{36})\/publish$/);
    if (pubM && req.method === "POST") { const ev = db.prepare("SELECT * FROM events WHERE id=?").get(pubM[1]); if (!ev || ev.owner_id !== ownerId) return send(res, 404, { error: "not_found" });
      db.prepare("UPDATE events SET status='published',sync_version=sync_version+1,updated_at=? WHERE id=?").run(now(), ev.id);
      if (!db.prepare("SELECT 1 FROM galleries WHERE event_id=?").get(ev.id)) db.prepare("INSERT INTO galleries VALUES(?,?,?,?,?,?)").run(uid(), ev.id, ownerId, slug(), new Date(Date.now() + 90 * 864e5).toISOString(), now());
      return send(res, 200, { published: true, gallery: db.prepare("SELECT public_slug,expires_at FROM galleries WHERE event_id=?").get(ev.id) }); }
    if (R === "templates" && req.method === "GET") return send(res, 200, { templates: db.prepare("SELECT * FROM templates WHERE owner_id IS NULL OR owner_id=?").all(ownerId) });
    if (R === "templates" && req.method === "POST") { if (!str(body.name, 80)) return send(res, 422, { error: "name_required" }); const id = uid();
      db.prepare("INSERT INTO templates(id,owner_id,name,category,paper_size,layout,created_at) VALUES(?,?,?,?,?,?,?)").run(id, ownerId, body.name, body.category || null, body.paper_size || "4x6", JSON.stringify(body.layout || {}), now());
      return send(res, 201, db.prepare("SELECT * FROM templates WHERE id=?").get(id)); }
    const syncM = R.match(/^devices\/([0-9a-f-]{36})\/sync-bundle$/);
    if (syncM && req.method === "GET") { if (!device || device.id !== syncM[1]) return send(res, 403, { error: "device_mismatch" });
      return send(res, 200, { events: db.prepare("SELECT * FROM events WHERE owner_id=? AND status IN ('published','live')").all(ownerId), templates: db.prepare("SELECT * FROM templates WHERE owner_id IS NULL OR owner_id=?").all(ownerId) }); }

    /* ===== sessions sync (idempotent), captures, prints, shares ===== */
    if (R === "sessions/sync" && req.method === "POST") { const out = { accepted: [], duplicates: [] };
      for (const s of (body.sessions || [])) { if (!s.id || !s.event_id) continue; const ev = db.prepare("SELECT * FROM events WHERE id=?").get(s.event_id); if (!ev || ev.owner_id !== ownerId) continue;
        const ex = db.prepare("SELECT id FROM booth_sessions WHERE id=?").get(s.id); if (ex) { out.duplicates.push(s.id); continue; }
        try { db.prepare("INSERT INTO booth_sessions(id,event_id,device_id,owner_id,mode,status,local_sequence,started_at,completed_at,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)").run(s.id, s.event_id, device ? device.id : (s.device_id || null), ownerId, s.mode || "photo", "completed", s.local_sequence ?? null, s.started_at || now(), s.completed_at || now(), now());
          for (const [i, c] of (s.captures || []).entries()) db.prepare("INSERT OR IGNORE INTO captures VALUES(?,?,?,?,?,?,?)").run(c.id || uid(), s.id, ownerId, c.type || "photo", i, c.url || null, now());
          out.accepted.push(s.id); } catch (e) { out.duplicates.push(s.id); } }
      return send(res, 200, out); }
    if (R === "shares" && req.method === "POST") { if (!rateLimit(req, "share", 30, 60e3)) return send(res, 429, { error: "rate_limited" });
      if (!body.idempotency_key || !["email", "sms", "qr", "whatsapp"].includes(body.channel)) return send(res, 422, { error: "idempotency_key_and_valid_channel_required" });
      if (body.channel === "email" && !isEmail(body.recipient || "")) return send(res, 422, { error: "valid_email_required" });
      const ex = db.prepare("SELECT * FROM shares WHERE idempotency_key=?").get(body.idempotency_key); if (ex) return send(res, 200, { share: ex, duplicate: true });
      const id = uid(); db.prepare("INSERT INTO shares VALUES(?,?,?,?,?,?, 'queued',NULL,?)").run(id, body.idempotency_key, body.session_id || null, ownerId, body.channel, body.recipient || null, now());
      if (body.channel === "email") queueJob("share.email", { shareId: id, recipient: body.recipient, galleryUrl: body.gallery_url || null });
      return send(res, 201, { share: db.prepare("SELECT * FROM shares WHERE id=?").get(id) }); }
    if (R === "print-jobs/sync" && req.method === "POST") { let n = 0; for (const j of (body.jobs || [])) { if (!j.client_job_id) continue;
        db.prepare("INSERT INTO print_jobs(id,client_job_id,session_id,device_id,owner_id,paper_size,status,created_at) VALUES(?,?,?,?,?,?,?,?) ON CONFLICT(device_id,client_job_id) DO UPDATE SET status=excluded.status").run(j.id || uid(), j.client_job_id, j.session_id || null, device ? device.id : j.device_id, ownerId, j.paper_size || "4x6", j.status || "queued", now()); n++; }
      return send(res, 200, { synced: n }); }

    /* ===== payments: Stripe TEST MODE only, official API, no card forms ===== */
    if (R === "payments/session-checkout" && req.method === "POST") {
      if (!STRIPE_KEY) return send(res, 501, { error: "stripe_not_configured", detail: "User must add their own STRIPE_SECRET_KEY (test mode) to .env.local" });
      if (!STRIPE_KEY.startsWith("sk_test_")) return send(res, 400, { error: "test_mode_only_until_deploy" });
      if (!Number.isInteger(body.amount_cents) || body.amount_cents <= 0) return send(res, 422, { error: "amount_cents_positive_integer_required" });
      const form = new URLSearchParams({ mode: "payment", success_url: body.success_url || "http://localhost:8787/paid", cancel_url: body.cancel_url || "http://localhost:8787/cancelled", "line_items[0][quantity]": "1", "line_items[0][price_data][currency]": (body.currency || "usd").toLowerCase(), "line_items[0][price_data][unit_amount]": String(body.amount_cents), "line_items[0][price_data][product_data][name]": body.label || "Photo booth print" });
      const r = await fetch("https://api.stripe.com/v1/checkout/sessions", { method: "POST", headers: { authorization: `Bearer ${STRIPE_KEY}`, "content-type": "application/x-www-form-urlencoded" }, body: form });
      const j = await r.json(); if (!r.ok) return send(res, 502, { error: "stripe_error", detail: j.error && j.error.code });
      const id = uid(); db.prepare("INSERT INTO payments(id,owner_id,session_id,type,amount_cents,currency,stripe_payment_intent_id,status,checkout_url,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)").run(id, ownerId, body.session_id || null, body.type || "per_print", body.amount_cents, (body.currency || "USD").toUpperCase(), j.payment_intent || j.id, "waiting", j.url, now());
      return send(res, 201, { payment_id: id, checkout_url: j.url, qr_payload: j.url }); }
    const payM = R.match(/^payments\/([0-9a-f-]{36})\/status$/);
    if (payM && req.method === "GET") { const p = db.prepare("SELECT id,status,amount_cents,currency,type FROM payments WHERE id=? AND owner_id=?").get(payM[1], ownerId); if (!p) return send(res, 404, { error: "not_found" }); return send(res, 200, p); }

    /* ===== webhooks out registration ===== */
    if (R === "webhooks" && req.method === "POST") return send(res, 501, { error: "webhooks_out_in_m4", detail: "Registered in architecture S22; delivery worker lands with Copilot/API milestone M4" });

    return send(res, 404, { error: "route_not_found", route: R });
  } catch (e) { return send(res, 500, { error: "server_error", detail: DEV ? String(e.message) : undefined }); }
});

/* stripe webhook: separate raw-body route handled before JSON parsing would be ideal;
   in this zero-dep server it is mounted by re-reading: pathname check at top-level wrapper */
const orig = server.listeners("request")[0];
server.removeAllListeners("request");
server.on("request", async (req, res) => {
  if (req.method === "POST" && req.url.startsWith("/webhooks/stripe")) {
    const raw = await readBody(req, 1_000_000); const sig = req.headers["stripe-signature"] || "";
    if (!STRIPE_WH) return send(res, 501, { error: "webhook_secret_not_configured" });
    const m = sig.match(/t=(\d+),v1=([0-9a-f]+)/); if (!m) return send(res, 400, { error: "bad_signature_header" });
    const expected = crypto.createHmac("sha256", STRIPE_WH).update(`${m[1]}.${raw.toString("utf8")}`).digest("hex");
    if (!crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(m[2]))) return send(res, 400, { error: "signature_mismatch" });
    const ev = JSON.parse(raw.toString("utf8"));
    if (db.prepare("SELECT 1 FROM webhook_events WHERE event_id=?").get(ev.id)) return send(res, 200, { received: true, duplicate: true }); // idempotent: Stripe retries
    db.prepare("INSERT INTO webhook_events VALUES(?,?,?,?)").run(uid(), "stripe", ev.id, now());
    if (ev.type === "payment_intent.succeeded") db.prepare("UPDATE payments SET status='paid' WHERE stripe_payment_intent_id=?").run(ev.data.object.id);
    if (ev.type === "payment_intent.payment_failed") db.prepare("UPDATE payments SET status='failed' WHERE stripe_payment_intent_id=?").run(ev.data.object.id);
    if (ev.type === "checkout.session.expired") db.prepare("UPDATE payments SET status='expired' WHERE stripe_payment_intent_id=?").run(ev.data.object.payment_intent);
    if (ev.type === "customer.subscription.updated" || ev.type === "customer.subscription.deleted") { const cust = ev.data.object.customer; db.prepare("UPDATE subscriptions SET status=?,stripe_subscription_id=?,updated_at=? WHERE stripe_customer_id=?").run(ev.type.endsWith("deleted") ? "cancelled" : ev.data.object.status, ev.data.object.id, now(), cust); }
    if (ev.type === "invoice.payment_failed") { const cust = ev.data.object.customer; db.prepare("UPDATE subscriptions SET status='past_due',updated_at=? WHERE stripe_customer_id=?").run(now(), cust); }
    return send(res, 200, { received: true });
  }
  return orig(req, res);
});

if (require.main === module) server.listen(PORT, () => console.log(`booth-backend on :${PORT} dev=${DEV} stripe=${STRIPE_KEY ? "test-configured" : "off"} resend=${RESEND_KEY ? "on" : "off (local outbox)"}`));
module.exports = server;
