# Deploy — LumaBooth clone

## Preflight (run 2026-12-08, replica-deploy Step 1)

| check | result |
| --- | --- |
| Parity (replica-diff/parity.py) | **24.6 / 100 — FAIL for launch.** Must-haves 3 of 26 done, 23 not done. "Not shippable yet" per the tool. |
| Backend contract tests (Node reference) | PASS 8/8 (auth, isolation, device limit, idempotency, payments-off honesty, deletion) |
| replica-test (Playwright / full QA) | **NOT RUN** — that step comes before deploy in the pack order |
| Brand sweep (replica-brand/sweep.py) | **CANNOT RUN** — replica-brand has not run: no brand.json, no name, accent is still the neutral placeholder. Rule: not until rebranded, no exceptions for PUBLIC launch. |
| Launch listing lint | N/A yet (no listing; also not a store app at this stage) |
| Legal pages (privacy/terms, processors listed) | **NOT LIVE** |
| Account deletion | Works (tested in backend contract tests) |
| Open S1/S2 bugs | Unknown — replica-test has not run |

**Verdict: PUBLIC LAUNCH = BLOCKED by preflight (parity, brand, test, legal).**

## What the user approved instead (2026-12-08)

**STAGING deploy to their shared hosting** — purpose: live-test the PHP + MySQL backend for the first time (it could not be executed in the dev VM: no PHP/MySQL runtime). Not a launch: no public promotion, ideally a staging subdomain, Stripe stays test mode, no live keys.

Package: `lumabooth-staging.zip` (deploy-staging/) — public_html/ (api.php, cron.php, health.php, index.html, .htaccess), private/config.example.php, database/schema-mysql.sql (23 tables), DEPLOY-CHECKLIST.md with cPanel steps.
Acceptance for staging: health.php shows db=connected, tables=23, schema_ok=true; /api/v1/me returns {"error":"unauthorized"}.

## Blocked on user (account steps only they can do — per skill rules)

- Hosting provider + domain/subdomain for staging
- Create MySQL DB + user in cPanel, import schema, upload package, fill private/config.php, set 1-min cron
- OR give Muse a way in that does NOT involve passwords in chat (they upload via cPanel File Manager themselves — recommended)

## After staging is live

Run the API contract tests against the live URL, fix PHP/MySQL issues found, then return to pack order: replica-test → replica-diff → replica-entrepreneur → replica-brand → replica-launch → final replica-deploy (public, with live Stripe keys, legal pages, brand sweep clean).
