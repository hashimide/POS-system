# POS System — Agent Introduction & Project Rules

> Start here at the beginning of every session. This file holds project introduction, workflow structure, and engineering rules only — never write session progress or logs here (use `docs/progress.md`).

## Agent introduction

- **Product:** Multi-tenant Point of Sale (POS) and inventory management system (Laravel + PostgreSQL + Inertia.js + React), built backend-first for desktop browsers (`Asia/Karachi`, PKR).
- **Master plan (single source of truth):** `docs/ROADMAP.md` contains the unified architecture, feature scope, data model, build phases (0–6), team workflow, open questions, and decision log.
- **Session state:** Read the last 15 lines of `docs/progress.md` at session start and append one line (`<date> | <stage> | <slug> | <note>`) after every task.
- **Feature planning folders:** Every phase or feature lives in `docs/features/<slug>/` (starting with `docs/features/phase-0-foundation/`) using the `devflow` + `spec-format` structure:
  - `plan.md` — header, size, status, decisions log
  - `spec.md` — Scout context, approach, requirements, edge cases, testable acceptance criteria, risk flags
  - `design.md` — Blueprint schema, migrations, access rules, endpoints, state flow (Large or flagged features only; otherwise `design.md: N/A` in `plan.md`)
  - `tasks.md` — ordered commit-sized tasks mapped to acceptance criteria
  - `review.md` — `/mh-review` findings

## Stack

- **Backend:** Laravel 12 (PHP 8.4 in Docker), built backend-first
- **Database:** PostgreSQL 16 (tests run against real PostgreSQL `pos_testing`, never SQLite)
- **Frontend:** Inertia.js + React + Tailwind CSS + Vite (`laravel/react-starter-kit`, public registration disabled)
- **Local environment:** Docker Compose (`compose.yaml`, `docker/php/Dockerfile`, `postgres:16-alpine`)
- **Testing & style:** Pest 4, Laravel Pint, GitHub Actions CI
- **Target scale:** Multi-tenant SaaS for small-to-medium shops; MVP serves 1 shop, 1 branch on localhost

## Local commands (Docker)

- Boot stack: `docker compose up -d`
- Run tests (Pest): `docker compose exec -T app php artisan test`
- Check / fix PHP style (Pint): `docker compose exec -T app ./vendor/bin/pint --test` (or `./vendor/bin/pint`)
- Build frontend (Vite): `docker compose exec -T app npm run build`
- Type-check frontend: `docker compose exec -T app npx tsc --noEmit`
- Windows Docker note: `vendor/` and `node_modules/` live on a Windows bind mount; avoid unnecessary full `npm install` / `composer install` runs inside the container unless dependencies change.

## Architecture & folders

- **Multi-tenancy:** Single application, single database. Every business table has `tenant_id` with a global query scope and per-tenant uniqueness rules (e.g., product code, barcode, vendor code).
- **Branches:** `branch_id` on `branch_stock`, `stock_movements`, `shifts`, `sales`, `goods_receipts`, and `document_counters`.
- **Business logic:** Thin controllers -> Form Requests -> Action classes (`app/Actions/<Domain>/<VerbNoun>.php`) -> Eloquent models. Authorization via Laravel Policies (`app/Policies/`) + simple `role` column (`shop_owner`, `manager`, `cashier`).
- **Key directories:** `app/Actions/`, `app/Policies/`, `app/Support/Money.php`, `resources/js/pages/`, `lang/{en,ur-Latn,ur}/`, `tests/Feature/`, `docs/features/<slug>/`.
- **Localization:** Route UI and receipt copy through Laravel translation files (`en`, `ur-Latn`, `ur`) from day one.

## Core non-negotiable rules

1. **Money & quantities:** Store money as whole integer paisa (`*_paisa`), unit/average costs with 4 decimals (`numeric(14,4)`), and quantities as exact decimals (`numeric(12,3)`). Never use floating-point math.
2. **Immutability:** Posted sales, posted GRNs, and `stock_movements` rows are never edited or deleted.
3. **Sale snapshots:** `sale_items` snapshots product name, variant name, pack name, `base_quantity_per_pack`, `unit_price_paisa`, and `unit_cost`.
4. **Stock ledger:** Every stock change writes a `stock_movements` row in the same database transaction as `branch_stock`.
5. **Atomicity & locking:** Posting a GRN or completing a sale happens in one transaction. Lock `branch_stock` rows in deterministic order (`variant_id ASC` via `lockForUpdate`). Aggregate base quantities across all pack sizes of the same variant before checking stock.
6. **Zero-stock blocking:** Block sales when available branch stock is insufficient.
7. **Gap-free numbering:** Assign receipt and GRN numbers from locked `document_counters` rows per branch inside the transaction.
8. **Idempotency:** Checkout requires a client `idempotency_key`; retries return the original receipt without creating a duplicate sale.
9. **Server authority:** Never trust client-submitted prices or totals; recalculate server-side.
10. **Attribution:** Record actor (`user_id` / `posted_by`) and timestamp on all sensitive actions.
11. **Public repo safety:** Never commit `.env`, secrets, keys, or real shop/customer data.
12. **Auth:** No public self-registration. Shop owners manage staff accounts; each cashier has their own login and shift.

## Git & workflow

- `main` is protected; `develop` is the integration branch.
- Branch from `develop` as `feature/<short-name>` or `docs/<short-name>`.
- Keep PRs small (one feature or fix per PR). Run Pest and Pint before opening a PR.
- Follow `devflow`: size every task with the user before planning, get approval on `docs/features/<slug>/` before building, keep `docs/ROADMAP.md` in sync with architectural changes.

## Project risks

Any task touching these triggers **Large** size in `devflow` and requires Blueprint + Breaker review:

- **Tenant isolation:** Missing `tenant_id`, unscoped queries, cross-tenant foreign keys, or global instead of per-tenant unique indexes.
- **Money & costing math:** Floating-point arithmetic, paisa/rupee conversion errors, weighted average cost rounding bugs, or discount calculation bugs.
- **Concurrency & overselling:** Missing deterministic `lockForUpdate`, multi-pack same-variant stock check gaps, race conditions on `document_counters`, or broken checkout idempotency.
- **Immutability violations:** Allowing edits or deletes on posted sales, posted GRNs, or `stock_movements`.
- **Access control:** Cashiers viewing cost/profit or other branches' data, exceeding cashier discount limits, or leaving public registration enabled.
- **Public repo exposure:** Leaking credentials, `.env`, or real shop data to Git.
