# Architecture: LumaBooth Clone for Windows (working name: TBD in replica-brand)
A rebuild of LumaBooth for Windows' features — full parity, all modes (L size)

Scope confirmed by user 2026-12-08: **full parity, semua mode**, not core-loop only.
Reads: `replica/recon.md` (26 screens, 12 flows, 11 entities), `replica/features.csv` (must 24, should 14, could 8, skip 4)

## Critical architecture decision

This is NOT a web-only app. The original is a Windows desktop app because it must:
talk to tethered Canon/Nikon/Sony/GoPro cameras over USB, drive dye-sub printers via the Windows spooler, keep working fully offline at venues, and process 120/240fps video + AI locally (Nvidia GPU).

So the system is **3 parts, 1 database in the cloud + 1 local mirror**:

1. **Booth app (Windows 10/11, desktop)** — runs the event, offline-first
2. **Dashboard + Gallery (web)** — operator setup, cloud galleries, analytics
3. **Companion (mobile web / PWA first, native later)** — Booth Copilot + Sharing Station

No microservices. One cloud database. Booth syncs to it when online.

> **DECISION CHANGE 2026-12-08 (user): database = MySQL, hosting = cloud / shared hosting.**
> This supersedes the Supabase/Postgres + Next.js + Vercel choices below wherever they conflict:
> - **Cloud DB: MySQL 8 / MariaDB 10.4+** — production schema is now `replica/schema-mysql.sql` (23 tables). `schema.sql` (Postgres) is kept as history only, do not deploy it.
> - **Cloud API: PHP 8.2+ (PDO, no framework)** in `backend-php/` — runs on any cPanel-style shared hosting (Apache/LiteSpeed + phpMyAdmin), no Node server, no build step, upload-and-run.
> - **Dashboard: static HTML/JS** (the M1 prototype pattern) hosted as plain files, calling the PHP API — Next.js cannot run on most shared hosting, so it is dropped. Tokens/CSS unchanged.
> - **Auth is ours now** (operators table + password_hash + login_sessions) — there is no Supabase Auth on shared hosting. **No RLS**: authorisation is the single `canAccess()` / owner_id filter in the PHP API, tested with a second user (same rule as before, different enforcement point).
> - **Jobs: cPanel cron every 1 minute** hitting `cron.php` drains the `jobs` table — replaces Inngest and the Node worker. Dead-letter after 3 attempts, same as before.
> - **Realtime becomes polling**: Copilot / Slideshow / Sharing Station poll the API every 5s — shared hosting has no WebSocket/long-running processes. LAN mode in the booth (M4) is unaffected.
> - **File storage: hosting disk** (`uploads/` outside the web-served API folder, gallery web copies public) — watch disk/inode quotas: 360 video originals stay on the booth PC, only web copies upload by default. Optional upgrade path: S3-compatible object storage if quotas bite.
> - **Unchanged:** Windows booth (.NET/WPF + SQLite local, offline-first), all API contracts (/api/v1, same signatures — the Node backend in `backend/` remains the local dev reference), Stripe test-mode rules, Resend for email, all hard DB constraints (now as MySQL unique keys; the one-partial-index rule is emulated with a generated column in ai_jobs).
> - **Honest limits of shared hosting to plan around:** no WebSockets, cron minimum interval often 1 min (share emails can lag up to ~1 min), PHP upload/execution limits must be raised for video (upload_max_filesize / max_execution_time in php.ini), and cheap shared plans throttle CPU — fine for dashboard/gallery/API at event scale, NOT a media-processing server: all heavy processing stays in the booth app, by design.

## Stack

| layer | choice | why |
| --- | --- | --- |
| booth app | **.NET 8 + WPF (C#), MVVM** | Best native access on Windows: Canon EDSDK, Nikon SDK, Sony Camera Remote SDK are .NET/Win32 first; DirectShow/Media Foundation for webcam/GoPro; Windows print spooler; ONNX Runtime + CUDA for local AI. WinUI 3 is newer but WPF is boring, stable, touchscreen-proven — mirror booths are WPF's home turf. Swap: Avalonia if cross-platform desktop is later required. |
| booth local DB | **SQLite (EF Core)** | Offline-first: every session/print/share is written locally first, sync is a queue, never a blocker. |
| booth media processing | **FFmpeg (bundled), ImageMagick / SkiaSharp, ONNX Runtime** | GIF/boomerang/360 speed-ramp/slow-mo, LUTs, glam smoothing, chroma key, AI background removal locally. FFmpeg is the industry boring choice. |
| web dashboard | **Next.js (App Router) + TypeScript** | Default from replica-architect: managed, fast to build S01-S05, S25. |
| styling | **Tailwind + tokens from replica-design** | Same token file drives Dashboard (CSS) and Booth (generated WPF ResourceDictionary in replica-design). |
| cloud database | **Postgres on Supabase** (Neon acceptable) | One DB, RLS, Auth + Storage in one place, cheap at zero users. |
| ORM | **Drizzle (web) + EF Core (booth, SQLite + Postgres sync DTOs only)** | Booth never talks SQL directly to cloud — it syncs via API, so no shared ORM needed. |
| auth | **Supabase Auth** | Operator login for Dashboard + booth device pairing (device code flow, booth has no keyboard-friendly login at a venue). Guests have NO account. |
| cloud file storage | **Supabase Storage / Cloudflare R2** | Session media, templates, gallery assets. Booth keeps local originals; cloud gets web-sized copies + originals on WiFi. |
| payments — subscriptions | **Stripe Billing** | Operator subscription, parity pricing model: flat plan, 2 devices included. |
| payments — guest cashless | **Stripe Payment Links + QR (hosted checkout)** | Pay-per-print/download without card-reader hardware, exactly like original's QR flow. Supports card, Apple Pay, Google Pay, PayPal via Stripe. 1 PaymentIntent per session, webhook unlocks booth. |
| email | **Resend** | Share-by-email, gallery links, subscription mail. Templates owned by us. |
| SMS | **Twilio (operator's own subaccount / our pooled numbers)** | Original bundles SMS as add-on; clone sells same add-on, sends via Twilio, queued offline in booth, sent from cloud when synced — never from booth directly. |
| jobs / queues | **Inngest (cloud) + local SQLite outbox (booth)** | Cloud: share delivery, AI portrait calls, gallery expiry, sync processing. Booth: print queue + sync outbox survive crashes/restarts. |
| AI portraits (cloud styles) | **Replicate / fal.ai API (operator key or our pooled, billed per use)** | 170+ original presets are NOT cloned; we ship a prompt system (Subject+Scene+Style) + our own preset pack. Local background removal is ONNX, cloud is only for generative portraits. |
| realtime | **Supabase Realtime / WebSocket from booth agent** | Copilot (S23), Slideshow (S19), Sharing Station (S24): booth pushes session-complete events. Polling fallback every 5s offline-LAN mode. |
| hosting | **Vercel (web) + Supabase (data) + signed Windows installer (MSIX + auto-update via Velopack)** | Booth updates must work like original: download, install over old, keep events. |
| printer | **Windows Print Spooler API + vendor drivers (DNP, HiTi, Mitsubishi, Canon SELPHY etc.)** | No custom driver writing. We render the layout to a print-ready image/PDF at exact paper DPI and hand it to the spooler. |
| camera abstraction | **ICameraProvider interface: CanonEdsdkProvider, NikonProvider, SonyProvider, GoProProvider, WebcamDirectShowProvider** | Each SDK isolated in its own process/worker so a Canon SDK crash cannot kill the booth mid-event. This is the #1 risk control in the whole design. |

## Schema

Tables: **18 cloud tables** (Postgres) mirrored in part locally (SQLite: events, templates, sessions, captures, print_jobs, shares, survey_responses, payments, sync_outbox).
Access rules: **Postgres RLS on Supabase** — operator can only see rows where `owner_id = auth.uid()`; galleries are public-read by unguessable `public_slug` only, with expiry; booth devices authenticate with a device token scoped to one `owner_id` and can only write sessions for events they are assigned to.
Full SQL: `replica/schema.sql`

Key entities (from recon, hardened):
`operators (profile)`, `subscriptions`, `devices`, `events`, `event_modes`, `templates`, `template_favorites`, `screen_designs`, `sessions`, `captures`, `print_jobs`, `shares`, `survey_responses`, `payments`, `galleries`, `ai_jobs`, `webhooks + webhook_deliveries`, `sync_events`

### Hard constraints (database problems, not UI problems)
- **No double-unlock from one payment:** `payments.stripe_payment_intent_id unique`, and `sessions.payment_id` can only transition `awaiting_payment -> paid` once (check + partial unique index in schema.sql).
- **No duplicate share sends after offline reconnect:** `shares.idempotency_key unique` (booth-generated UUID per share intent) — cloud job dedupes on it. Webhooks arrive twice, shares must not.
- **No duplicate print of the same job on spooler retry:** `print_jobs.client_job_id unique` per device; reprint is an explicit new job with `reprint_of_id`.
- **Gallery slug collision:** `galleries.public_slug unique`, generated 12-char base62.
- **Device limit (2 included):** enforced in API when registering a device — count active devices per subscription, not a UI hide.
- **Session sequence per event:** `unique(event_id, device_id, local_sequence)` so offline booths syncing later never collide / reorder analytics.
- **AI spend control:** `ai_jobs` row created *before* calling the provider, with `cost_cents_estimated`; a session cannot create a second pending AI job for the same capture+style.

## API

Base: Dashboard/Booth both call the same Next.js API (`/api/v1/...`) with either operator JWT or device token. Guest gallery is public, slug-scoped.

| method path | does | who | input | output | flow |
| --- | --- | --- | --- | --- | --- |
| POST /api/v1/auth/device-code | Start booth pairing | booth (anon) | device fingerprint, name | pairing code + poll token | F10 |
| POST /api/v1/devices | Register/claim device (enforces 2-device limit) | operator | pairing code | device token, device row | F10 |
| GET /api/v1/events | List events | operator | query, status | event cards | F10 / S01 |
| POST /api/v1/events | Create event | operator | name, date, modes[] | event | F10 |
| PATCH /api/v1/events/:id | Configure event, branding, sharing, printing | operator | event editor payload | event | F10 / S02 |
| POST /api/v1/events/:id/publish | Publish + make sync bundle | operator | — | sync version | F10 |
| GET /api/v1/devices/:id/sync-bundle | Download event+templates+screens assigned to booth | device | since_version | bundle (JSON + asset URLs) | F10, F11 |
| GET /api/v1/templates | Library search/browse | operator | category, q | template list | F10 / S05 |
| POST /api/v1/templates | Create template (editor save) | operator | layout JSON, paper size | template | F10 / S03 |
| POST /api/v1/templates/import-canva | Import Canva PDF, split layers | operator | PDF file | template with layers | F10 (could) |
| POST /api/v1/templates/detect-placeholders | Auto-detect photo placeholders from JPG/PNG overlay | operator | image | placeholders[] | F10 (could) |
| PUT /api/v1/events/:id/screen-design | Save Welcome/Capture/Sharing screen design | operator | screen design JSON | design | F10 / S04 |
| POST /api/v1/sessions/sync | Booth pushes completed/updated sessions in batch (idempotent) | device | sessions[], captures[], survey, local_sequence | accepted ids, conflicts | F01-F08, F11 |
| POST /api/v1/sessions/:id/captures/presign | Get upload URLs for media | device/operator | capture metadata | presigned URLs | F01-F04 |
| POST /api/v1/shares | Queue a share (email/SMS/WhatsApp link) | device (queued) / operator | session, channel, recipient, idempotency_key | share row (queued) | F01, F11 / S16 |
| POST /api/v1/print-jobs/sync | Sync print job status from booth | device | print job updates | ok | F01 / S17 |
| POST /api/v1/payments/session-checkout | Create guest pay-per-print/download checkout (QR) | device | session draft, type, amount | checkout URL + QR payload, payment_id | F09 / S10 |
| GET /api/v1/payments/:id/status | Booth polls payment while guest pays on phone | device | — | status: waiting/paid/failed/expired | F09 |
| POST /api/v1/ai-jobs | Request AI portrait / cloud effect | device/operator | capture, style_id or custom prompt | ai_job (pending), cost estimate | F08 / S13 |
| GET /api/v1/ai-jobs/:id | Poll AI result | device | — | status, result media | F08 |
| GET /g/:slug | Public gallery page | guest (public) | slug | gallery media (web copies) | F01 / S18 |
| GET /api/v1/galleries/:eventId | Gallery management | operator | — | gallery + slug, expiry | S18 |
| GET /api/v1/events/:id/analytics | Sessions, shares, prints, revenue, leads | operator | range | charts data + leads CSV URL | S25 |
| GET /api/v1/events/:id/leads.csv | Export survey/lead capture | operator | — | CSV file | S25 |
| POST /api/v1/copilot/command | Remote start session / reprint / pause booth | operator (mobile) | device_id, command | command id | S23 |
| GET /api/v1/devices/:id/copilot-feed | Booth polls / subscribes to Copilot commands + sends heartbeat | device | — | commands[] | S23 |
| GET /api/v1/events/:id/live-feed | Slideshow + Sharing Station feed (new sessions) | device/display (LAN or cloud token) | since cursor | sessions[] | F12 / S19, S24 |
| POST /api/v1/webhooks | Register outgoing webhook (10 event types) | operator | event_type, target_url | webhook + secret | S22 |
| POST /api/v1/devices/:id/led-looks | Save LED per-step looks (SP6xx) — executed locally by booth over Bluetooth | operator | step->look map | ok | S22 |

Webhooks in: `Stripe: payment_intent.succeeded / .payment_failed / checkout.session.expired` (unlock/expire F09, idempotent), `Stripe Billing: subscription.*` (operator plan), `AI provider callback` (ai_job complete), `Twilio status callback` (share delivered/failed), `Resend webhook` (email delivered/bounced).
Webhooks out (10 types, parity with S22): `session.started, session.completed, capture.created, print.queued, print.completed, share.queued, share.sent, payment.paid, gallery.viewed, device.offline` — signed HMAC, retried 3x with backoff, logged in `webhook_deliveries`.
Jobs: `share-dispatch (on shares insert, cloud)`, `ai-portrait-poll (every 30s for pending)`, `gallery-expire (daily)`, `sync-bundle-rebuild (on publish)`, `print-queue (booth local, continuous)`, `offline-sync-push (booth local, every 60s when online + on reconnect)`, `media-thumbnail/web-copy (on capture upload)`, `subscription-device-limit-recheck (daily)`.

Only official public APIs with our/operator's own keys. Never LumaBooth's private endpoints, never their SMS numbers, gallery domains, or template/AI asset servers.

## The parts that bite

- **Offline is the normal case, not an edge case:** venues have bad WiFi. Every guest flow (F01-F07) must complete with zero network. Only F08 (cloud AI) and F09 (cashless) inherently need internet — both must degrade clearly: AI offers local effects instead, payment offers "operator will unlock" / pay later, never a dead screen.
- **Camera SDKs (riskiest):** Canon/Nikon/Sony SDKs differ in live-view, video (Sony tethered video is a headline feature), and crash behaviour. Isolation per provider + a webcam-only fallback that always works is mandatory. Hardware test rig needed early (M2).
- **Time zones / event date:** events store `timezone` (IANA) + all times `timestamptz` UTC. Booth clock skew at venues is real — session ordering uses `local_sequence`, not wall clock alone.
- **Idempotency everywhere sync touches:** sessions, shares, payments, webhook deliveries all carry client-generated UUID keys (see constraints).
- **Race: slot/payment vs session start** — guest pays, walks away, session times out: payment stays linked, booth shows "tap to start your paid session" for 10 min, then auto-refundable flag in analytics.
- **Race: print queue vs reprint vs paper-out** — spooler status is advisory; print_jobs have explicit operator confirm on paper-out, never silent duplicate prints.
- **File sizes:** 360 video at 240fps and RAW+JPEG from DSLRs are huge. Booth stores originals locally, uploads web copies first (gallery works fast), originals trickle. Storage-full is a monitored S1 risk: booth warns at 85% disk.
- **Video processing latency:** 360 speed-ramp + overlay must render while guest waits — target <45s, progress screen S13, fall back to unprocessed + QR "processing, download later" via gallery.
- **Realtime vs LAN:** Slideshow/Sharing Station at a venue should work on local network even if cloud drops — booth hosts a tiny local HTTP/WS server for S19/S24, cloud feed is the backup.
- **Email/SMS deliverability:** shares sent from cloud with our verified domains/numbers, SPF/DKIM, Twilio status callbacks update `shares.status`; bounced shares surface in analytics, not silently.
- **Multi-tenancy / privacy:** guests' photos are other people's personal data. RLS + signed gallery URLs, gallery expiry default 90 days, GDPR/privacy deletion: operator can purge an event (cloud + command to booth to purge local) in Dashboard.
- **Licensing:** camera SDK licences, FFmpeg build flags (no non-free codecs in distributed build without licence review), Google Fonts (open), music/soundtracks are user-supplied only.
- **Windows specifics:** kiosk/fullscreen lock-down, disable Windows Update reboots during events (guidance + in-app check), touchscreen + multi-monitor per-display scaling (S20/could), Bluetooth LE for LED SP6xx controllers.

## Build order

Full parity = L. Ordered so every milestone is a usable booth, not a pile of features.

1. **M1 — Vertical slice (proves everything risky once):** Operator signup (Supabase Auth) -> create event (S01/S02, web) -> booth pairs (device code) -> sync bundle -> Welcome (S07) -> Photo capture with **webcam only** (S11) -> template applied (S03 v1: fixed placeholders + text) -> Review (S14) -> Print via spooler (S17/S20) -> Email + QR share (S16) -> Gallery (S18). Tables: operators, devices, events, templates, sessions, captures, print_jobs, shares, galleries. Screens: S01-S03(v1), S07, S11, S14, S16-S18, S20.
2. **M2 — Real cameras + core modes (must-haves):** Canon provider, then Nikon, then Sony (photo+video), GoPro, manual camera control (S06), GIF, Boomerang, Video, Video Guestbook, filters/LUTs, overlays, signature (S15), survey/disclaimer (S09), offline queue + sync hardening (F11), Screen Editor full (S04), Template Library + editor full (S05/S03). 
3. **M3 — Windows differentiators (should-haves):** 360 booth (S12, speed ramps, overlays, soundtrack), Mirror Booth + original virtual attendant assets, Glam Booth, Green Screen + local AI background removal (ONNX/GPU), AI Portraits (prompt system + our preset pack, per-use billing), Cashless Payments (F09/S10), Roaming mode (S26).
4. **M4 — Ecosystem (should/could):** Booth Copilot (S23), LumaShare-style Sharing Station + Live Slideshow incl. LAN mode (S24/S19), Analytics + lead export (S25), WhatsApp sharing, stickers/props full, Canva import + placeholder detection, touchless guest phone control, LED SP6xx (S22), API + outgoing webhooks (S22), multi-monitor scaling, panorama print sizes.
5. **M5 — Fixes from replica-entrepreneur:** run `/replica-entrepreneur` after M2 (reviews of the original are already collectable now) and slot its fix plan here + into launch positioning — e.g. complaints found in recon research to verify: price jumps, sync limits, support. Do NOT copy their positioning; build ours in replica-brand/launch.

Next step per pack: `/replica-design` — design system + tokens that must drive BOTH the Next.js dashboard and the WPF booth (that's the unusual part of this clone).
