# Integrated Smart Mall (3 2 SyStem)

A browser-based platform for a shopping mall with three interfaces on one Laravel backend: customers (directory, product search, indoor navigation), shop owners and mall administrators. KUET CSE system-design project.

Before changing code, read [DOCS/00_START_HERE.md](DOCS/00_START_HERE.md).

## Requirements

| Tool | Version | Notes |
|---|---|---|
| PHP | 8.3 or newer (verified on 8.5.12) with `pdo_pgsql` | Laravel 13 does not run on PHP 8.2, so XAMPP's bundled PHP is too old. The official Windows build from [windows.php.net](https://windows.php.net/download) includes `pdo_pgsql` (enable it in `php.ini`); php.new's build does not. |
| Composer | 2.8 or newer (verified on 2.8.12) | |
| Node.js / npm | 22 / 10 (verified on 22.16.0 / 10.9.2) | Builds the Vite assets. |
| Docker | Docker Desktop (verified on engine 29.9.2) | Runs PostgreSQL 17 from `compose.yaml`. |

Verified baseline on 2026-11-03: Laravel 13.34.0, `php artisan about` boots, `composer audit` is clean and `php artisan test` passes.

## Local setup

```bash
composer install
cp .env.example .env          # then set DB_PASSWORD to any local value
php artisan key:generate
docker compose up -d          # PostgreSQL on 127.0.0.1:5432
php artisan migrate
npm install
npm run build
```

## Database

PostgreSQL is the project database (`DB_CONNECTION=pgsql`). The compose service reads `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` from `.env`, keeps data in the `ism-pgsql` volume and creates a separate `ism_testing` database on first start.

| Task | Command |
|---|---|
| Start / stop PostgreSQL | `docker compose up -d` / `docker compose stop` |
| Check the connection | `php artisan db:show` |
| Rebuild the schema with demo data | `php artisan migrate:fresh --seed` |
| Delete all local data, including `ism_testing` | `docker compose down -v`, then `docker compose up -d` and `php artisan migrate` |
| Open a SQL shell | `docker compose exec pgsql psql -U ism -d ism` |

`DB_PASSWORD` is read only when the volume is first created; after changing it, recreate the volume.

### The shared Neon databases

The team shares its demonstration data in two Neon PostgreSQL databases: one for this app and one for `map-service/`. Connection strings are secrets: get them from the project owner (or from the Neon console once you are invited to the project) and never commit them.

1. In `.env` (and in `map-service/.env` for the map service) set `DATABASE_URL_UNPOOLED="postgresql://…"` to that database's direct (not `-pooler`) connection string, and uncomment `DB_URL="${DATABASE_URL_UNPOOLED}"`. `DB_URL` wins over the `DB_HOST`/`DB_DATABASE` lines.
2. Check: `php artisan db:show` names the Neon host.
3. Never run `migrate:fresh`, `db:wipe` or `db:seed` against Neon unless the team agrees: it changes everyone's data. Everyday work is much faster on the local database (each Neon query is a round trip to Singapore); `tools/database/copy-database.ps1 -Direction NeonToLocal` copies Neon down, and `-Direction LocalToNeon` replaces Neon with your local data after asking. Add `-App MapService` for the map service: it reads `map-service/.env` and copies its own Neon database to and from the local `ism_map` (created if missing; set `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_DATABASE=ism_map`, `DB_USERNAME`/`DB_PASSWORD` as in `.env`, and comment out `DB_URL` to work on it). Both sides are saved to `%USERPROFILE%\ism-db-backups` first.

Start the application with `composer run dev` (server, queue, logs and Vite together) or `php artisan serve`.

## Mall assistant (optional AI key)

The assistant works without any key: its built-in templates quote the mall's own information. To let Google Gemini word the visitors' answers, set `GEMINI_API_KEY` in `.env` (optionally `GEMINI_MODEL`) and run `php artisan config:clear`; `ASSISTANT_DRIVER=template` turns the model off again. Never commit a key. The model receives only the question and the public sources of the answer, and the templates take over whenever it fails or is rate-limited (decision D-018 in [DOCS/DECISIONS.md](DOCS/DECISIONS.md)). `php artisan assistant:evaluate` runs the evaluation cases on the seeded demonstration mall.

## Checks

```bash
php artisan test          # test suite on in-memory SQLite (fast, default)
composer test:pgsql       # the same suite on PostgreSQL (database ism_testing)
vendor/bin/pint --test    # code style
composer audit            # dependency advisories
```

The indoor map pipeline runs in Blender, outside the app: see [tools/blender/README.md](tools/blender/README.md). Its own test is `blender -b --factory-startup --python-exit-code 1 -P tests/Blender/test_ism_map.py`.

## Map service

Maps, their navigation graph, QR codes, routes and the shop signs and advertisements placed on them in 3D live in a separate Laravel app in [map-service/](map-service/README.md) on port 8100 (API documentation at <http://127.0.0.1:8100/docs>). This app uses it with an API key: create the key on the map service's API keys page for the mall's map (a key reaches only the maps chosen for it) with `http://127.0.0.1:8000` as an allowed site, set `MAP_SERVICE_URL` and `MAP_SERVICE_KEY` in `.env`, and check the connection with `php artisan maps:service-check`. Visitors see the map at `/malls/{mall}/map`; printed QR codes open `/malls/{mall}/map/qr/{slug}`.

## Troubleshooting

- `Undefined array key "url"` from Composer: an older global Composer is running under PHP 8.5. Use the Composer installed by php.new (`%USERPROFILE%\.config\herd-lite\bin\composer`) or update Composer.
- `Unable to locate file in Vite manifest`: run `npm run build`, or keep `npm run dev` running.

## Documentation

| Topic | Where |
|---|---|
| Reading order before any implementation | [DOCS/00_START_HERE.md](DOCS/00_START_HERE.md) |
| Architecture and module map | [DOCS/03_ARCHITECTURE.md](DOCS/03_ARCHITECTURE.md), [DOCS/05_MODULE_MAP.md](DOCS/05_MODULE_MAP.md) |
| Data design (ERD) | [DOCS/06_DATABASE_GUIDE.md](DOCS/06_DATABASE_GUIDE.md) |
| Module and Core conventions | [app/Modules/README.md](app/Modules/README.md), [app/Core/README.md](app/Core/README.md) |
| Branches, commits, reviews | [CONTRIBUTING.md](CONTRIBUTING.md) |
| What is implemented | [DOCS/PROGRESS.md](DOCS/PROGRESS.md) |
