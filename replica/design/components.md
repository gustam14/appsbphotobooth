# Components: LumaBooth clone (full parity)

System: tokens.json / tokens.css (Dashboard, Next.js) + Tokens.xaml (Booth, WPF). Icons: Lucide (MIT).
Two surfaces rule everything below: **Dashboard** = mouse/keyboard, dense, min target 40px. **Booth** = touch kiosk, min target 64px / primary 88px, guest text min 20px, no hover-dependent anything, every action also works with a big visible label (not icon-only).
Event theme layer: Welcome/Sharing/CTA/print may use `--event-accent`; system status (camera, printer, payment, errors) NEVER uses event colours.

## Button — Dashboard
  variants  primary, secondary, ghost, danger
  sizes     sm 32px, md 40px, lg 48px
  states    default, hover, active, focus-visible (2px ring, accent), disabled, loading (label kept, spinner left)
  tokens    bg accent / text on-accent (primary), radius md, type sm/600
  a11y      real <button>, focus visible, aria-busy when loading
  used on   S01, S02, S03, S05, S25

## Guest CTA Button — Booth
  variants  primary (event-accent allowed), secondary (surface-raised), danger, custom-image (operator-supplied in Screen Editor, S04)
  sizes     primary 88px tall, min-width 280px; secondary 64px
  states    default, pressed, disabled (with reason text under it, e.g. "Printer is loading paper"), loading, payment-locked
  tokens    booth type lg/600, radius lg, booth-accent or event-accent + auto on-accent
  a11y      touch only surface, but full keyboard/switch access in operator test mode; label always text, never icon-only
  used on   S07 Start, S08, S14 Retake/Continue, S16 Print/Share

## Countdown
  variants  numeric (3-2-1), attendant (Mirror: original video/audio prompt + numeric fallback), silent (venue mute)
  states    idle, counting, flash/capture, paused (camera error — shows operator message, not a guest dead end)
  tokens    booth countdown 160/800, booth-text on live-view scrim
  a11y      audio cue optional per event, visual is primary, never audio-only instruction
  used on   S11, S12

## Live View Viewport
  variants  photo (4:3 / 3:2 per camera), video, 360 (wide), mirror fullscreen portrait
  states    live, frozen (last frame on capture), no-camera (illustration + "Ask the host" + operator PIN entry), processing
  tokens    booth-bg frame, radius lg on dashboard preview / full-bleed on booth
  a11y      status announced to operator panel only, guests see pose guides (face oval / position marks)
  used on   S06, S11, S12, S26

## Template Canvas (editor)
  variants  4x6, 2x6 strip, square, custom mm, panorama
  sizes     renders/edits at 300 DPI equivalent, zoom 25-200%
  states    empty, editing (selected layer: move/scale/rotate handles), locked layer, placeholder-detected (from overlay import), print-bleed warning
  tokens    dashboard tokens, canvas checker = surface, bleed line = danger dashed
  a11y      every layer also editable in a keyboard-navigable layer list (canvas alone is not accessible)
  used on   S03; layers: PhotoPlaceholder, TextLayer, ImageLayer, SignatureSlot, SurveySlot, QRSlot (gallery link)

## Photo Placeholder
  variants  single, multi-photo sequence (numbered), 360/video still
  states    empty (sequence number + icon), filled (in build preview), aspect-mismatch warning
  tokens    border-input dashed in editor, radius sm
  used on   S03, generated in S14 print preview

## Form Field + Survey Form
  variants  dashboard: text, select, toggle, slider, color, font-picker / booth: text, email, phone (big keypads), choice chips, disclaimer scroll+accept
  states    default, focus, error (text + icon, not colour alone), disabled, required-marked
  tokens    border-input, radius md, dashboard type base / booth type base with 64px inputs
  a11y      label always visible (no placeholder-as-label), errors linked via aria-describedby / WPF automation name, disclaimer must be scrollable to enable Accept
  used on   S02, S06, S09, S20-S22

## QR Code Block
  variants  gallery-share, payment (Stripe hosted), offline-gallery (encodes local/LAN gallery id, syncs later), guest-phone-control pairing
  states    waiting (pulsing is NOT used — static + progress text), scanned/paid, expired (regenerate button 64px), offline
  tokens    white quiet-zone card on booth-surface-raised, booth type sm caption min 20px
  a11y      always paired with a short URL / instruction line, never QR-only
  used on   S10, S16, touchless control (could)

## Gallery Grid + Gallery Card
  variants  web gallery, sharing-station grid, slideshow (full-bleed, crossfade slow motion token)
  states    empty (event branding + "Photos will appear here"), loading skeleton, filled, expired gallery (host contact, no dead end)
  tokens    dashboard/booth tokens by surface, radius lg, shadow card/pop
  a11y      alt text = "Photo from [event name], [time]", download is a real link/button
  used on   S18, S19, S24

## Print Queue Item + Printer Status Pill
  variants  queue item: queued, printing (progress from spooler where available), done, failed, paper-out
  states    pill: ready (success), busy, paper-out / offline (danger, dashboard + booth operator panel), unknown
  tokens    dashboard type sm, pill radius, status colours are system only
  a11y      reprint is explicit button per item; paper-out requires operator confirm before resume (architecture rule)
  used on   S17, S20, S23 Copilot

## Filter / Effect / AI Style Tile
  variants  filter, LUT, glam (with smoothing slider), green-screen background, AI style (our own preset pack), custom-prompt entry
  states    default, selected (2px accent ring + label), processing (progress %, cancel where provider allows), failed (retry), paid (AI: cost shown BEFORE selection confirm, e.g. per-use price)
  tokens    booth: tile min 120px, type sm min 20px; dashboard: tile 96px
  a11y      effect names in text, never preview-image only
  used on   S13

## Signature Pad
  variants  booth signing (finger/stylus), template signature slot (display only)
  states    empty ("Sign here" + line), drawing, filled, clear (64px button, confirm if print already queued)
  tokens    surface-raised canvas, booth-text stroke 4px, radius lg
  a11y      "Skip signing" is always available unless operator marks it required in S02
  used on   S15, printed via S03 slot

## Sticker / Prop Palette
  variants  sticker, digital prop (anchored to face where detection available, else free-drag)
  states    palette open/closed, placed, selected (delete/rotate), 
  tokens    booth tiles 72px
  used on   S15

## Toggle / Settings Row, Slider, Segmented Mode Picker
  variants  toggle (dashboard 40px hit area, booth operator panel 64px), slider (glam smoothing, countdown length, copies), segmented (booth modes, paper size)
  states    on/off, disabled-with-reason, focus-visible
  a11y      toggle has text label + state word (On/Off), slider value shown numerically
  used on   S02, S04, S06, S08, S20-S22

## Status Banner / Toast
  variants  dashboard toast (success/error/info, auto-dismiss except errors), booth full-width banner (camera disconnected, disk 85%, offline — persistent until resolved, operator-dismiss only)
  states    info, success, warning, danger
  tokens    system colours only, booth type base min
  a11y      role=status / role=alert on web; booth banner also triggers LED step colour if LED configured (S22)
  used on   all

## Modal / Sheet
  variants  dashboard modal (confirm delete, publish event), booth bottom sheet (share channel detail, payment), operator PIN pad (booth settings exit — numeric, 64px keys, lockout after 5 fails)
  states    open, loading, error-in-modal
  a11y      focus trapped, Esc/close returns focus, PIN never shown in plain text
  used on   S01-S02, S10, S16, booth operator menu (S06/S17/S20 entry)

## Data Table / Analytics Card (Dashboard only)
  variants  sessions table, leads table, metric cards, simple bar chart (shares by channel, sessions by hour)
  states    empty, loading, filled, export-ready
  tokens    dashboard type sm/base, surface cards, radius lg
  a11y      charts always have a data-table alternative / text summary
  used on   S25, S01 event cards

## Primitives to build first (Step 4 of the skill)
Dashboard (/design route, Storybook): Button, Form Field, Toggle, Modal, Toast, Table, Template Canvas shell.
Booth (WPF sample host, one window per component): Guest CTA, Countdown, Live View frame, QR Block, Signature Pad, Tile, Banner, PIN Pad.
Screenshot both primitive pages = design-system check before /replica-build builds any screen.
