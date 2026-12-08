# Backend (PHP + MySQL) — production build for shared / cloud hosting

Same `/api/v1` contracts as `../backend/` (Node dev reference) and `../replica/architecture.md`.
Schema: `../replica/schema-mysql.sql` — MySQL 8.0.16+ / MariaDB 10.4+, 23 tables.

## Deploy on cPanel shared hosting (±15 minutes)

1. **cPanel > MySQL Databases**: create database + user, add user to database with ALL PRIVILEGES. Note the prefixed names (`myuser_boothclone`).
2. **phpMyAdmin > Import**: import `../replica/schema-mysql.sql` into that database.
3. **Upload**: put the contents of `public/` into `public_html/` (or a subdomain folder), and `private/` one level ABOVE public_html so config is never web-accessible.
4. **Config**: copy `private/config.example.php` → `private/config.php`, fill DB name/user/password, set a long random `cron_secret`, set `app_env` to `production`.
5. **PHP settings** (cPanel > MultiPHP INI Editor, or php.ini): `upload_max_filesize = 512M`, `post_max_size = 520M`, `max_execution_time = 300` — needed for video uploads; photos work with defaults.
6. **Cron** (cPanel > Cron Jobs, every minute): `php -q /home/YOURUSER/public_html/cron.php YOUR_CRON_SECRET`
7. **Test**: open `https://your-domain/api/v1/me` — expect `{"error":"unauthorized"}` (that means the API is alive). Then sign up from the dashboard.

## What runs where

- `public/api.php` — the whole API (auth, pairing, events, templates, sync, shares, payments, gallery, Stripe webhook).
- `public/cron.php` — job drainer (share emails via Resend if configured, else local mail log in `private/mail-outbox.log`, shares marked `sent_dev_outbox`, never claimed delivered).
- Booth (Windows) never connects to MySQL directly — it syncs via this API with its device token, offline-first as before.
- Payments: Stripe Checkout, **test mode only** (`sk_test_` enforced) until replica-deploy. Without a key: `501 stripe_not_configured`, honestly.

## Local development

No PHP/MySQL in this workspace's VM image, so the PHP build is syntax-checked when a PHP runtime is available; the Node backend (`../backend/`, `node run-tests.js`, 8/8 contract tests passing) is the executable reference for these same contracts. If you develop locally with PHP: set `db_dsn_override` to a SQLite DSN and create the tables from the MySQL schema equivalents, or run XAMPP/Laragon with MySQL and import the real schema (recommended — test on the real engine).
