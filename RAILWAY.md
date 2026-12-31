# Deploying Socialoop / DVCLoop on Railway

Lightweight deployment using **Railway Railpack** (PHP 8.4 + FrankenPHP serving `public/` on `$PORT`). **No Docker, no Node.js, no `npm`, no Redis, no queue workers.**

## 1. Create Project & Attach MySQL

1. Go to [Railway](https://railway.com) → **New Project → Deploy from GitHub repo**.
2. Select **`Ghanshyamsaste/taploopdvc`** (`main` branch).
3. In the same project, click **+ New → Database → Add MySQL**.

## 2. Attach Persistent Storage Volume (Required for Uploaded Images)

Railway containers are ephemeral. Attach a Volume so uploaded profile photos, logos, and service images persist across redeploys:

1. Open your **web service → Settings → Volumes → Add Volume**.
2. **Mount Path:** `/app/public/storage`
   - Matches `config/filesystems.php` (`PUBLIC_STORAGE_PATH` defaults to `public_path('storage')`).
   - Zero symlinks required; uploaded WebP images are served directly as static files.
   - *(Alternative: mount at `/data` and set `PUBLIC_STORAGE_PATH=/data/storage` if preferred.)*

## 3. Set Environment Variables (Web Service → Variables)

Generate a fresh key locally first: `php artisan key:generate --show`

```env
APP_NAME=Socialoop
APP_ENV=production
APP_KEY=base64:YOUR_FRESH_PRODUCTION_KEY
APP_DEBUG=false
APP_URL=https://YOUR-SERVICE.up.railway.app

LOG_CHANNEL=stderr
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=${{MySQL.MYSQLHOST}}
DB_PORT=${{MySQL.MYSQLPORT}}
DB_DATABASE=${{MySQL.MYSQLDATABASE}}
DB_USERNAME=${{MySQL.MYSQLUSER}}
DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}

SESSION_DRIVER=file
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

CACHE_STORE=file
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=public
MAIL_MAILER=log

RAILPACK_PHP_EXTENSIONS=gd,pdo_mysql,mbstring,openssl,intl,fileinfo,xml,ctype,tokenizer,zip,bcmath
RAILPACK_SKIP_MIGRATIONS=true
```

*(Note: `config/database.php` also falls back to Railway's `MYSQLHOST`/`MYSQL_URL` automatically. `railway.json` runs `php artisan migrate --force && php artisan db:seed --force` cleanly in `preDeployCommand`, which seeds only `CoreCatalogSeeder` — 3 templates, 3 plans, and platform settings, zero default passwords.)*

## 4. Create Your Fresh Super Admin Account

Portal login (`/login`) is **restricted to Super Admin accounts only** (client login is disabled). After the first deploy succeeds, run via Railway CLI or temporary service variables:

```bash
railway run php artisan taploop:create-admin --email="you@yourdomain.com"
```
*(Prompts securely for a 12+ character password with hidden input; or temporarily set `ADMIN_EMAIL` and `ADMIN_PASSWORD`, run `php artisan taploop:create-admin`, then immediately remove `ADMIN_PASSWORD` from Variables.)*

## 5. Verify After Deploy

- Healthcheck: `https://YOUR-SERVICE.up.railway.app/up` → `200 OK`
- Home & Trust pages: `/`, `/privacy`, `/terms`
- Super Admin login: `/login` (confirm non-admin login is rejected)
- Card features: create a client + card with Prestige/Elite/Nova, upload profile & service images, test horizontal service scroll, social links, WhatsApp enquiry, Save Contact (`.vcf`), QR code, and NFC `/t/{code}`.
- Sensitive files check: `/.env`, `/vendor/autoload.php`, `/storage/logs/` must return `403` / `404`.

## 6. Free-Plan Considerations

- Keep `LOG_CHANNEL=stderr`, `CACHE_STORE=file`, `SESSION_DRIVER=file`, and `QUEUE_CONNECTION=sync` to avoid paid Redis/worker services.
- Keep `public/storage` uploads compressed (app auto-resizes and encodes WebP) to stay well within free Volume limits.
