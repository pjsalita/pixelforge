# PixelForge Studio

Laravel + Inertia Vue demo for Pixelforge image generation: estimate/markup pricing, credits, live status, signed webhooks, and an admin usage report.

## Stack

- Laravel 13 / PHP 8.5 / Inertia Vue 3
- SQLite for local Herd/dev; PostgreSQL in Docker
- Pixelforge API + HMAC webhooks

## Local development

(Requires PHP, Composer, and Node on your machine.)

```bash
cp .env.example .env
composer install
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm install && npm run build   # or: npm run dev
php artisan serve
```

```env
PIXELFORGE_API_KEY=pk_...
PIXELFORGE_WEBHOOK_SECRET=whsec_...
PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1
PIXELFORGE_MARKUP=0.25
```

Webhook: `POST {APP_URL}/webhooks/pixelforge`

```bash
php artisan admin:create you@example.com --password="secretpass" --credits=100
php artisan test
```

## Docker demo (host only needs Caddy + Docker)

`php artisan serve` + PostgreSQL. The container runs Composer, npm, Wayfinder, and the Vite build — no PHP/Node on the host.

```bash
cp .env.example .env
# set APP_URL=https://your-domain.com and Pixelforge secrets (APP_KEY can be empty)
#   DB_CONNECTION=pgsql
#   DB_HOST=pgsql
#   DB_PORT=5432
#   DB_DATABASE=pixelforge
#   DB_USERNAME=pixelforge
#   DB_PASSWORD=secret
docker compose up -d --build
```

Compose also injects `DB_CONNECTION=pgsql`, `SESSION_DRIVER=file`, and `CACHE_STORE=file`. If you still see sqlite errors, clear a baked config cache and recreate:

```bash
rm -f bootstrap/cache/config.php
docker compose up -d --force-recreate
```

On first boot the entrypoint will:

1. Copy `.env.example` → `.env` if missing  
2. `composer install` (into the `vendor` volume)  
3. Generate `APP_KEY` if missing  
4. `npm ci` (into the `node_modules` volume)  
5. Remove `public/hot`, then `wayfinder:generate` + `npm run build` if assets are missing  
6. `optimize:clear` (drops stale `config:cache` that would keep sqlite)  
7. `migrate` (not `migrate:fresh` — data is kept across restarts)  
8. Start `php artisan serve` on port **8000**

Published as `127.0.0.1:${APP_PORT:-8080}` → container `:8000`. Point your server Caddy at `127.0.0.1:8003` (or whatever `APP_PORT` you set).

```bash
docker compose exec app php artisan admin:create you@example.com --password="secretpass" --credits=100

# rebuild frontend inside the container after UI changes
FORCE_ASSETS=true docker compose up -d
# or:
docker compose exec app sh -c "php artisan wayfinder:generate --with-form && npm run build"
```

Volumes: `app-vendor`, `app-node-modules`, `pgsql-data` (source tree is bind-mounted).

## Credits

Estimate must fit the balance (held on create). On success, actual customer cost is charged; on failure the hold is refunded. Actual can exceed the estimate (balance may go negative).

## License

MIT
