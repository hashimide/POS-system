# POS System

Multi-tenant Point of Sale (POS) and inventory management system built with Laravel 12, PostgreSQL 16, Inertia.js, and React (`Asia/Karachi`, PKR).

## Prerequisites

- PHP 8.4, Composer, and Node.js 22 installed on Windows
- [Docker Desktop](https://www.docker.com/products/docker-desktop/) for PostgreSQL 16 only
- Git

## Local Setup (Windows app, Docker database)

1. **Clone the repository and create your local `.env`:**

   ```bash
   git clone https://github.com/hashimide/POS-system.git
   cd POS-system
   cp .env.example .env
   ```

   *(PowerShell: `Copy-Item .env.example .env`)*

2. **Start PostgreSQL only:**

   ```bash
   docker compose up -d pgsql
   ```

   PostgreSQL automatically initializes both the `pos` development database and the `pos_testing` test database on first volume creation.

3. **Install PHP and JavaScript dependencies on Windows:**

   ```bash
   composer install
   npm ci
   ```

4. **Generate the application key, run migrations, and build frontend assets on Windows:**

   ```bash
   php artisan key:generate
   php artisan migrate
   npm run build
   ```

5. **Start the local server and open the app:**

   ```powershell
   php artisan serve
   ```

   Visit [http://localhost:8000](http://localhost:8000).

   > Public self-registration (`/register`) is disabled by design. Staff accounts are managed internally.

## Common Commands

- **Run Pest test suite (against PostgreSQL `pos_testing`):**
  ```bash
  php artisan test
  ```
- **Check / fix PHP code style (Laravel Pint):**
  ```bash
  vendor/bin/pint --test
  vendor/bin/pint
  ```
- **Build or watch frontend assets (Vite):**
  ```bash
  npm run build
  npm run dev
  ```
- **Type-check frontend (TypeScript):**
  ```bash
  npx tsc --noEmit
  ```
- **Stop database container:**
  ```bash
  docker compose down
  ```
- **Clean database reset (deletes local `pos` and `pos_testing` data; re-runs PostgreSQL init script):**
  ```bash
  docker compose down -v
  docker compose up -d pgsql
  php artisan migrate
  ```

## Documentation

- [Master Plan & Roadmap](docs/ROADMAP.md) — architecture, feature scope, data model, core rules, build phases, and open questions
- [Agent Guide & Project Rules](CLAUDE.md) — conventions, non-negotiable rules, devflow structure, and project risks
- [Session Progress](docs/progress.md) — chronological development log
- `docs/features/<slug>.md` — DevFlow v2 slice plan, build tasks, and audit (earlier slices use legacy folders)
