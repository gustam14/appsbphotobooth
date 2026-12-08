-- LumaBooth clone (Windows, full parity) — cloud schema, Postgres / Supabase
-- Local booth mirror (SQLite via EF Core) reuses: events, templates, screen_designs,
-- sessions, captures, print_jobs, shares, survey_responses, payments + sync_outbox.
-- Rules: uuid pk, created_at/updated_at, owner_id on owned rows, FK on delete decided,
-- indexes on FKs + filtered/sorted columns, timestamptz UTC, money = integer cents + currency.
-- Access: RLS — operator sees only owner_id = auth.uid(); device tokens scoped to owner_id;
-- galleries public-read by public_slug only (enforced in API + RLS policy).

create extension if not exists pgcrypto;

-- operators / auth profile -------------------------------------------------
create table operators (
  id uuid primary key references auth.users(id) on delete cascade,
  email text not null unique,
  display_name text,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);

create table subscriptions (
  id uuid primary key default gen_random_uuid(),
  owner_id uuid not null references operators(id) on delete cascade,
  stripe_customer_id text unique,
  stripe_subscription_id text unique,
  status text not null default 'trialing' check (status in ('trialing','active','past_due','cancelled','expired')),
  plan_devices_included int not null default 2,
  sms_addon boolean not null default false,
  current_period_end timestamptz,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on subscriptions (owner_id);

create table devices (
  id uuid primary key default gen_random_uuid(),
  owner_id uuid not null references operators(id) on delete cascade,
  name text not null,
  platform text not null default 'windows' check (platform in ('windows')),
  device_token_hash text not null unique,
  camera_type text check (camera_type in ('canon','nikon','sony','gopro','webcam',null)),
  camera_settings jsonb not null default '{}',
  printer_name text,
  app_version text,
  last_seen_at timestamptz,
  is_active boolean not null default true,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on devices (owner_id, is_active);

-- events -------------------------------------------------------------------
create table events (
  id uuid primary key default gen_random_uuid(),
  owner_id uuid not null references operators(id) on delete cascade,
  name text not null,
  starts_at timestamptz,
  timezone text not null default 'UTC',
  status text not null default 'draft' check (status in ('draft','published','live','ended','archived')),
  branding jsonb not null default '{}', -- theme_color, font, logo_url, background_url (our own assets)
  settings jsonb not null default '{}', -- sharing, printing, survey, glam, greenscreen, led, etc.
  sync_version int not null default 1,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on events (owner_id, status);
create index on events (owner_id, starts_at);

create table event_modes (
  id uuid primary key default gen_random_uuid(),
  event_id uuid not null references events(id) on delete cascade,
  mode text not null check (mode in ('photo','gif','boomerang','video','video_guestbook','360','mirror','glam','roaming')),
  config jsonb not null default '{}', -- counts, durations, fps for 360, glam smoothing, etc.
  sort_order int not null default 0,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now(),
  unique (event_id, mode)
);
create index on event_modes (event_id);

-- templates & screens --------------------------------------------------------
create table templates (
  id uuid primary key default gen_random_uuid(),
  owner_id uuid references operators(id) on delete cascade, -- null = system library (our originals)
  event_id uuid references events(id) on delete set null,
  name text not null,
  category text,
  source text not null default 'custom' check (source in ('library','custom','canva_import')),
  paper_size text not null default '4x6',
  layout jsonb not null default '{}', -- placeholders[], layers[] (text/image/signature/survey slots)
  thumbnail_url text,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on templates (owner_id, category);
create index on templates (event_id);

create table template_favorites (
  owner_id uuid not null references operators(id) on delete cascade,
  template_id uuid not null references templates(id) on delete cascade,
  created_at timestamptz not null default now(),
  primary key (owner_id, template_id)
);

create table screen_designs (
  id uuid primary key default gen_random_uuid(),
  event_id uuid not null references events(id) on delete cascade,
  screen text not null check (screen in ('welcome','capture','sharing')),
  design jsonb not null default '{}', -- buttons (color/caption/position/custom image), theme, bg video
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now(),
  unique (event_id, screen)
);

-- sessions & media -----------------------------------------------------------
create table sessions (
  id uuid primary key, -- booth-generated UUID (offline-first, idempotent sync)
  event_id uuid not null references events(id) on delete cascade,
  device_id uuid not null references devices(id) on delete restrict,
  owner_id uuid not null references operators(id) on delete cascade,
  mode text not null check (mode in ('photo','gif','boomerang','video','video_guestbook','360','mirror','glam','roaming')),
  status text not null default 'started' check (status in ('started','capturing','processing','review','completed','abandoned','awaiting_payment','paid')),
  local_sequence int not null,
  payment_id uuid, -- FK added after payments table
  started_at timestamptz not null,
  completed_at timestamptz,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now(),
  unique (event_id, device_id, local_sequence)
);
create index on sessions (event_id, started_at);
create index on sessions (owner_id, started_at);
create index on sessions (device_id);

create table captures (
  id uuid primary key, -- booth-generated UUID
  session_id uuid not null references sessions(id) on delete cascade,
  owner_id uuid not null references operators(id) on delete cascade,
  type text not null check (type in ('photo','video','gif','boomerang')),
  sequence_index int not null default 0,
  original_url text, thumbnail_url text, web_url text,
  filter_id text, lut_id text, background_id text,
  signature_url text,
  processing_status text not null default 'pending' check (processing_status in ('pending','processing','done','failed')),
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on captures (session_id);

create table print_jobs (
  id uuid primary key, -- booth-generated UUID
  client_job_id text not null,
  reprint_of_id uuid references print_jobs(id) on delete set null,
  session_id uuid not null references sessions(id) on delete cascade,
  device_id uuid not null references devices(id) on delete restrict,
  owner_id uuid not null references operators(id) on delete cascade,
  template_id uuid references templates(id) on delete set null,
  copies int not null default 1 check (copies > 0),
  paper_size text not null default '4x6',
  status text not null default 'queued' check (status in ('queued','printing','done','failed','paper_out','cancelled')),
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now(),
  unique (device_id, client_job_id)
);
create index on print_jobs (session_id);
create index on print_jobs (device_id, status);

create table shares (
  id uuid primary key, -- booth-generated UUID
  idempotency_key text not null unique, -- prevents duplicate sends after offline reconnect
  session_id uuid not null references sessions(id) on delete cascade,
  owner_id uuid not null references operators(id) on delete cascade,
  channel text not null check (channel in ('email','sms','qr','whatsapp','instagram','airdrop','download')),
  recipient text,
  status text not null default 'queued' check (status in ('queued','sent','delivered','failed','bounced')),
  queued_offline boolean not null default false,
  provider_message_id text,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on shares (session_id);
create index on shares (owner_id, status);

create table survey_responses (
  id uuid primary key default gen_random_uuid(),
  session_id uuid not null unique references sessions(id) on delete cascade,
  owner_id uuid not null references operators(id) on delete cascade,
  fields jsonb not null default '{}',
  signature_image_url text,
  disclaimer_accepted boolean not null default false,
  marketing_opt_in boolean not null default false,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on survey_responses (owner_id);

-- payments (guest cashless + links sessions) --------------------------------
create table payments (
  id uuid primary key default gen_random_uuid(),
  owner_id uuid not null references operators(id) on delete cascade,
  session_id uuid references sessions(id) on delete set null,
  type text not null check (type in ('per_print','per_download','ai_portrait')),
  amount_cents int not null check (amount_cents >= 0),
  currency text not null default 'USD',
  provider text not null default 'stripe',
  stripe_payment_intent_id text unique,
  stripe_checkout_session_id text unique,
  status text not null default 'waiting' check (status in ('waiting','paid','failed','expired','refunded')),
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on payments (owner_id, status);
create index on payments (session_id);
alter table sessions add constraint sessions_payment_fk
  foreign key (payment_id) references payments(id) on delete set null;

-- galleries, AI, webhooks ------------------------------------------------------
create table galleries (
  id uuid primary key default gen_random_uuid(),
  event_id uuid not null unique references events(id) on delete cascade,
  owner_id uuid not null references operators(id) on delete cascade,
  public_slug text not null unique,
  branding jsonb not null default '{}',
  expires_at timestamptz,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);

create table ai_jobs (
  id uuid primary key default gen_random_uuid(),
  owner_id uuid not null references operators(id) on delete cascade,
  session_id uuid references sessions(id) on delete set null,
  capture_id uuid references captures(id) on delete set null,
  kind text not null check (kind in ('portrait','background_removal_cloud')),
  style_id text, custom_prompt jsonb, -- {subject, scene, style, logo_url}
  provider text, provider_job_id text,
  cost_cents_estimated int not null default 10,
  cost_cents_actual int,
  status text not null default 'pending' check (status in ('pending','processing','done','failed')),
  result_url text,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on ai_jobs (owner_id, status);
-- one pending AI job per capture+style (enforced partially in API + this index for non-null style)
create unique index ai_jobs_one_pending on ai_jobs (capture_id, style_id) where status = 'pending';

create table webhooks (
  id uuid primary key default gen_random_uuid(),
  owner_id uuid not null references operators(id) on delete cascade,
  event_type text not null check (event_type in ('session.started','session.completed','capture.created','print.queued','print.completed','share.queued','share.sent','payment.paid','gallery.viewed','device.offline')),
  target_url text not null,
  secret text not null,
  is_active boolean not null default true,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on webhooks (owner_id, event_type);

create table webhook_deliveries (
  id uuid primary key default gen_random_uuid(),
  webhook_id uuid not null references webhooks(id) on delete cascade,
  idempotency_key text not null unique,
  payload jsonb not null default '{}',
  status text not null default 'queued' check (status in ('queued','delivered','failed')),
  attempts int not null default 0,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on webhook_deliveries (webhook_id, status);

-- booth local only (SQLite, not in Postgres) ----------------------------------
-- sync_outbox(id, entity, entity_id, payload, idempotency_key unique, attempts, created_at)
-- led_looks(device_id, step, look_json)  -- executed locally over Bluetooth SP6xx
