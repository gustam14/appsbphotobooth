# Build log — LumaBooth clone

Stack note (honest, per replica-build rules): M1 is built as a **runnable web prototype** (`app/index.html`, single file, fake data layer in localStorage with the same function signatures as the API in architecture.md) to prove the vertical slice end-to-end in a browser. The production shells from architecture.md — Next.js dashboard + .NET/WPF booth — take over from M2 / replica-backend, swapping the data layer only, no screen logic changes. Tokens: all colours/sizes via CSS variables from replica/design/tokens.css. No original code, assets, or copy used.

| ID | screen | date | status | notes / what was harder |
| --- | --- | --- | --- | --- |
| Shell | Nav (Dashboard/Booth/Gallery/Print Queue), tokens wired, primitives (Button, Guest CTA 88px, QR Block, Banner patterns from components.md), seed event | 2026-12-08 | done | — |
| S01 | Dashboard — event list | 2026-12-08 | partial | List + Load on booth done. Search, analytics cards = M4/S25. |
| S02 | Dashboard — event editor (create) | 2026-12-08 | partial | Name/date/theme colour/photos-per-session/paper done. Full tabbed editor (sharing/printing/survey) = M2. |
| S03 | Template / Print Layout | 2026-12-08 | partial (v1 compose engine) | Canvas compose at print size (4x6 1200x1800, strip 600x1800, 300 DPI logic), theme band, event name/date. Drag/drop layer editor = M2. Harder: async image loading order — compose must wait for all photos before final render. |
| S07 | Welcome / Attract | 2026-12-08 | partial | Event branding + 88px Start, no-event state done. Looping attract video = M2. |
| Pairing | Booth device pairing | 2026-12-08 | partial (simulated) | 6-digit code flow matches architecture device-code API; real device tokens in replica-backend. |
| S11 | Capture / Live View | 2026-12-08 | partial | Webcam (getUserMedia) live view, 3-2-1 countdown (160px token), multi-photo sequence, no-camera fallback = upload photos + clear message. Tethered DSLR providers = M2 (riskiest part, as flagged). |
| S14 | Review / Retake | 2026-12-08 | done (M1 scope) | Thumbnails + composed print preview + Retake / Looks good. Per-photo retake = M2. |
| S16 | Sharing | 2026-12-08 | partial | Print, QR-to-gallery, Email (queued in outbox). SMS/WhatsApp = backend/M4. |
| S17 | Print Queue | 2026-12-08 | partial | Queue, status, explicit reprint (new job, per architecture rule). Real spooler status = native booth. |
| S18 | Gallery | 2026-12-08 | partial | Local gallery grid + download + QR target. Public slug gallery = replica-backend. |
| S20 | Settings — Printing | 2026-12-08 | partial | Paper size chosen in event editor; printer settings screen = native booth M2. |
| — | Offline outbox | 2026-12-08 | done (M1 scope) | localStorage-first writes, outbox list, Sync now marks sent. Real idempotent cloud sync = replica-backend. |

Verification: inline JS passed `node --check`. Browser run-through (camera permission, print dialog) needs the user on their own device — the prototype is delivered as a file they can open.
Screenshots for replica-diff: not yet captured (no reference screenshots of the original were taken in recon — public sources only). Clone screens to be captured when the user runs it.

Next: `/replica-backend` (real data layer: Supabase, Resend, Stripe, device tokens) — or M2 screens first if the user prefers hardware (camera providers).
