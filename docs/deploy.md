# Nirmaan ERP — Deploy notes

## Stack
- **API:** Laravel (`apps/api`) + Sanctum + PostgreSQL (Neon or self-hosted)
- **Web:** React Vite SPA (`apps/web`)
- **Mobile:** Flutter (`apps/mobile`) — field roles GJ / RM

## Database
1. Set `DB_*` in `apps/api/.env` (prefer Neon **direct** host, not `-pooler`, for migrations).
2. `php artisan migrate --force`
3. **Fresh install (no demo data):**  
   `php artisan nirmaan:bootstrap`  
   Creates roles + first owner + project. Then use **Settings → Users & masters** in the web app for suppliers, materials, flats, labour, etc.
4. Optional demo dataset: `php artisan db:seed --force`
5. `php artisan storage:link`

## API
```bash
cd apps/api
composer install --no-dev
php artisan config:cache
php artisan serve --host=0.0.0.0 --port=8000
```
Or point PHP-FPM / Octane at `public/`.

## Web
```bash
cd apps/web
npm ci
# set VITE_API_URL=https://api.example.com/api
npm run build
```
Serve `apps/web/dist` behind nginx/CDN.

## Mobile
```bash
cd apps/mobile
# Point ApiClient baseUrl at production API
flutter build apk   # or ios / web
```

## First login (no seed)
After `nirmaan:bootstrap`, use the owner email/password you passed (defaults: `owner@nirmaan.local` / `password`), then create the rest in **Settings**.

## Dev logins (only if you ran `db:seed`)
| Email | Password | Role |
|---|---|---|
| supervisor@nirmaan.local | password | Site supervisor (GJ) |
| accounts@nirmaan.local | password | Accounts (KS) |
| sales@nirmaan.local | password | Sales (PS) |
| engineer@nirmaan.local | password | Site engineer (RM) |
| owner@nirmaan.local | password | Owner (MC) |

## WhatsApp (Sprint 8)
1. Meta Business verification + WhatsApp number + approved templates.
2. Set in `apps/api/.env`:
   - `WHATSAPP_ENABLED=true`
   - `WHATSAPP_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`, `WHATSAPP_APP_SECRET`
   - `WHATSAPP_VERIFY_TOKEN` (must match Meta webhook verify token)
   - Template names: `WHATSAPP_TPL_COMPLAINT_RESOLVED`, `WHATSAPP_TPL_FOLLOW_UP`
3. Webhook URL: `https://<api-host>/api/whatsapp/webhook` (GET verify + POST receive).
4. Run a queue worker when enabled: `php artisan queue:work`.
5. Until enabled, outbound templates run as **dry-run** and land in Notification log.

## Security (pilot)
- Set `APP_ENV=production`, `APP_DEBUG=false`, and a strong `APP_KEY`.
- Change the bootstrap owner password immediately; never ship seed passwords (`password`) to production.
- Login is rate-limited (`throttle:login`); authenticated API routes use `throttle:api`.
- Upload endpoints accept JPEG/PNG/WebP only, max 10MB; files are served via `storage:link` public URLs.
- Sanctum tokens are revoked on logout; clients clear local session on HTTP 401.
- Keep `X-Project-Id` scoped — users only reach projects they belong to.
- Rotate Neon / DB credentials if ever pasted into chat.
- CORS: set `CORS_ALLOWED_ORIGINS=https://app.example.com` (comma-separated) before go-live; default `*` is for local only.
