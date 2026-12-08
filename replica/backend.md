# Backend — LumaBooth clone (replica-backend)

> **UPDATE 2026-12-08 (user decision): production database = MySQL on cloud/shared hosting.**
> Production backend is now `backend-php/` (PHP 8.2 + PDO MySQL, `public/api.php` + `public/cron.php`, config in `private/config.php` from `config.example.php`) with schema `replica/schema-mysql.sql` (23 tables, MySQL 8 / MariaDB 10.4+). Deploy: create DB + user in cPanel, import schema via phpMyAdmin, upload `public/` to public_html and `private/` outside it, set a 1-minute cron for cron.php.
> The Node server below remains the **local dev reference** (same API contracts, tests still valid as contract tests). The "Blocked on the user: create Supabase project" item at the bottom is **cancelled** — replaced by: create the MySQL database in your hosting cPanel and fill `private/config.php`. Stripe/Resend items still apply, unchanged.

Code: `backend/` — zero-dependency Node >=22 (`node:sqlite`), `node server.js` on :8787, tests `node run-tests.js`.
Why not Next.js+Supabase yet: the user has not created Supabase/Stripe/Resend projects (per skill rules, the user creates accounts and keys; the assistant never signs up or enters live keys). This server implements the **same /api/v1 contracts** as architecture.md against local SQLite, so screens don't change when it swaps to Supabase Postgres (`replica/schema.sql` is the production migration). Providers switch on only when the user adds their own test keys to `backend/.env.local` (names in `backend/.env.example`, no values committed).

## What is working (all covered by live API tests, 8/8 PASS 2026-12-08)

- **Auth:** email signup (password >=10, scrypt hash), email verification token, login with http-only session cookie, logout, logout-everywhere, password reset (no account enumeration, sessions revoked on reset), **account deletion that actually deletes** all owner rows + sessions.
- **Authorisation:** one owner rule (`canAccess` + `owner_id` filter on every query). Tested: user B lists 0 of A's events and gets 404 patching A's event.
- **Device pairing:** device-code flow (10-min code), device token (SHA-256 hashed at rest), **2-device limit enforced in the API** (3rd device = 402 device_limit_reached), sync-bundle requires the matching device token (403 otherwise).
- **Events/templates:** CRUD, publish creates the public gallery (12-char slug, 90-day expiry), sync-bundle for booths.
- **Session sync:** booth pushes batches; **idempotent by session id + (event,device,local_sequence)** — resending returns duplicates, never double rows.
- **Shares:** `idempotency_key unique` dedupes (200 duplicate:true), email validated server-side, rate-limited, dispatched by a job worker with retries + dead-letter.
- **Email:** Resend official API when `RESEND_API_KEY` is set. Without a key, mail goes to `data/mail-outbox.log` and shares are marked `sent_dev_outbox` — **never claimed as delivered**.
- **Payments (guest cashless):** Stripe Checkout via official API, **test mode only** (`sk_test_` enforced, live keys rejected until replica-deploy), no card forms built. Without a key: honest `501 stripe_not_configured`. Status is read from our DB, updated by webhook, never trusted from the client.
- **Stripe webhooks:** HMAC signature verified, event id stored, handlers idempotent (duplicate delivery = 200 duplicate:true). Handles payment_intent.succeeded/failed, checkout.session.expired, customer.subscription.updated/deleted, invoice.payment_failed.
- **Public gallery:** `GET /g/:slug` returns sessions+captures, 404 after expiry.

## Security checklist (from the skill)

- [x] secrets only in env vars, `.env*` in `.gitignore`, nothing in client bundles
- [x] input validated on the server on every route (email, lengths, enums, positive integer cents)
- [x] authorisation checked on every read and write, tested with a second user
- [x] rate limits on auth (signup/login/reset) and on anything that sends email/SMS (shares)
- [x] webhooks verify signatures
- [x] uploads: M1 has no direct uploads yet — capture URLs sync as metadata; presigned upload route lands with Supabase Storage (size/type limits specified in architecture.md)
- [x] no user data in URLs or logs (tokens hashed, passwords never logged; dev verify/reset tokens only in local outbox log + dev response, disabled in production mode)
- [x] dependencies audited — there are **zero npm dependencies** to audit
- [ ] privacy policy lists every processor (Stripe, Resend, Twilio, host) — written in replica-launch
- [ ] backups — host daily backups to enable at deploy (Supabase/Vercel) — replica-deploy

## Blocked on the user (one-time, ~15 min)

1. Create a **Supabase** project → put URL + keys in `.env.local` → I migrate `schema.sql` + RLS and swap the data layer.
2. Create a **Stripe** account (test mode) → `STRIPE_SECRET_KEY=sk_test_...` + webhook secret → cashless checkout goes live in test mode (test card 4242…).
3. Create a **Resend** account + verify a domain → real share emails send.
4. Twilio (only for the SMS add-on, M4) and an AI provider key (M3) — not needed yet.

Until then everything above runs locally with no keys. Next per pack: `/replica-test`.
