# Sprint 0 — Foundation + Design System Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Bootstrap Nirmaan monorepo with Laravel API (auth + RBAC + projects), React Vite web shell, and Flutter mobile shell — all professional UI, real DB users, no mock people in production screens.

**Architecture:** `apps/api` (Laravel + Sanctum + PostgreSQL/Eloquent) is the only data layer. `apps/web` and `apps/mobile` authenticate via token and render role-aware shells. Design tokens established before feature modules.

**Tech Stack:** Laravel 11+, Sanctum, PostgreSQL, Eloquent, React + Vite + TypeScript, Flutter 3.x, Dart

**PRD:** `docs/superpowers/specs/2026-11-02-nirmaan-erp-product-requirements.md`  
**Roadmap:** `docs/superpowers/plans/2026-11-02-nirmaan-erp-sprint-roadmap.md`

---

## Prerequisites (host machine)

- [ ] PHP 8.3+ and Composer 2
- [ ] Node 20+ / npm (present)
- [ ] Flutter 3.24+ / Dart
- [ ] PostgreSQL — **Neon connection string is fine** (no Docker required)
- [ ] Git

Install on Windows via winget when possible:
`winget install PHP.PHP.8.3 Composer.Composer`
Flutter: install Flutter SDK separately if winget package unavailable.

---

## File structure (create)

```
apps/
  api/                          # Laravel
    app/Models/User.php
    app/Models/Role.php
    app/Models/Project.php
    app/Http/Controllers/AuthController.php
    app/Http/Controllers/MeController.php
    app/Http/Middleware/EnsureRole.php
    app/Policies/...
    database/migrations/...
    database/seeders/DatabaseSeeder.php
    routes/api.php
  web/                          # React Vite TS
    src/styles/tokens.css
    src/styles/global.css
    src/components/ui/...
    src/layouts/AppShell.tsx
    src/pages/LoginPage.tsx
    src/pages/HomePlaceholder.tsx
    src/auth/...
    src/api/client.ts
  mobile/                       # Flutter
    lib/theme/nirmaan_theme.dart
    lib/api/api_client.dart
    lib/auth/...
    lib/screens/login_screen.dart
    lib/screens/home_shell.dart
docker-compose.yml              # postgres (and optional api later)
README.md
```

---

### Task 1: Repo root + Docker Postgres

**Files:**
- Create: `docker-compose.yml`
- Create: `README.md`
- Create: `.gitignore`

- [ ] **Step 1: Create docker-compose for Postgres**

```yaml
services:
  db:
    image: postgres:16-alpine
    environment:
      POSTGRES_DB: nirmaan
      POSTGRES_USER: nirmaan
      POSTGRES_PASSWORD: nirmaan
    ports:
      - "5432:5432"
    volumes:
      - nirmaan_pg:/var/lib/postgresql/data

volumes:
  nirmaan_pg:
```

- [ ] **Step 2: Root .gitignore**

Ignore: `vendor/`, `node_modules/`, `.env`, `build/`, `dist/`, `.dart_tool/`, `ios/Pods/`, IDE files.

- [ ] **Step 3: README with setup commands**

Document: start DB, API, web, mobile; default seed logins (dev only).

- [ ] **Step 4: Start Postgres**

```bash
docker compose up -d db
```

Expected: container healthy; port 5432 open.

---

### Task 2: Create Laravel API

**Files:**
- Create: `apps/api/**` via Composer

- [ ] **Step 1: Create Laravel project**

```bash
composer create-project laravel/laravel apps/api
cd apps/api
composer require laravel/sanctum
php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"
```

- [ ] **Step 2: Configure `.env` for Postgres**

```
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=nirmaan
DB_USERNAME=nirmaan
DB_PASSWORD=nirmaan
```

- [ ] **Step 3: Verify migrate**

```bash
php artisan migrate
```

Expected: default Laravel tables created on Postgres.

---

### Task 3: Roles, projects, users schema

**Files:**
- Create: `apps/api/database/migrations/xxxx_create_roles_table.php`
- Create: `apps/api/database/migrations/xxxx_create_projects_table.php`
- Create: `apps/api/database/migrations/xxxx_create_project_user_table.php`
- Modify: users migration / add columns via new migration
- Create: models `Role`, `Project`; update `User`

- [ ] **Step 1: Migration `roles`**

Columns: `id`, `code` (unique: gj|ks|ps|rm|mc), `name`, timestamps.

- [ ] **Step 2: Migration `projects`**

Columns: `id`, `name`, `code`, `geofence` (jsonb nullable), `is_active`, timestamps.

- [ ] **Step 3: Migration alter `users`**

Add: `phone` nullable, `is_active` boolean default true, `role_id` FK.

- [ ] **Step 4: Migration `project_user`**

`user_id`, `project_id`, unique pair.

- [ ] **Step 5: Eloquent relations**

User belongsTo Role; belongsToMany Project. Project belongsToMany User.

- [ ] **Step 6: Migrate**

```bash
php artisan migrate
```

---

### Task 4: Auth API + RBAC middleware

**Files:**
- Create: `apps/api/app/Http/Controllers/Auth/LoginController.php`
- Create: `apps/api/app/Http/Controllers/MeController.php`
- Create: `apps/api/app/Http/Middleware/EnsureRole.php`
- Modify: `apps/api/routes/api.php`
- Create: `apps/api/tests/Feature/AuthTest.php`

- [ ] **Step 1: Write failing auth test**

`POST /api/login` with valid user returns token + user + role + projects.  
Invalid password → 422. Inactive user → 403.

- [ ] **Step 2: Implement login / logout / me**

Sanctum token auth. `me` returns id, name, email, role.code, projects[].

- [ ] **Step 3: EnsureRole middleware**

`role:ks,mc` style; 403 if missing.

- [ ] **Step 4: Tests pass**

```bash
php artisan test --filter=Auth
```

---

### Task 5: Dev seeder (UAT only — not production client data)

**Files:**
- Create: `apps/api/database/seeders/RoleSeeder.php`
- Create: `apps/api/database/seeders/DevUserSeeder.php`
- Modify: `DatabaseSeeder.php`

- [ ] **Step 1: Seed 5 roles + one empty project “Demo Project”**

- [ ] **Step 2: Seed 5 users (one per role) with password `password`**

Emails like `owner@nirmaan.local` — clearly local/dev. No prototype celebrity names required; use role-based emails.

- [ ] **Step 3: Attach all users to demo project**

```bash
php artisan db:seed
```

---

### Task 6: React Vite app + design tokens

**Files:**
- Create: `apps/web` via Vite React-TS
- Create: `src/styles/tokens.css`, `global.css`
- Create: UI primitives and `AppShell`

- [ ] **Step 1: Scaffold**

```bash
npm create vite@latest apps/web -- --template react-ts
cd apps/web && npm install && npm install react-router-dom
```

- [ ] **Step 2: Tokens (industrial dark / teal)**

CSS variables: `--bg`, `--surface`, `--border`, `--text`, `--muted`, `--accent`, `--danger`, `--warning`, `--success`, radii, spacing, fonts (distinctive pair — e.g. “DM Sans” + “JetBrains Mono” or similar; **not** Inter/Roboto).

- [ ] **Step 3: Login page + API client**

`VITE_API_URL`; store token; redirect by role.

- [ ] **Step 4: AppShell**

Sidebar IA from PRD; items filtered by role; project switcher placeholder; empty home with professional empty state.

- [ ] **Step 5: Verify**

```bash
npm run dev
```

Login as each role → correct nav visibility.

---

### Task 7: Flutter app + theme

**Files:**
- Create: `apps/mobile` via `flutter create`
- Theme + login + role home shell

- [ ] **Step 1: Create project**

```bash
flutter create apps/mobile --org com.nirmaan
```

- [ ] **Step 2: Theme matching web tokens**

- [ ] **Step 3: Login + token storage + home by role (GJ vs RM shells)**

- [ ] **Step 4: Run against API**

```bash
flutter run
```

---

### Task 8: CORS + README polish + checkpoint

- [ ] Laravel CORS allows web origin
- [ ] Document seed logins
- [ ] Checkpoint demo: 5 role logins web/mobile, 403 on forbidden API

**Sprint 0 done when:** auth + RBAC + shells approved visually → start Sprint 1 plan.

---

## Out of scope (Sprint 0)

Deliveries, bills, customers, complaints, WhatsApp, Tally.
