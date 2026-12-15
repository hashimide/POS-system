# POS System

Multi-tenant Point of Sale (POS) and inventory management system built with Laravel 12, PostgreSQL 16, Inertia.js, and React (`Asia/Karachi`, PKR).

## Prerequisites

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (no local PHP, Composer, Node.js, or PostgreSQL install required)
- Git

## Local Setup (Docker)

1. **Clone the repository and create your local `.env`:**

   ```bash
   git clone https://github.com/hashimide/POS-system.git
   cd POS-system
   cp .env.example .env
   ```

   *(PowerShell: `Copy-Item .env.example .env`)*

2. **Build and start the Docker containers (`app` + `pgsql` 16):**

   ```bash
   docker compose up -d --build
   ```

   PostgreSQL automatically initializes both the `pos` development database and the `pos_testing` test database on first volume creation.

3. **Install PHP and JavaScript dependencies:**

   ```bash
   docker compose exec -T app composer install
   docker compose exec -T app npm ci
   ```

4. **Generate the application key, run migrations, and build frontend assets:**

   ```bash
   docker compose exec -T app php artisan key:generate
   docker compose exec -T app php artisan migrate
   docker compose exec -T app npm run build
   ```

5. **Open the app:**

   Visit [http://localhost:8000](http://localhost:8000).

   > Public self-registration (`/register`) is disabled by design. Staff accounts are managed internally.

## Common Commands

- **Run Pest test suite (against PostgreSQL `pos_testing`):**
  ```bash
  docker compose exec -T app php artisan test
  ```
- **Check / fix PHP code style (Laravel Pint):**
  ```bash
  docker compose exec -T app ./vendor/bin/pint --test
  docker compose exec -T app ./vendor/bin/pint
  ```
- **Build or watch frontend assets (Vite):**
  ```bash
  docker compose exec -T app npm run build
  docker compose exec -T app npm run dev -- --host 0.0.0.0
  ```
- **Type-check frontend (TypeScript):**
  ```bash
  docker compose exec -T app npx tsc --noEmit
  ```
- **Stop containers:**
  ```bash
  docker compose down
  ```
- **Clean database reset (re-runs PostgreSQL init script to recreate `pos` and `pos_testing`):**
  ```bash
  docker compose down -v
  docker compose up -d
  docker compose exec -T app php artisan migrate
  ```

## Documentation

- [Master Plan & Roadmap](docs/ROADMAP.md) — architecture, feature scope, data model, core rules, build phases, and open questions
- [Agent Guide & Project Rules](CLAUDE.md) — conventions, non-negotiable rules, devflow structure, and project risks
- [Session Progress](docs/progress.md) — chronological development log
- `docs/features/<slug>/` — per-feature planning docs (`plan.md`, `spec.md`, `design.md`, `tasks.md`, `review.md`)
