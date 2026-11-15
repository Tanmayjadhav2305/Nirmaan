# Nirmaan ERP

Construction site + office + buyers operations system.

**Stack:** Flutter (mobile) · React Vite (web) · Laravel API · PostgreSQL · Eloquent · Sanctum · WhatsApp Cloud API (later)

## Docs

- Product requirements: `docs/superpowers/specs/2026-11-02-nirmaan-erp-product-requirements.md`
- Sprint roadmap: `docs/superpowers/plans/2026-11-02-nirmaan-erp-sprint-roadmap.md`
- Sprint 0 plan: `docs/superpowers/plans/2026-11-02-sprint-0-foundation.md`

## Repo layout

```
apps/api      Laravel JSON API
apps/web      React (Vite) office/owner UI
apps/mobile   Flutter field UI
```

## Prerequisites

| Tool | Notes |
|---|---|
| PHP 8.3+ & Composer 2 | API |
| Node 20+ & npm | Web (installed) |
| Flutter 3.24+ | Mobile |
| PostgreSQL (Neon cloud URL or local install) | Database — Docker **not** required |

## Database (no Docker)

Use **Neon** (or any Postgres URL). Put credentials only in `apps/api/.env` (gitignored).

For migrations, prefer Neon’s **direct** host (without `-pooler` in the hostname).

## Quick start

```bash
# API (PHP + Composer already usable via PowerShell after install)
cd apps/api
composer install
php artisan migrate --seed
php artisan serve

# Web
cd apps/web
npm install
npm run dev

# Mobile (Flutter at C:\src\flutter)
cd apps/mobile
flutter pub get
flutter run -d chrome          # until Android Studio is installed
# flutter run                  # on device/emulator later
```

### Dev seed users (Neon / local only — not client production data)

Password for all: `password`

| Email | Role |
|---|---|
| `owner@nirmaan.local` | Owner (mc) |
| `accounts@nirmaan.local` | Accounts (ks) |
| `sales@nirmaan.local` | Sales (ps) |
| `supervisor@nirmaan.local` | Site supervisor (gj) |
| `engineer@nirmaan.local` | Site engineer (rm) |

## Principles

- Real data from PostgreSQL via API — no hardcoded prototype people in UI
- Role-based access enforced on API
- Professional UI on web and mobile (design system in Sprint 0)
