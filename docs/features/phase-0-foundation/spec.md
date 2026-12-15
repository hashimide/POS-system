## Context
- Nothing similar exists yet. The repository currently contains only planning and workflow documents (`CLAUDE.md`, `README.md`, `docs/ROADMAP.md`, `docs/progress.md`, and `docs/features/phase-0-foundation/`). No application code, `.gitignore`, Docker configuration, or CI workflow exists yet.
- Conventions this feature must follow:
  - Latest stable Laravel (PHP 8.3+) with the official Laravel React starter kit (Inertia.js + React + Tailwind CSS + Vite) (`CLAUDE.md`, `docs/ROADMAP.md` §2–§3).
  - PostgreSQL 16 for both local development and automated tests — never SQLite (`CLAUDE.md`, `docs/ROADMAP.md` §3).
  - Pest for testing, Laravel Pint for code style, and GitHub Actions for CI (`CLAUDE.md`, `docs/ROADMAP.md` §3).
  - Public self-registration disabled (`CLAUDE.md`, `docs/ROADMAP.md` §4 & §7).
  - Default application timezone `Asia/Karachi` (`CLAUDE.md`, `docs/ROADMAP.md` §2).
  - Localization scaffold (`lang/en/`, `lang/ur-Latn/`, `lang/ur/`) and backend directory placeholders (`app/Actions/`, `app/Policies/`, `app/Support/`) in place from day one (`CLAUDE.md`, `docs/ROADMAP.md` §3).
  - Public repository safety: `.env` gitignored, `.env.example` committed with non-sensitive local defaults only (`CLAUDE.md`, `docs/ROADMAP.md` §7).

## Approach
- **Option 1 — Minimal custom `compose.yaml` + `docker/php/Dockerfile` (PHP 8.3+/Composer/Node + PostgreSQL 16):** Self-contained Docker setup that works directly from Windows PowerShell/cmd via Docker Desktop without WSL2 or host PHP/Composer/PostgreSQL, and mirrors CI versions closely. Slight Dockerfile maintenance (~40 lines).
- **Option 2 — Laravel Sail (`laravel/sail`):** First-party Docker wrapper, but `./vendor/bin/sail` is a bash script requiring WSL2 on Windows and extra bootstrap steps when Composer is not installed on the host.
- **Option 3 — Native Windows install (PHP + Composer + PostgreSQL):** No container overhead, but ruled out because PHP 8.3+, Composer, and PostgreSQL are not installed locally while Docker Desktop is already running.
- **Chosen:** Minimal custom `compose.yaml` + `docker/php/Dockerfile` with `postgres:16-alpine` and the official Laravel React starter kit (`laravel/react-starter-kit`), because it provides a zero-host-dependency "clone -> run" workflow on Windows Docker Desktop and matches GitHub Actions CI's PHP + PostgreSQL 16 environment.

## Requirements
1. **Laravel + React starter kit scaffold:**
   - Install latest stable Laravel (PHP 8.3+) with the official React starter kit (Inertia.js + React + Tailwind CSS + Vite) at the repository root while leaving `CLAUDE.md` and `docs/` intact.
   - Install and configure Pest (`pestphp/pest`, `pestphp/pest-plugin-laravel`) and Laravel Pint (`laravel/pint`).
   - Set default timezone to `Asia/Karachi` via `APP_TIMEZONE=Asia/Karachi` in `.env.example` and `config/app.php`.
   - Create empty directory placeholders (`.gitkeep`) for `app/Actions/`, `app/Policies/`, and `app/Support/`.
2. **Disable public self-registration:**
   - Disable registration at the backend (disable `Features::registration()` in `config/fortify.php` if the installed starter kit uses Fortify, or remove registration routes in `routes/auth.php` if route-based; builder must verify which auth mechanism the installed starter kit generates).
   - Remove public "Register" / "Sign up" links from starter-kit welcome and login screens.
   - Keep starter-kit login, logout, and authenticated dashboard/profile routes functioning; replace starter-kit registration tests with tests asserting registration is blocked.
3. **PostgreSQL configuration (app & tests):**
   - Configure `.env.example` and `config/database.php` defaults for `DB_CONNECTION=pgsql` (PostgreSQL 16).
   - Configure `phpunit.xml` to run tests against PostgreSQL (`DB_CONNECTION=pgsql`, `DB_DATABASE=pos_testing`) — never SQLite.
   - Run only Laravel starter-kit default migrations (`users`, `cache`, `jobs`, etc.); do not add Phase 1+ business tables.
4. **Docker local development environment:**
   - Add `docker/php/Dockerfile` with PHP 8.3+ (matching CI), Composer, PostgreSQL/Laravel extensions (`pdo_pgsql`, `pgsql`, `mbstring`, `xml`, `bcmath`, `intl`, `zip`, `pcntl`), and Node.js LTS + npm.
   - Add `compose.yaml` defining:
     - `app` service exposing HTTP port `8000` (Laravel dev server) and Vite port `5173`, bind-mounting the repo root.
     - `pgsql` service (`postgres:16-alpine`) with persistent volume, healthcheck, and `docker/postgres/init-testing-db.sql` mounted into `/docker-entrypoint-initdb.d/` to create both `pos` and `pos_testing` databases.
   - Add `.gitattributes` enforcing `LF` line endings for `*.sh`, `*.sql`, `*.yml`, `*.php`, and `Dockerfile` so Windows clones do not break Linux container scripts.
   - Commit `.env.example` aligned with `compose.yaml` (`DB_HOST=pgsql`, `DB_PORT=5432`, `DB_DATABASE=pos`, `DB_USERNAME=pos`, local placeholder password, blank `APP_KEY=`). Ensure `.gitignore` excludes `.env`, `/vendor`, `/node_modules`, `/public/build`, `/public/hot`, and storage/IDE artifacts.
5. **Localization scaffold:**
   - Create `lang/en/messages.php`, `lang/ur-Latn/messages.php`, and `lang/ur/messages.php` with a shared baseline set of keys (e.g. `app_name`, `login`, `logout`, `dashboard`, `welcome`) so all three planned locales resolve cleanly from day one.
6. **GitHub Actions CI (`.github/workflows/ci.yml`):**
   - Trigger on `push` and `pull_request` for `main` and `develop`.
   - Start a `postgres:16` service container with healthcheck and test database `pos_testing`.
   - Install matching PHP version + required extensions, Composer dependencies, and Node.js + npm dependencies.
   - Run `npm run build`, `vendor/bin/pint --test`, and `php artisan test` against PostgreSQL.
7. **Developer onboarding (`README.md`):**
   - Update `README.md` with tested Docker "clone -> run" commands (copy `.env.example`, boot containers, install Composer/npm dependencies, generate app key, migrate, build assets, open app, run Pest and Pint, reset Postgres volume if needed) and links to `docs/ROADMAP.md`, `CLAUDE.md`, and `docs/progress.md`.

## Out of scope
- Any Phase 1+ business domain tables, models, global scopes, or policies (`tenants`, `branches`, `role` column on `users`, staff management CRUD, tenant isolation).
- Catalog, vendors, GRN, inventory, shifts, checkout, payments, reports, and custom POS React pages (Phases 2–6).
- `app/Support/Money.php` implementation (comes when money-handling domain code begins).
- Full Urdu RTL layout, language switcher UI, or translating starter-kit screens beyond the `lang/{en,ur-Latn,ur}/messages.php` scaffold.
- Owner portal, production deployment, hosting, TLS, or automated `pg_dump` backups.

## Edge cases
- **Silent SQLite fallback in tests:** Starter kits default `phpunit.xml` to `sqlite`/`:memory:`. Leaving it untouched silently violates `CLAUDE.md`. `phpunit.xml` must target `pgsql` + `pos_testing`, verified by an automated test checking the active DB driver.
- **Test runs wiping local dev database:** Running `RefreshDatabase` against the dev `pos` database destroys local state. Using a separate `pos_testing` database initialized at container boot prevents cross-contamination.
- **Partial registration disabling:** Hiding the UI link while leaving `POST /register` reachable violates `CLAUDE.md`; conversely, disabling the route without updating starter-kit `RegistrationTest` breaks CI. Both backend routes/Fortify flag and UI links must be disabled, with tests updated accordingly.
- **Windows CRLF line endings in Docker:** Git on Windows may check out `init-testing-db.sql` or YAML files with `CRLF`. Enforcing `LF` via `.gitattributes` prevents container init errors.
- **Missing Vite manifest in Pest feature tests:** Inertia page tests fail if `public/build/manifest.json` has not been built. CI and local setup must run `npm run build` before `php artisan test`.
- **Stale Postgres Docker volume:** `/docker-entrypoint-initdb.d/` runs only on first volume creation. `README.md` must document `docker compose down -v` for clean resets.
- **Secret exposure in public repo:** Generated `.env` and `APP_KEY` must remain untracked; `.env.example` must contain only local non-production placeholders.

## Acceptance criteria
- [x] AC1: Given a fresh clone with `.env` copied from `.env.example` and `docker compose up -d --build` running, when `php artisan migrate:fresh` runs inside the `app` container, then all default Laravel starter-kit migrations succeed on PostgreSQL 16, zero Phase 1+ business tables exist, and `config('app.timezone')` equals `Asia/Karachi`.
- [x] AC2: Given `phpunit.xml` and the running `pgsql` container, when `php artisan test` executes inside the `app` container, then a Pest test verifies `DB::connection()->getDriverName() === 'pgsql'` and `DB::connection()->getDatabaseName() === 'pos_testing'`, the dev `pos` database is not wiped, and the full Pest suite passes.
- [x] AC3: Given an unauthenticated client, when sending `GET /register` or `POST /register` with valid user data, then the response is `404` or `405`, no user record is created in `users`, and neither `/` nor `/login` exposes a link to `/register`.
- [x] AC4: Given a factory-created user in the test database, when posting valid credentials to `/login`, then the user is authenticated and redirected to the authenticated landing page; when posting invalid credentials, authentication fails with validation errors.
- [x] AC5: Given `lang/en/messages.php`, `lang/ur-Latn/messages.php`, and `lang/ur/messages.php`, when resolving the baseline translation keys in each locale (`en`, `ur-Latn`, `ur`), then each locale returns a non-empty string distinct from the translation key.
- [x] AC6: Given the `app` container, when `npm run build` executes, then Vite exits with status `0` and produces `public/build/manifest.json`, and `GET /login` returns HTTP `200` with an Inertia response.
- [x] AC7: Given the repository code, when `vendor/bin/pint --test` executes inside the `app` container, then it exits with status `0` and zero style violations.
- [x] AC8: Given `.github/workflows/ci.yml`, it triggers on `push` and `pull_request` for `main` and `develop`, defines a `postgres:16` service container, installs PHP/Composer/Node dependencies, builds frontend assets (`npm run build`), runs `vendor/bin/pint --test`, and runs `php artisan test` against PostgreSQL.
- [x] AC9: Given `git status` and repository history, `.env` is listed in `.gitignore` and untracked, `.env.example` has an empty `APP_KEY=` and no real credentials, and `README.md` documents the complete Docker "clone -> run" workflow (including Pest and Pint).

## Risk flags
- **Access control (starter-kit default):** Laravel's starter kit enables public self-registration by default (`CLAUDE.md`). Mitigated directly by disabling registration routes/Fortify feature and verifying `404`/`405` in Pest; no custom roles or policies are introduced yet.
- **Public repo exposure:** Repository is public (`CLAUDE.md`). Mitigated by `.gitignore` covering `.env` and keeping `.env.example` free of real secrets or keys.
- Blueprint needed: no
