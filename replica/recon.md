# Recon map: LumaBooth for Windows (Windows PC, formerly dslrBooth)

Scope: Core photo booth loop for Windows — operator sets up an event in web Dashboard / desktop app, guest runs a session (Photo / GIF / Boomerang / Video / 360), print layout is applied, guest prints and/or shares digitally. Plus Windows-only differentiators: Mirror Booth, Glam Booth, Cashless Payments, AI Portraits, Green Screen.
For: Photo booth operators / event businesses who want their own version to run / sell — proposed, needs user confirmation
Date: 2026-12-08

## Sources

| # | source | URL | notes |
| --- | --- | --- | --- |
| 1 | marketing / product page | https://dslrbooth.com/dslrBooth-Photo-Booth-Software | Core modes, cameras, print, sharing, 360, companions |
| 2 | comparison page (vendor) | https://dslrbooth.com/compare | Pricing checked 2026-09-04, templates, galleries, payments |
| 3 | vs Darkroom Booth | https://dslrbooth.com/compare/lumabooth-vs-darkroom-booth | Windows printing, dashboard, SMS/AI pricing |
| 4 | independent review | https://photoboothreviews.com/lumabooth-vs-dslrbooth | Rebrand Mar 24 2026 v8.0, Windows-only features list |
| 5 | independent review | https://www.itechguides.com/best/photo-booth-software/lumabooth/ | Fact sheet: offline, modes, sharing, $17/mo annual |
| 6 | competitor comparison | https://pictor.pro/pictor-vs-lumabooth/ | Verified pricing, AI cost, booth modes |

Pricing (public, checked from sources above): Windows $17/mo billed annually ($204/yr) or $49.99/mo monthly, includes 2 computers, every feature on every plan. SMS add-on $10/mo unlimited US/CA. AI portraits $0.10 each. Cashless: 5% per charge, 41 countries. Trial: unlimited time, watermarked.
Platform: Windows 10/11 PC / tablet. Cameras: Canon, Nikon, Sony (DSLR + mirrorless, tethered USB), GoPro, webcam.

## Core loop

Operator creates an event + template in Dashboard, guest taps Start on a Windows booth with a tethered camera, poses through countdown/live-view, reviews, signs/surveys if enabled, then prints and shares — all queueing offline and syncing to a cloud gallery later.

## Screens

| ID | screen | route / how to reach | purpose | key components | states seen |
| --- | --- | --- | --- | --- | --- |
| S01 | Dashboard - Event list | Web Dashboard, login | Manage all events/booths | Event cards, search, Create Event | empty, filled |
| S02 | Dashboard - Event editor | Dashboard > Event | Configure mode, branding, sharing, printing | Tabs, toggles, color/font pickers | filled, error |
| S03 | Template / Print Layout Editor | Dashboard / App > Templates | Design print layout | Canvas, photo placeholders, text/image layers, signature/survey slots | empty, filled |
| S04 | Screen Editor | App > Screen Editor | Design Welcome/Capture/Sharing screens | Canvas, button designer, theme, background video | filled |
| S05 | Template Library | Dashboard > Templates | Browse 820+ templates, star favorites | Grid, categories, search, star | filled, empty search |
| S06 | Camera Settings | App > Settings > Camera | Control tethered camera | Live view, ISO/aperture/shutter/focus controls, camera picker | connected, no camera, error |
| S07 | Welcome / Attract | Booth fullscreen, idle | Attract guests, start session | Start button, looping video, event branding | idle, payment required |
| S08 | Mode / Layout Picker | S07 > Start | Choose Photo/GIF/Video/360, layout | Mode cards, layout thumbnails | single-mode (skipped), multi |
| S09 | Survey / Disclaimer | Before capture if enabled | Lead capture, consent | Form fields, disclaimer text, accept/skip | required, optional |
| S10 | Payment | Before capture if pay-per-use | Cashless pay per print/download | QR code (Card/Apple Pay/Google Pay/PayPal/Amazon Pay), price | waiting, paid, failed, timeout |
| S11 | Capture / Live View | Session start | Pose & capture | Live view, countdown, virtual attendant prompts (Mirror), LED state | countdown, capturing, retake |
| S12 | 360 Capture | Mode=360 | Record 120/240fps spinning video | Live view, speed-ramp preview, overlay/soundtrack | recording, processing |
| S13 | Processing / Effects | After capture | Apply filter/LUT, green screen, AI portrait, glam | Progress, background picker, AI style grid (170+) | processing, failed |
| S14 | Review / Retake | After capture | Approve session | Photo strip preview, retake, continue | filled |
| S15 | Signature / Stickers / Props | Review step if enabled | Guest personalisation | Drawing canvas, sticker palette | empty, filled |
| S16 | Sharing | After review | Print + digital share | Print button, Email, SMS, QR, WhatsApp, Instagram, AirDrop buttons | online, offline queued |
| S17 | Print Queue | Operator menu | Manage printing | Queue list, reprint, printer status | printing, paper out, offline |
| S18 | Gallery (fotoShare Cloud) | Public link / QR on print | Guest views/downloads event media | Gallery grid, download, share | empty, filled, expired |
| S19 | Live Slideshow | Chromecast / 2nd display | Show sessions live at venue | Slideshow feed | idle, live |
| S20 | Settings - Printing | App > Settings | Printer, paper size (4x6, 2x6, custom, panorama) | Printer picker, copies, margins | connected, no printer |
| S21 | Settings - Sharing / Cloud Sync | App > Settings | Email/SMS/gallery/sync config | Toggles, accounts | synced, offline, error |
| S22 | Settings - API / Triggers / LED | App > Settings > Advanced | Webhooks, triggers, LED SP6xx | Webhook list (10 event types), LED per-step looks | filled |
| S23 | Booth Copilot (companion, mobile) | Mobile app, remote | Monitor/control booth remotely | Session monitor, Start, Print commands, analytics | online, booth offline |
| S24 | LumaShare Station (companion) | Separate device | Sharing station to keep queue moving | Gallery picker, share buttons | filled |
| S25 | Analytics / Event Report | Dashboard > Event > Analytics | Sessions, shares, leads export | Charts, CSV export of survey/leads | empty, filled |
| S26 | Roaming Capture | Operator handheld mode | Roaming photography at event | Capture, instant share/print queue | filled |

## Flows

```
F01 Classic photo booth session (core)
    S07 Welcome -> S08 Layout -> [S09 Survey] -> S11 Capture (xN photos) -> S14 Review -> S15 Signature -> S16 Print + Share -> S18 Gallery
    happy path clicks: ~4-6 taps for guest
    edge: camera disconnected, no paper, guest retakes, session timeout, offline

F02 GIF / Boomerang
    S07 -> S08 (GIF/Boomerang) -> S11 burst capture -> S13 processing -> S14 -> S16
    edge: processing fail, file too large for SMS/email

F03 Video / Video Guestbook
    S07 -> S08 (Video) -> S11 record (countdown, max length) -> S14 playback -> S16
    edge: mic missing, Sony tethered video (Windows-only advantage), storage full

F04 360 Booth
    S07 -> S08 (360) -> S12 record 120/240fps -> S13 speed ramp + overlay + soundtrack -> S14 -> S16 QR share
    edge: GoPro/phone connection loss, slow-mo rendering time

F05 Mirror Booth
    S07 (animated attendant video/audio prompts guide every step) -> S11 -> S15 signature on mirror -> S16
    edge: audio muted, touch calibration

F06 Glam Booth
    S07 -> S11 -> S13 glam filter (skin smoothing, B&W) -> S14 -> S16
    edge: smoothing level setting per event

F07 Green Screen / AI Background Removal
    S11 capture against green / any bg -> S13 background replace (chroma key or local AI, Nvidia GPU optional) -> S14 -> S16
    edge: bad lighting / uneven green, AI model fail

F08 AI Portraits
    S11 capture -> S13 pick style (170+ presets / custom prompt: Subject+Scene+Style+logo) -> pay/credit $0.10 -> S14 -> S16
    edge: generation timeout, inappropriate prompt, offline (needs cloud)

F09 Cashless pay-per-print/download
    S07 -> S10 show QR -> guest pays on phone -> S11 capture -> S16 print/download unlock
    edge: payment timeout/decline, guest abandons, refund

F10 Operator event setup (Dashboard -> Booth)
    S01 Create Event -> S02 configure -> S05 pick template / S03 edit -> S04 design screens -> publish -> Cloud Sync -> booth device loads event on S07
    edge: sync conflict Windows<->Windows only (Mac<->Windows settings sync not supported per reviews), template import Canva PDF layers / JPG-PNG overlay auto-detect placeholders

F11 Offline event
    Any capture flow offline -> S16 shares queued -> reconnect -> queued email/SMS sent, S18 gallery syncs, offline QR still works
    edge: long offline, queue full, duplicate send on reconnect

F12 Sharing station / Slideshow
    Session completes -> appears on S24 LumaShare + S19 Slideshow (Chromecast) -> guest shares from station, booth line keeps moving
```

## Components

| component | variants | states | used on |
| --- | --- | --- | --- |
| Start / CTA button | primary, custom image, per-share-button color/caption/position | default, disabled, loading | S07, S16 |
| Countdown timer | numeric, animated, attendant video | idle, counting, done | S11, S12 |
| Live view viewport | photo, video, 360, mirror fullscreen | live, frozen, no camera | S06, S11 |
| Template canvas | 4x6, 2x6 strip, custom, panorama | editing, locked layers | S03 |
| Photo placeholder | auto-detected from overlay | empty, filled | S03 |
| Form field (survey) | text, email, phone, choice, disclaimer checkbox | empty, error, required | S09 |
| QR code | share link, payment, offline gallery | waiting, scanned, expired | S10, S16 |
| Gallery grid | grid, slideshow | empty, filled | S18, S19, S24 |
| Print queue item | queued, printing, done, failed | — | S17 |
| Filter / AI style tile | filter, LUT, AI preset 170+ | selected, processing | S13 |
| Signature pad | drawing canvas | empty, filled, clear | S15, S03 |
| Toggle / settings row | on/off, slider (glam smoothing) | — | S02, S06, S20-22 |

## Inferred data model

```
User/Operator  id, email, subscription_status, devices_limit (2 included)
               evidence: S01 login, pricing pages  confidence: high
Event          id, owner_id, name, date, mode(s), branding (theme_color, font, logo, background), welcome_screen, sharing_screen, is_live
               evidence: S01, S02, S04  confidence: high
Template       id, event_id nullable, name, category, layout (paper_size, placeholders json, layers json), is_favorite, source (library|custom|canva_import)
               evidence: S03, S05  confidence: high
Session        id, event_id, device_id, mode (photo|gif|boomerang|video|360|mirror|glam|guestbook|roaming), status, started_at, completed_at, payment_id nullable
               evidence: F01-F09, S23 analytics  confidence: high
Capture/Media  id, session_id, type (photo|video|gif), file_url, thumbnail_url, filter_id, background_id, ai_style_id, sequence_index
               evidence: S11-S14, S18  confidence: high
PrintJob       id, session_id, printer_id, template_id, copies, status (queued|printing|done|failed), paper_size
               evidence: S17, S20  confidence: high
Share          id, session_id, channel (email|sms|qr|whatsapp|instagram|airdrop), recipient, status (queued|sent|failed), queued_offline bool
               evidence: S16, offline flow  confidence: high
SurveyResponse id, session_id, fields json, signature_image_url nullable, disclaimer_accepted bool
               evidence: S09, S15, printed on layout S03  confidence: high
Payment        id, session_id, amount_cents, currency, provider, status, type (per_print|per_download)
               evidence: S10, 5% fee / 41 countries  confidence: medium
Device/Booth   id, owner_id, name, platform=windows, camera_type, camera_settings json, printer_id, last_seen_at
               evidence: S06, S23 Copilot  confidence: high
Gallery        id, event_id, public_slug, branding, expires_at
               evidence: S18 fotoShare Cloud  confidence: high
Webhook/APIKey id, owner_id, event_type (10 types), target_url, secret
               evidence: S22  confidence: medium
```

Relationships: User 1-n Event, User 1-n Device; Event 1-n Session, Event 1-1 Gallery, Event n-1 Template; Session 1-n Capture, Session 1-n PrintJob, Session 1-n Share, Session 1-1 SurveyResponse, Session 1-1 Payment

## Feature matrix

See `features.csv`. Must: 24, should: 14, could: 8, skip: 4.

## Out of scope (cannot or should not be cloned)

- Their 820+ template artwork, AI portrait preset artwork/prompts, attendant animations, logos, copy — rebuild the editor + system, users bring / we create original templates. Skip as asset clone, must as feature.
- fotoShare Cloud network / their user base and galleries data.
- Canon/Nikon/Sony/GoPro proprietary SDK licences — use each vendor's official SDK/API with proper licensing, or webcam/DirectShow fallback first.
- Their SMS sending numbers/infrastructure and payment processing identity — integrate own provider (e.g. Stripe Payment Links / QR) instead.
- Licensed fonts/music in overlays/soundtracks — use open/licensed-by-user assets only.

## Size

Screens 26, flows 12, entities 11. Hard parts: tethered DSLR/mirrorless camera control on Windows (Canon/Nikon/Sony SDKs all differ, Sony video), dye-sub printer drivers + print queue, realtime live-view latency, 360 high-fps processing + speed ramps, green-screen/AI background removal, offline queue + sync conflict resolution, cashless payment unlock flow.
Size: L (a quarter for full parity). Core loop F01+F10+F11 alone is M (a few weeks): webcam-first, one printer path, email/QR share, template editor v1.
