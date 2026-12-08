# SB Photobooth — Windows booth app (.exe)

.NET 8 + WPF, offline-first (SQLite local), syncs to the cloud API
(`https://app.sbphotobooth.my.id/api/v1`) with a device token. Built in the
open: what is wired is wired, what is a milestone placeholder says so in the UI.

## Layout

- `src/SBPhotobooth.Core` — platform-neutral core: API client (canonical
  /api/v1 contracts), local SQLite store, sync service, camera abstraction
  (`ICameraProvider`) with a clearly-labelled simulated camera for development.
- `src/SBPhotobooth.Booth` — the WPF app: START shell (event switcher, sync
  pill, camera selector, settings taxonomy, PIN lock), guest start with mode
  circles, Capture (live view + 3-2-1 countdown), Review (per-photo retake),
  Share (print via the Windows print path, email via the API).
- `tests/SBPhotobooth.CoreSmoke` — console smoke test for the core
  (LocalDb, camera frames, live device-code request).

## Build

- From source (any OS can compile; the app runs on Windows 10/11):
  `dotnet build booth/SBPhotobooth.sln`
- The .exe: GitHub Actions workflow `.github/workflows/build-booth.yml`
  (windows-latest) publishes a self-contained single-file `SBPhotobooth.exe`
  as the `SBPhotobooth-win-x64` artifact. Or locally on Windows:
  `dotnet publish src/SBPhotobooth.Booth -c Release -r win-x64 --self-contained true -p:PublishSingleFile=true`

## Pairing (v1 flow)

Booth → Settings → Pair This Booth → *Get pairing code* → claim the code in
the operator dashboard (it returns the device ID + token once) → paste both
into the booth → Connect. Known gap: a no-typing poll flow needs one more API
endpoint (`GET auth/device-code status`) — tracked for M2.

## Honest status (Tahap 1 / M2 start, 2026-12-08)

Wired: START shell + taxonomy structure, pairing, sync (bundle down, sessions
up, idempotent), photo loop with the simulated camera, per-photo retake,
basic print, email share queueing, PIN lock (default 1234, stored in local DB).
Not yet: real webcam (DirectShow) and DSLR providers, template composition in
print, GIF/Boomerang/Video modes, settings screens behind the taxonomy
(each button reports its milestone), gallery QR on the share screen.
