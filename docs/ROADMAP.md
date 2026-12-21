# POS System — Master Plan & Roadmap

> **Single source of truth** combining architecture, feature scope, data model, core rules, and build phases. Update this document in the same pull request whenever a product or architectural decision changes, and record the change in the [Decision Log](#14-decision-log).

- **Last updated:** 2026-12-18
- **Labels:** **Decided** = agreed direction · **Proposed** = default unless changed · **Open** = needs a decision

---

## 1. Summary & Constraints

A multi-tenant Point of Sale (POS) and inventory management system where multiple shops share one application with strict tenant isolation, and each shop can expand to multiple branches. We build the backend first (Action classes + PostgreSQL feature tests), followed by Inertia + React screens. The first release (MVP) serves one shop with one branch: catalog and vendor setup, stock receiving via GRN, cash sales with pack sizes, shift management, and sales reports.

| Constraint | Meaning |
|---|---|
| **Zero budget** | Free/open-source tools, GitHub, and local machines only. No paid hosting, paid APIs, or paid services during development. |
| **Local first** | PHP, Composer, Node.js, and Laravel run on Windows; Docker Desktop runs PostgreSQL only. Hosting is a later concern. |
| **PC first** | Primary screen is a desktop/laptop browser. Tablet and touch layouts come later. |
| **Two-person team** | Small, boring, maintainable stack so both developers can work on any part. |
| **Money must be correct** | Correctness beats features. Integer minor units, atomic transactions, and immutable ledgers are mandatory. |

---

## 2. Key Decisions

| Topic | Choice | Status |
|---|---|---|
| Backend & database | Laravel (latest stable, PHP 8.3+) + PostgreSQL 16 | Decided |
| Build order | Backend first (Actions + Pest tests against PostgreSQL) | Decided |
| Frontend | Inertia.js + React + Tailwind CSS (Laravel React starter kit) | Decided |
| Auth & registration | Laravel starter-kit auth; public self-registration disabled | Decided |
| Local dev environment | Windows PHP 8.4/Composer/Node + Docker Compose PostgreSQL 16 only | Decided |
| Tenancy & branches | Multi-tenant single-DB (`tenant_id`), branch-ready (`branch_id`) from day one | Decided |
| First release (MVP) scope | One shop, one branch | Decided |
| Currency & timezone | Pakistan (PKR, stored as whole `paisa`), default timezone `Asia/Karachi`, week starts Monday | Proposed |
| Languages | English (`en`), Roman Urdu (`ur-Latn`), Urdu (`ur`) translation scaffold from day one | Decided |
| Pack-size selling | Sell single piece, partial pack, or full box from one variant stock pool, each with own price & barcode | Decided |
| Catalog | Registered categories; auto-generated editable unique product code per shop | Decided |
| Purchasing | Registered vendors; stock received through draft-to-post GRN | Decided |
| Stock costing | Weighted average cost (stored to 4 decimal places) | Proposed |
| Zero-stock sales | Blocked (with deterministic row locking) | Decided |
| Reports | Sales by day, week, and month (with gross profit for managers/owners) | Decided |
| Customer credit (`udhaar`) | Append-only credit and debit ledger (next release) | Decided |
| Owner portal | Separate platform-owner portal on its own domain & user table (next release) | Decided |
| Tax & FBR integration | Deferred (`tax_paisa` stays `0` until tax & FBR are built together) | Decided / Proposed |

---

## 3. Architecture & Stack

### Tech stack

| Layer | Choice | Notes |
|---|---|---|
| Backend | Laravel (latest stable), PHP 8.3+ | Action-oriented architecture |
| Database | PostgreSQL 16 | Strong transactional & numeric guarantees |
| Frontend | Inertia.js + React + Tailwind CSS + Vite | Official `laravel/react-starter-kit`, snappy POS UI without separate SPA API |
| Authorization | Simple `role` column + Laravel Policies | Upgrade to `spatie/laravel-permission` only if custom per-role toggles are needed |
| Testing | Pest (against real PostgreSQL `pos_testing`) | Never SQLite |
| Code style | Laravel Pint | Enforced locally and in CI |
| CI | GitHub Actions | Runs build, Pint, and Pest against PostgreSQL 16 on `main` and `develop` |
| Local runtime | Windows app + Docker Compose (`compose.yaml`) | `pgsql` container only; Artisan and Vite run on host |

### Request & business-logic flow

```text
Browser (PC) — React pages via Inertia.js
  (Cashier checkout screen + Back-office)
        |
Laravel Application
  Routes -> Controllers (thin) -> Form Requests -> Policies
        -> Action Classes (app/Actions/<Domain>/<VerbNoun>.php)
        -> Eloquent Models (tenant-scoped)
        |
PostgreSQL 16
  tenants, branches, users, catalog, GRN, branch_stock,
  stock_movements, shifts, sales, payments, document_counters
```

```text
app/
  Actions/
    Catalog/
    Purchasing/PostGoodsReceipt.php
    Stock/AdjustStock.php
    Shifts/OpenShift.php, CloseShift.php, RecordCashMovement.php
    Sales/CompleteSale.php
  Models/
  Policies/
  Support/Money.php          # integer paisa <-> display helpers
lang/{en,ur-Latn,ur}/
resources/js/pages/          # React + Inertia pages
database/migrations/
database/seeders/            # demo shop, users, catalog
tests/Feature/               # Pest tests against PostgreSQL
docs/
  ROADMAP.md                 # this master plan
  progress.md                # devflow session log
  features/<slug>/           # per-feature plan, spec, design, tasks, review
```

### Multi-tenancy & branches

- Single application, single PostgreSQL database. Every business table includes `tenant_id`.
- Operational tables (`branch_stock`, `stock_movements`, `shifts`, `sales`, `goods_receipts`, `document_counters`) also include `branch_id`.
- A global query scope restricts every business query to the authenticated user's tenant.
- Unique constraints (e.g., product code, barcode, vendor code) are scoped per `tenant_id`.
- Automated Pest tests must prove one shop can never read or mutate another shop's data.

### Owner portal (Next release)

- Separate admin interface (e.g., `owner.localhost`) with its own user table and login, isolated from shop users.
- Onboards client shops, toggles tenant active/suspended status, and records manual subscription/dues payments (no online payment gateway).

### Localization

- All UI and receipt copy routes through Laravel translation files (`lang/en`, `lang/ur-Latn`, `lang/ur`) from day one.
- Products support an optional `name_ur` field. Full Urdu RTL UI and bilingual receipts follow after MVP.

---

## 4. Roles & Permissions

| Role | Scope | Release |
|---|---|---|
| **Platform owner (us)** | Client shops, tenant status, manual dues ledger | Next (Owner Portal) |
| **Shop owner** | Full access across their shop (all branches, users, settings, catalog, stock, reports) | MVP |
| **Manager** | Assigned branch: categories, products, prices, vendors, GRNs, stock adjustments, higher discounts, cost/profit visibility, branch reports | MVP |
| **Cashier** (any number) | Own shift, sales checkout, receipts, discounts up to allowed limit, own shift summary | MVP |
| **Stock keeper / Accountant / Auditor** | Dedicated stock-only or read/report-only access | Later |

| Action | Cashier | Manager | Shop owner |
|---|:--:|:--:|:--:|
| Make a sale, print/reprint receipt | Yes | Yes | Yes |
| Open & close own shift; record cash in/out | Yes | Yes | Yes |
| Apply discount up to cashier limit | Yes | Yes | Yes |
| Apply discount above cashier limit | No | Yes | Yes |
| Manage categories, products, prices, vendors | No | Yes | Yes |
| Create/post GRN & manual stock adjustments | No | Yes | Yes |
| View unit cost, COGS, and gross profit | No | Yes | Yes |
| View sales reports | Own shift | Own branch | All branches |
| Manage users, roles, branches, and settings | No | No | Yes |
| Void & refund (next release) | No | Yes | Yes |

There is no public user registration. Platform owners provision new shops and their owner account; shop owners manage staff accounts.

---

## 5. Domain Design

### 5.1 Catalog & pack-size selling

- **Category:** Registered once; optional `parent_id` for sub-categories.
- **Unit:** Standard base units (`pcs`, `kg`, `g`, `l`, `dozen`) with `allows_decimal` flag.
- **Product:** Unique per-shop `code` (auto-generated, editable), `name`, optional `name_ur`, `category_id`, `track_stock`, `is_active`.
- **Variant:** The stocked item. Holds the base `unit_id` and `reorder_level`. Simple products have one `"Default"` variant. (Example: a 1 L bottle and 5 L tin of oil are two variants counted in `pcs`; loose oil is a variant counted in `l`.)
- **Pack size (`variant_packs`):** A sellable packaging of a variant with its own `base_quantity`, `price_paisa`, and optional `barcode`.

Stock is always tracked in the variant's base unit:

| Sell as | Base quantity | Price (example) |
|---|---:|---:|
| 1 pencil | 1 | Rs 15 |
| Half pack | 12 | Rs 170 |
| Box | 24 | Rs 320 |

Selling 1 box from 100 pencils deducts 24 and leaves 76 pencils.

### 5.2 Purchasing, GRN & weighted average cost

1. Select vendor and branch; enter `vendor_invoice_no` and `received_on`.
2. Add lines: variant, pack size, quantity, unit cost.
3. Save as `draft` and review.
4. Post atomically in one transaction: assign gap-free `grn_no`, increment `branch_stock.quantity`, write `stock_movements`, and recalculate `branch_stock.average_cost`. Posted GRNs are immutable.

**Weighted average cost** (stored with 4 decimal places):

| Stage | Quantity | Cost per piece |
|---|---:|---:|
| Existing stock | 100 | Rs 10.0000 |
| New GRN | 48 | Rs 12.0000 |
| Resulting stock | 148 | Rs 10.6486 (Rs 10.65) |

If existing stock is `0`, `average_cost` becomes the new GRN unit cost.

### 5.3 Selling: shifts, checkout & reports

- **Shifts:** Cashier opens a shift with `opening_cash_paisa` (max one open shift per cashier). Mid-shift drawer events (`cash_movements`) require direction (`in` / `out`), amount, and reason. Every sale belongs to an open shift.
- **Expected cash (MVP):** `opening_cash + cash_sales + cash_in - cash_out`. (Next release adds cash refunds and `udhaar` cash collections.)
- **Checkout (`CompleteSale`):**
  1. Client submits pack IDs, quantities, line discounts, payment, and a unique `idempotency_key`.
  2. Repeat submission with an existing `idempotency_key` returns the original receipt.
  3. Server loads pack prices and calculates all subtotals, discounts, totals, and change itself (never trusts client totals).
  4. Inside one database transaction: lock `branch_stock` rows in deterministic order (`variant_id ASC` via `lockForUpdate`), sum required base quantities across all cart lines sharing a variant, block if stock is insufficient, write `sales`, `sale_items` (with name/pack/price/cost snapshots), `payments`, negative `stock_movements`, update `branch_stock`, and assign gap-free `receipt_no` from locked `document_counters`.
- **Sales reports:** Day, week (Monday start), and month buckets in branch timezone (`Asia/Karachi`): sale count, gross/net totals, discounts, cashier & branch breakdowns, plus COGS and gross profit for managers and shop owners.

### 5.4 Customer credit (`Udhaar`) — Next release

- Customers have phone, address, and a configurable credit limit.
- Append-only ledger records debits (credit sales) and credits (payments received); current balance is computed from ledger rows.
- Credit sales exceeding the customer's limit require manager approval.

---

## 6. Data Model (First Release)

Every table has `id` and timestamps (`created_at`, `updated_at`). Business tables include `tenant_id` with foreign keys and indexes.

| Table | Main columns |
|---|---|
| `tenants` | `name`, `status`, `cashier_max_discount_bps` |
| `branches` | `tenant_id`, `name`, `address`, `timezone`, receipt header/footer |
| `users` | `tenant_id`, `branch_id` (nullable for owner), `name`, `email`, `password`, `role`, `is_active` |
| `categories` | `tenant_id`, `name`, `parent_id` |
| `units` | `tenant_id`, `code`, `name`, `allows_decimal` |
| `products` | `tenant_id`, `code`, `name`, `name_ur`, `category_id`, `track_stock`, `is_active` |
| `product_variants` | `tenant_id`, `product_id`, `name`, `unit_id`, `reorder_level` `numeric(12,3)`, `is_active` |
| `variant_packs` | `tenant_id`, `variant_id`, `name`, `base_quantity` `numeric(12,3)`, `price_paisa`, `barcode`, `is_active` |
| `vendors` | `tenant_id`, `code`, `name`, `phone`, `address`, `is_active` |
| `goods_receipts` | `tenant_id`, `branch_id`, `grn_no`, `vendor_id`, `vendor_invoice_no`, `received_on`, `status`, `posted_by`, `posted_at` |
| `goods_receipt_items` | `tenant_id`, `goods_receipt_id`, `variant_id`, `variant_pack_id`, `quantity` `numeric(12,3)`, `base_quantity_per_pack` `numeric(12,3)`, `unit_cost` `numeric(14,4)`, `line_total_paisa` |
| `branch_stock` | `tenant_id`, `branch_id`, `variant_id`, `quantity` `numeric(12,3)`, `average_cost` `numeric(14,4)` |
| `stock_movements` | `tenant_id`, `branch_id`, `variant_id`, `type`, `quantity` `numeric(12,3)`, `reference_type`, `reference_id`, `user_id`, `note` |
| `shifts` | `tenant_id`, `branch_id`, `user_id`, `closed_by`, `opened_at`, `closed_at`, `opening_cash_paisa`, `expected_cash_paisa`, `counted_cash_paisa`, `note` |
| `cash_movements` | `tenant_id`, `shift_id`, `direction`, `amount_paisa`, `reason`, `user_id` |
| `sales` | `tenant_id`, `branch_id`, `shift_id`, `user_id`, `receipt_no`, `subtotal_paisa`, `discount_paisa`, `tax_paisa`, `rounding_paisa`, `total_paisa`, `idempotency_key`, `request_fingerprint` |
| `sale_items` | `tenant_id`, `sale_id`, `variant_id`, `variant_pack_id`, `product_name`, `variant_name`, `pack_name`, `base_quantity_per_pack` `numeric(12,3)`, `quantity` `numeric(12,3)`, `unit_price_paisa`, `unit_cost` `numeric(14,4)`, `discount_paisa`, `tax_paisa`, `line_total_paisa` |
| `payments` | `tenant_id`, `sale_id`, `method`, `amount_paisa`, `tendered_paisa`, `change_paisa` |
| `document_counters` | `tenant_id`, `branch_id`, `type`, `last_number` |

`tax_paisa` remains `0` until tax support is built.

---

## 7. Core Non-Negotiable Rules

1. **Exact money & quantities:** Store money as whole integer paisa (`*_paisa`), unit/average costs to 4 decimals (`numeric(14,4)`), and quantities as exact decimals (`numeric(12,3)`). Never use floats.
2. **Strict immutability:** Posted sales, posted GRNs, and `stock_movements` rows are never edited or deleted. Corrections use explicit reversing entries.
3. **Sale snapshots:** `sale_items` snapshots product name, variant name, pack name, `base_quantity_per_pack`, `unit_price_paisa`, and `unit_cost` at sale time.
4. **Stock is a ledger:** Every stock balance change writes a `stock_movements` row in the same database transaction as `branch_stock`.
5. **All-or-nothing transactions:** Sales and GRNs commit completely or roll back completely.
6. **Deterministic locking:** Lock `branch_stock` rows in `variant_id ASC` order (`lockForUpdate`) and sum multi-pack quantities for the same variant before checking stock.
7. **Zero-stock protection:** Block sales when available branch stock is insufficient.
8. **Gap-free numbering:** Generate receipt and GRN numbers from locked `document_counters` rows per branch inside the transaction.
9. **Double-submit protection:** Require an `idempotency_key` on checkout; retries return the original receipt.
10. **Server authority:** Never trust client-submitted prices or totals; compute everything server-side.
11. **Attribution & access:** Record actor (`user_id` / `posted_by`) and timestamp on all sensitive actions; keep public self-registration disabled.
12. **Public repo safety:** Never commit `.env`, secrets, keys, or real shop/customer data.

---

## 8. Feature Scope by Release

### 8.1 First Release (MVP — 1 shop, 1 branch)
- **Shops, Branches & RBAC:** Tenant & branch setup (timezone, receipt headers/footers), staff user management, roles (`shop_owner`, `manager`, `cashier`), policies, tenant isolation tests.
- **Catalog & Pack Sizes:** Categories & sub-categories, units of measure, products (auto-generated editable code, English + optional Urdu name), variants, pack sizes with per-pack prices and barcodes.
- **Purchasing & GRN:** Vendor directory, draft-to-post GRN workflow, weighted average cost recalculation, immutable posted GRNs with sequential `grn_no`.
- **Inventory & Stock:** Per-branch `branch_stock`, immutable `stock_movements` ledger, manual stock adjustments with mandatory notes, zero-stock blocking.
- **Shifts & Cash Drawer:** Shift open/close lifecycle (one open shift per cashier), mid-shift cash-in / cash-out with reason, expected vs. counted cash reconciliation.
- **Checkout & Receipts:** Fast cash checkout (USB keyboard-wedge barcode scan, search, pack selection, line discounts, tendered/change), server-side totals, idempotency key, 80 mm print-friendly receipts, receipt history & reprint.
- **Sales & Profit Reports:** Daily, weekly, and monthly sales reports by branch and cashier, with COGS and gross profit restricted to managers and owners.

### 8.2 Next Release
- **Voids & Refunds:** Manager-approved voids and partial/full refunds with mandatory reason, stock reversal, shift/payment tracking, and sold-quantity validation.
- **Vendor Returns:** Return damaged/expired/excess stock to suppliers with ledger deductions and reference numbers.
- **Customer Profiles & `Udhaar` Ledger:** Customer directory, credit limits, append-only debit/credit ledger, live balances, printable statements, manager override above credit limit.
- **Order-Level Discounts & Manager Override:** Proportional line distribution (remainder on last line) plus manager PIN/credential override for above-limit discounts or voids.
- **Additional Payment Methods & Split Payments:** Card, bank transfer (IBFT/Raast), mobile wallets (JazzCash/EasyPaisa), and split tenders on a single receipt.
- **Checkout Productivity & Exports:** Hold/resume cart, keyboard-first checkout shortcuts, CSV/PDF report exports.
- **Platform Owner Portal:** Separate domain & login to manage client tenants and manual dues records.

### 8.3 Extended & Future
- **Checkout & Engagement:** Promotions/BOGO/bundles/tiered pricing, loyalty points, gift cards/store credit, WhatsApp/SMS/email digital receipts, customer-facing display.
- **Inventory & Supply Chain:** Cycle counts/stocktaking, multi-branch operations & inter-branch transfers, Purchase Orders (PO -> GRN), batch & expiry (FEFO), barcode/shelf label printing, low-stock alerts & reorder suggestions, CSV/Excel bulk catalog import.
- **Accounting & Compliance:** Shop expenses & net profit, vendor payables ledger, tax engine & FBR POS integration (QR invoices), executive analytics dashboard.
- **Hardware & Offline:** Direct ESC/POS thermal printing & cash drawer kick, weighing scale barcode/input integration, offline-capable checkout with sync, tablet/touch layout, multi-register/terminal tracking.
- **Administration & Localization:** Full Urdu RTL UI & Roman Urdu screens, bilingual receipts, audit log UI & exports, specialized roles (`stock_keeper`, `accountant`, `auditor`), automated `pg_dump` backups with restore verification, custom receipt branding/logo.

---

## 9. Build Phases

Dates are intentionally omitted until weekly hours per developer are fixed. Every phase is tracked via `docs/features/<slug>/` and verified with Pest against PostgreSQL.

### Phase 0 — Foundation (`phase-0-foundation`)
*Goal: Fresh clone runs with local PHP/Node and Docker PostgreSQL; CI is green.*
- [x] Local PHP/Node app with Docker PostgreSQL (`compose.yaml`, `postgres:16-alpine` with `pos` + `pos_testing`)
- [x] Latest Laravel + React starter kit (`laravel/react-starter-kit`), Pest, Laravel Pint
- [x] PostgreSQL configured for app & Pest (never SQLite); `Asia/Karachi` default timezone
- [x] Public self-registration disabled in backend & UI, verified by Pest
- [x] Baseline translation files (`lang/{en,ur-Latn,ur}/messages.php`) & `app/{Actions,Policies,Support}` placeholders
- [x] GitHub Actions CI (PostgreSQL 16 + `npm run build` + Pint + Pest) & updated `README.md`
- **Done when:** Fresh clone runs on Windows with Docker PostgreSQL; migrations + Vite build + Pint + Pest pass, and CI is green.

### Phase 1 — Shops, Branches & Access (`phase-1-tenancy-access`)
*Goal: Multi-tenant isolation and RBAC proven by tests.*
- [x] `tenants`, `branches`, and tenant/branch/role columns on `users`
- [x] Global tenant query scope + tenant resolution middleware
- [x] Role policies (`shop_owner`, `manager`, `cashier`) & staff management actions
- [x] Seeded demo shop, branch, owner, manager, and cashier accounts
- **Done when:** Feature tests prove strict cross-tenant isolation and role boundaries.

### Phase 2 — Catalog & Vendors (`phase-2-catalog-vendors`)
*Goal: Register categories, units, products, variants, pack sizes, barcodes, and vendors.*
- [x] `categories`, `units`, `products`, `product_variants`, `variant_packs`, `vendors` migrations & models
- [x] Per-tenant uniqueness rules (product code, barcode, vendor code) and auto-generated editable codes
- [x] CRUD actions & policies (manager/owner only)
- **Done when:** The pencil example (piece / half-pack / box with distinct prices & barcodes) and vendor directory pass feature tests.

### Phase 3 — Stock & GRN (`phase-3-stock-grn`)
*Goal: Receive stock via GRN, track immutable ledger, and calculate weighted average cost.*
- [x] `goods_receipts`, `goods_receipt_items`, `branch_stock`, `stock_movements`, `document_counters`
- [x] Draft GRN creation/editing and atomic `PostGoodsReceipt` action (gap-free `grn_no`, stock increment, ledger rows, 4-decimal weighted average cost)
- [x] `AdjustStock` manual adjustment action (with mandatory note) & immutability enforcement on posted GRNs
- **Done when:** Posting a GRN and adjusting stock update balances, ledger, and weighted average cost accurately in tests.

### Phase 4 — Shifts & Checkout (`phase-4a-shifts`, `phase-4b-checkout`)
*Goal: Open shifts, record drawer movements, complete cash sales atomically with idempotency.*
- [x] `shifts`, `cash_movements` (`phase-4a-shifts`)
- [x] `OpenShift`, `RecordCashMovement`, `CloseShift` (expected cash reconciliation with `CalculateShiftCashSales` seam, max one open shift per cashier)
- [x] `sales`, `sale_items`, `payments` (`phase-4b-checkout`)
- [x] `CompleteSale` action (server-side pricing/totals, line discount limits, deterministic `lockForUpdate`, multi-pack same-variant stock check, zero-stock block, snapshots, gap-free `receipt_no`, `idempotency_key`, and wiring cash sales into `CloseShift`)
- **Done when:** Pest tests prove money math, multi-pack stock deduction, zero-stock blocking, concurrency locking, idempotency, and shift reconciliation.

### Phase 5 — Reports (`phase-5-reports`)
*Goal: Accurate day, week, and month sales & profit summaries.*
- [x] Daily, weekly (Monday start), and monthly sales report queries respecting branch timezone (`Asia/Karachi`)
- [x] Per-cashier and per-branch breakdowns; COGS & gross profit hidden from cashiers
- **Done when:** Report totals and profit figures match seeded multi-day sales in feature tests.

### Phase 6 — MVP Screens (`phase-6a..6e`)
*Goal: Usable PC-first React + Inertia UI for all Phase 1–5 backend flows.*
- [x] `phase-6a-shell-admin`: Design system (`docs/ui-system.md`), Warm Zinc + Emerald compact `shadcn` shell, safe Inertia shared props, role-scoped Dashboard, Login/Welcome polish, Shop Settings, Branches, and Staff screens
- [x] `phase-6b-catalog-vendors`: Categories, units, products/variants/pack sizes, and vendors screens
- [x] `phase-6c-stock-grn`: Draft/post GRN, branch stock, manual adjustments, and stock movement ledger screens
- [x] `phase-6d-shifts-checkout`: Shift open/close/cash movements, fast keyboard-wedge barcode checkout, 80 mm printable receipt + reprint
- [ ] `phase-6e-reports-backup`: Daily/weekly/monthly sales & profit reports UI + local PostgreSQL `pg_dump`/restore drill
- **Done when:** A full pretend shop day works end-to-end in the browser and backup/restore succeeds.

---

## 10. Hardware & Deployment

- **Barcode scanner:** Standard USB keyboard-wedge scanners work directly via focused checkout inputs without drivers.
- **Receipts:** 80 mm print-friendly CSS layout via browser print dialog in MVP; direct ESC/POS printing comes later.
- **Local / shop deployment:** Development runs PHP/Node on Windows with PostgreSQL in Docker (zero cost). For an initial single shop, run on one shop PC with LAN browser access and mandatory scheduled `pg_dump` backups to external storage before real use.
- **Cost risk:** Hosted multi-shop SaaS with a custom domain (and owner portal subdomain) requires paid hosting and a domain before real multi-tenant clients onboard; decide hosting budget before onboarding external clients.

---

## 11. Team Workflow & Devflow

- `main` is protected (PRs only); `develop` is the integration branch (recommended: protect `develop` too).
- Branch from `develop` as `feature/<short-name>` or `docs/<short-name>`. Keep PRs small and run Pest + Pint before opening a PR.
- Track new slices with **DevFlow v2** (see `CLAUDE.md`):
  - Session state: `docs/progress.md`
  - Per-slice file: `docs/features/<slug>.md` containing tier, design, acceptance criteria, tasks, and audit. Earlier feature folders remain as history.
- **Suggested work split:** Agree on table schemas and Action contracts before building screens; split backend Actions/tests and React screens per phase or issue to minimize merge conflicts.

---

## 12. Risks to Watch

| Risk | Mitigation |
|---|---|
| Cross-tenant data leaks | `tenant_id` on every business table, global query scope, per-tenant unique constraints, mandatory isolation tests |
| Money / costing rounding bugs | Whole integer `*_paisa`, 4-decimal costs, `Money` helper, awkward-number Pest tests |
| Overselling or double sales | Single DB transaction, `lockForUpdate` ordered by `variant_id`, multi-pack aggregation, `idempotency_key` |
| Scope creep | Defer anything outside the active phase into Next Release or Extended & Future |
| Environment drift between machines | Shared PostgreSQL Compose service, local setup docs, migrations, and seeders — never share database dumps |
| Public repo secret leaks | `.env` gitignored, clean `.env.example`, no real shop data in seeders or commits |

---

## 13. Open Questions

1. **MVP corrections without void/vendor return:** Without void or vendor return in MVP, a wrong sale or GRN can only be corrected via stock adjustment (which does not fix sales totals or average cost). Acceptable for MVP, or move void & vendor return into MVP?
2. **`Udhaar` timing:** Keep customer credit in Next Release, or pull into MVP?
3. **Vendor credit:** Do target shops buy from vendors on credit (requiring a vendor payables ledger)?
4. **Expiry / batches:** Do initial target shops require expiry dates or batch tracking?
5. **Owner portal scope:** Confirm manual dues tracking only (no online payment gateway).
6. **Shop onboarding:** Confirm platform owners create new shops manually (no self-serve shop signup).
7. **First target shop type:** Grocery/general store, stationery, pharmacy, clothing, or café? (Drives weighted items, variants, expiry, and FBR requirements.)

---

## 14. Decision Log

| Date | Decision | Who |
|---|---|---|
| 2026-11-17 | Laravel + PostgreSQL, web app, PC first, zero-budget local dev, block zero-stock sales, decimal quantities & variants, likely Pakistan (PKR) | Team |
| 2026-11-27 | Multi-tenant + branches from start, Inertia + React (replacing Vue), backend-first Actions, pack sizes, GRN + shifts in MVP, `_paisa` naming, weighted average cost, tax deferred, public registration disabled | Proposed (Hashim) |
| 2026-12-15 | Consolidated Architecture, Features, Proposed Plan, and Roadmap into `docs/ROADMAP.md`; adopted Docker Compose for local dev and devflow (`CLAUDE.md`, `docs/progress.md`, `docs/features/<slug>/`) | Hashim |
| 2026-12-15 | Added `is_active` to `vendors` (soft deactivation without hard deletes) and introduced `App\Support\Money` in Phase 2 alongside `variant_packs.price_paisa` | Hashim |
| 2026-12-15 | Added `tenant_id` to `goods_receipt_items` (composite FKs and fail-closed `BelongsToTenant`), adopted per-pack 4-decimal GRN `unit_cost`, and enforced posted-GRN and `stock_movements` immutability with PostgreSQL triggers | Hashim |
| 2026-12-16 | Split Phase 4 into `phase-4a-shifts` and `phase-4b-checkout`; added `closed_by` to `shifts` (supporting supervisor drawer movements and close attribution), enforced one-open-shift-per-user via partial unique index, and enforced shift and `cash_movements` immutability with PostgreSQL triggers | Hashim |
| 2026-12-16 | Added `cashier_max_discount_bps` (`0..10000`, default `500`) on `tenants`, `tenant_id` on `sale_items`, `request_fingerprint` (`char(64)`) on `sales` for strict idempotency payload verification, per-base-unit `sale_items.unit_cost` snapshots, and PostgreSQL immutability/`FOR SHARE` open-shift triggers on `sales`, `sale_items`, and `payments` | Hashim |
| 2026-12-16 | Implemented Phase 5 reporting via a single atomic PostgreSQL `GROUPING SETS` query with double-`AT TIME ZONE` branch-local bucketing, per-line half-up paisa COGS, gross profit `(subtotal - discount) - cogs`, dense zero-filled period series (years `1900..9998`), and full SQL/DTO omission of cost/profit fields for cashiers | Hashim |
| 2026-12-17 | Split Phase 6 into vertical slices `phase-6a-shell-admin` through `phase-6e-reports-backup`; locked compact `shadcn` Warm Zinc + Emerald design tokens in `docs/ui-system.md` (220px/52px inset sidebar, 48px header, 440px CRUD Sheet drawers), refactored `HandleInertiaRequests` to explicit allowlist projections, and shipped `phase-6a-shell-admin` (Dashboard, Shop Settings, Branches, Staff) | Hashim |
| 2026-12-17 | Shipped `phase-6b-catalog-vendors` (`Inventory` nav group, Categories hierarchy, Units, paginated Products index with barcode/Urdu search, Product detail Variants & Pack Sizes workspace with float-free `price_pkr` -> `price_paisa` & `scopeBindings()`, and Vendors directory with `cashier` 403) | Hashim |
| 2026-12-18 | Switched local development to Windows PHP/Node with Docker Compose reserved for PostgreSQL; adopted DevFlow v2 single-file slice plans. | Hashim |
| 2026-12-18 | Shipped Phase 6C stock screens using Phase 3 GRN and adjustment Actions, branch-scoped stock and movement reads, exact string quantity/cost input, and immutable posted detail. | Hashim |
| 2026-12-21 | Shipped Phase 6D POS screens using Phase 2/4A/4B Actions with PKR string Form Requests, JSON barcode/search lookups, client UUID idempotency lifecycle, branch-timezone sales date filter, 80 mm thermal print CSS, and zero cost/profit projection. | Hashim |
