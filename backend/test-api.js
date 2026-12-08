"use strict";
/* Live API tests for replica-backend: auth, 2nd-user isolation, device limit, idempotency. */
const assert = require("node:assert");
const B = "http://localhost:8787/api/v1";
let cookieA = "", cookieB = "";
async function call(method, path, body, cookie, bearer) {
  const r = await fetch(B + path, { method, headers: { "content-type": "application/json", ...(cookie ? { cookie } : {}), ...(bearer ? { authorization: "Bearer " + bearer } : {}) }, body: body ? JSON.stringify(body) : undefined });
  const j = await r.json().catch(() => ({}));
  return { status: r.status, j, cookie: (r.headers.get("set-cookie") || "").split(";")[0] };
}
(async () => {
  const stamp = Date.now();
  // signup + verify + login, user A and B
  for (const [tag, set] of [["a", v => cookieA = v], ["b", v => cookieB = v]]) {
    const s = await call("POST", "/auth/signup", { email: `user${tag}${stamp}@example.test`, password: "test-password-123" });
    assert.equal(s.status, 201, "signup " + tag);
    const v = await call("POST", "/auth/verify", { token: s.j.dev_verify_token }); assert.equal(v.status, 200, "verify " + tag);
    const l = await call("POST", "/auth/login", { email: `user${tag}${stamp}@example.test`, password: "test-password-123" });
    assert.equal(l.status, 200, "login " + tag); set(l.cookie);
  }
  console.log("PASS auth: signup/verify/login x2");

  // A creates event, publishes (gallery slug created)
  const ev = await call("POST", "/events", { name: "Test Wedding", date: "2026-12-20", photos: 3, paper: "4x6" }, cookieA);
  assert.equal(ev.status, 201); const evId = ev.j.id;
  const pub = await call("POST", `/events/${evId}/publish`, {}, cookieA); assert.equal(pub.status, 200); assert.ok(pub.j.gallery.public_slug);
  console.log("PASS events: create + publish + gallery slug");

  // 2nd-user isolation: B must NOT see A's event, and PATCH must 404
  const bList = await call("GET", "/events", null, cookieB); assert.equal(bList.j.events.length, 0, "B sees none of A's events");
  const bPatch = await call("PATCH", `/events/${evId}`, { name: "Hijacked" }, cookieB); assert.equal(bPatch.status, 404, "B cannot patch A's event");
  const g = await fetch(`http://localhost:8787/g/${pub.j.gallery.public_slug}`); assert.equal(g.status, 200);
  console.log("PASS isolation: second user gets nothing back");

  // device pairing + limit (2 included): pair 2 ok, 3rd rejected
  const tokens = [];
  for (let i = 0; i < 3; i++) {
    const dc = await call("POST", "/auth/device-code", { device_name: "Booth " + i });
    const d = await call("POST", "/devices", { code: dc.j.code }, cookieA);
    if (i < 2) { assert.equal(d.status, 201, "device " + i); tokens.push(d.j.device_token); }
    else { assert.equal(d.status, 402, "3rd device over limit"); assert.equal(d.j.error, "device_limit_reached"); }
  }
  console.log("PASS devices: pairing works, 2-device limit enforced in API");

  // sync-bundle requires matching device token
  const bundle = await call("GET", `/devices/${"00000000-0000-0000-0000-000000000000"}/sync-bundle`, null, null, tokens[0]);
  assert.equal(bundle.status, 403, "wrong device id rejected");

  // session sync idempotent: same session twice -> duplicate, not double row
  const sess = { id: "11111111-1111-4111-8111-111111111111", event_id: evId, mode: "photo", local_sequence: 1, captures: [{ id: "22222222-2222-4222-8222-222222222222", type: "photo" }] };
  // use a fresh uuid-like id per run to avoid clashing with previous test runs
  sess.id = crypto.randomUUID(); sess.captures[0].id = crypto.randomUUID();
  const s1 = await call("POST", "/sessions/sync", { sessions: [sess] }, null, tokens[0]); assert.deepEqual(s1.j.accepted, [sess.id]);
  const s2 = await call("POST", "/sessions/sync", { sessions: [sess] }, null, tokens[0]); assert.deepEqual(s2.j.duplicates, [sess.id]);
  console.log("PASS sync: session sync is idempotent");

  // share idempotency + validation
  const key = "share-" + stamp;
  const sh1 = await call("POST", "/shares", { idempotency_key: key, channel: "email", recipient: "guest@example.com", session_id: sess.id }, null, tokens[0]); assert.equal(sh1.status, 201);
  const sh2 = await call("POST", "/shares", { idempotency_key: key, channel: "email", recipient: "guest@example.com", session_id: sess.id }, null, tokens[0]); assert.equal(sh2.status, 200); assert.equal(sh2.j.duplicate, true);
  const bad = await call("POST", "/shares", { idempotency_key: "x" + stamp, channel: "email", recipient: "not-an-email" }, null, tokens[0]); assert.equal(bad.status, 422);
  console.log("PASS shares: idempotency key dedupes, invalid email rejected");

  // payments without Stripe key -> honest 501, not a fake success
  const pay = await call("POST", "/payments/session-checkout", { amount_cents: 500, type: "per_print" }, cookieA);
  assert.equal(pay.status, 501); assert.equal(pay.j.error, "stripe_not_configured");
  console.log("PASS payments: no key = 501 stripe_not_configured (test mode only when configured)");

  // account deletion actually deletes
  const del = await call("POST", "/auth/delete-account", { password: "test-password-123" }, cookieB); assert.equal(del.status, 200);
  const meB = await call("GET", "/me", null, cookieB); assert.equal(meB.status, 401);
  console.log("PASS account deletion: B deleted, session revoked");

  console.log("\nALL BACKEND TESTS PASSED");
})().catch(e => { console.error("FAIL", e); process.exit(1); });
