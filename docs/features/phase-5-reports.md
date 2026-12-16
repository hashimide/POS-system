# Phase 5 — Sales & Profit Reports

- **Slug:** phase-5-reports
- **Tier:** Risky (chosen by user)
- **Tier reason:** Financial/costing aggregation math (net sales, discounts, 4-decimal COGS -> half-up paisa, gross profit without floats), PostgreSQL branch-timezone calendar bucketing, and strict role/tenant/branch access boundaries (cashiers scoped to own shift with COGS/gross profit hidden).
- **Status:** shipped
- **Created:** 2026-12-16
- **Decisions log:**
  - 2026-12-16: User confirmed tier `Risky` for single vertical slice `phase-5-reports`.
  - 2026-12-16: User approved plan; started build on `feature/phase-5-reports`.

## Context & Verified Facts
- `config/app.php:68` & `config/database.php:85-98`: Laravel app timezone defaults to `Asia/Karachi` (`APP_TIMEZONE`), while the `pgsql` connection sets no session timezone (Postgres container defaults to UTC).
- `database/migrations/2026_12_16_000019_create_sales_table.php:15-40`: `sales` stores `created_at` as `timestamp without time zone` (written by Eloquent in `config('app.timezone')`), whole integer `bigint` columns `subtotal_paisa`, `discount_paisa`, `tax_paisa` (0), `rounding_paisa` (0), `total_paisa` (`= subtotal - discount + tax + rounding`), composite FKs to `branches`, `shifts`, `users`, and composite indexes `(tenant_id, branch_id, created_at)`, `(tenant_id, shift_id, created_at)`, `(tenant_id, user_id, created_at)`.
- `database/migrations/2026_12_16_000020_create_sale_items_table.php:15-38` & `app/Actions/Sales/CompleteSale.php:203,352-375`: `sale_items` snapshots `base_quantity_per_pack` (`numeric(12,3)`), `quantity` (`numeric(12,3)`, with `quantity * base_quantity_per_pack` exact to 3 decimals), `unit_cost` (`numeric(14,4)` per-base-unit PKR cost; `'0.0000'` when `products.track_stock = false`), and `line_total_paisa`, indexed on `(tenant_id, sale_id, id)`.
- `database/migrations/2026_12_15_000002_create_branches_table.php:19` & `app/Actions/Branches/{CreateBranch,UpdateBranch}.php`: `branches.timezone` is a validated IANA timezone string defaulting to `Asia/Karachi`.
- `app/Enums/UserRole.php:46-64` & `app/Models/User.php:137-254`: `shop_owner` has `canViewAllBranchReports` + `canViewBranchReports` + `canViewCostsAndProfit`; `manager` has `canViewBranchReports` + `canViewCostsAndProfit` (assigned branch only); `cashier` has none of those three (`canSell` and `canManageOwnShift` only). `hasActiveAccess()` gates both user `is_active` and tenant `active` status.
- `app/Policies/SalePolicy.php` & `app/Policies/ShiftPolicy.php`: `SalePolicy` handles `viewAny`, `view`, `create`, `viewCost`, `update`, `delete`; `ShiftPolicy::view` restricts cashiers to their own shifts in their assigned branch.
- `app/Support/Money.php`, `app/Support/Cost.php`, `app/Support/Quantity.php`: float-free BCMath helpers already exist (`parseWholePaisa`, `addExact`, `subtractExact`, `subtractPaisa`, `Cost::lineTotalPaisa` half-up).
- `lang/{en,ur-Latn,ur}/messages.php`: 68 keys with strict 3-locale parity enforced by `LocalizationScaffoldTest`.
- Settled constraints (`CLAUDE.md`, `docs/ROADMAP.md` §2/§4/§5.3/§7/§9): integer paisa, zero floats, Monday week start, `Asia/Karachi` default timezone, COGS/gross profit hidden from cashiers, cashiers restricted to own shift sales reports, backend-first Actions + PostgreSQL 16 Pest tests.

## Decisions (open choices only)
- **PostgreSQL timezone conversion**: chose double `AT TIME ZONE` (first interpreting naive `sales.created_at` in `config('app.timezone')` to get the exact instant, then converting that instant to `branches.timezone`) over single `AT TIME ZONE` or PHP post-bucketing because `created_at` is `timestamp without time zone` stored in `APP_TIMEZONE` while Postgres session timezone is UTC; double conversion is immune to session timezone drift, handles mixed multi-branch timezones accurately, and uses a bounded `created_at` range pre-filter for index scans.
- **Multi-branch consolidated timezone semantics**: chose per-branch local calendar bucketing (`branches.timezone` per sale) over forcing a single tenant timezone so that summing individual single-branch reports for a date range always reconciles 100% with the owner's all-branch report for the same dates.
- **COGS rounding point**: chose per-line round half-up to whole integer paisa (on `quantity * base_quantity_per_pack * unit_cost * 100` in exact Postgres `numeric`) summed per sale before rollups, over rounding after group summation, because it matches `Cost::lineTotalPaisa` and guarantees exact additivity (`SUM(periods) === SUM(branches) === SUM(cashiers) === summary` with zero 1-paisa drift).
- **Gross profit formula**: chose `(subtotal_paisa - discount_paisa) - cogs_paisa` (net revenue excluding tax minus COGS) over `total_paisa - cogs_paisa`; identical in MVP (`tax_paisa = 0`, `rounding_paisa = 0`) and remains accounting-correct when FBR tax is added later. Negative profit on heavily discounted sales is allowed.
- **Single-snapshot aggregation**: chose one SQL query using a per-sale COGS CTE (omitted entirely for cashiers) + `GROUP BY GROUPING SETS` (period, branch, cashier, grand total) over multiple sequential queries to guarantee atomic MVCC snapshot consistency across all four report sections and eliminate join fan-out between `sales` and `sale_items`.
- **Period bucketing density & span guard**: chose dense chronologically ordered period rows (zero-filling empty calendar days/weeks/months in PHP) with a max date span cap (366 days for daily, 1,827 days for weekly/monthly) over sparse rows or unbounded ranges, so Phase 6 charts/tables get gap-free series without DoS risk. Branch and cashier breakdowns remain sparse (only entities with sales in scope).
- **Cashier report scope & profit hiding**: chose strict `ROADMAP.md` §4 enforcement — cashiers must supply an own `shift_id` (omitting `shift_id` or supplying another cashier's shift returns 403), SQL skips `sale_items` completely, DTO cost/profit properties stay `null`, and `toArray()` omits `cogs_paisa` and `gross_profit_paisa` keys entirely so cost data cannot leak to Inertia/JSON in Phase 6.
- **Policy home**: chose extending `SalePolicy` (`viewReport`, `viewProfitReport`) over registering a separate non-model policy so Laravel auto-discovery works without extra service-provider wiring.
- **No schema migration**: chose no new migration over adding `(tenant_id, created_at)` on `sales` because resolving in-scope `branch_id`s up front lets every query hit existing `sales_tenant_branch_created_at_index`, `sales_tenant_shift_created_at_index`, or `sales_tenant_user_created_at_index` cleanly.

## Architecture & Data Design
### Data model & constraints
- **No schema changes** to existing tables.
- **Enum (`app/Enums/SalesReportPeriod.php`)**: string-backed enum with cases `Daily` (`daily`), `Weekly` (`weekly`), `Monthly` (`monthly`).
- **Readonly DTOs (`app/Data/Reports/`)**:
  - `SalesReportTotals`: `saleCount`, `grossSalesPaisa`, `discountPaisa`, `taxPaisa`, `roundingPaisa`, `netSalesPaisa`, nullable `cogsPaisa`, nullable `grossProfitPaisa`; `toArray()` omits `cogs_paisa` and `gross_profit_paisa` whenever `cogsPaisa` is null.
  - `SalesReportPeriodRow`: `periodStart` (`YYYY-MM-DD`, ISO Monday for weekly, 1st of month for monthly), `periodEnd` (`YYYY-MM-DD`), `totals` (`SalesReportTotals`).
  - `SalesReportBranchRow`: `branchId`, `branchName`, `timezone`, `totals`.
  - `SalesReportCashierRow`: `userId`, `userName`, `totals`.
  - `SalesReport`: `period`, `fromDate`, `toDate`, nullable `timezone` (set when all in-scope branches share one timezone, null if mixed), nullable `branchId`, nullable `cashierId`, nullable `shiftId`, `includesProfit` (`bool`), `summary`, `periods`, `branches`, `cashiers`, plus `toArray()`.
- **Policy (`app/Policies/SalePolicy.php`)**: add `viewReport(User, ?Branch, ?Shift)` and `viewProfitReport(User, ?Branch)` checking `hasActiveAccess()`, tenant ownership, branch access, and role rules.
- **Localization (`lang/{en,ur-Latn,ur}/messages.php`)**: add 7 keys with 3-locale parity — `report_period_invalid`, `report_date_invalid`, `report_date_range_invalid`, `report_date_range_too_large`, `invalid_cashier_for_tenant`, `invalid_shift_for_branch`, `report_total_overflow` (reusing `invalid_branch_for_tenant`, `invalid_shift_for_tenant`).

### Migrations (in order)
- None required (existing composite indexes on `sales` and `sale_items` cover all report access paths).

### Access matrix
| Resource | Operation | Allowed roles & row scope | Denied |
|---|---|---|---|
| Sales Report (`SalePolicy::viewReport`) | Generate report (all branches / filtered branch, cashier, shift) | `shop_owner`: all branches of own tenant (including inactive branches and deactivated staff's historical sales) | Cross-tenant IDs (422), inactive user / suspended tenant (403) |
| Sales Report (`SalePolicy::viewReport`) | Generate report (own branch / filtered cashier, shift) | `manager`: strictly own assigned `branch_id`; optional `shift_id` or `cashier_id` within own branch (or tenant owner who sold in that branch) | Other branch's `branch_id`, `shift_id`, or `cashier_id` (403); cross-tenant IDs (422) |
| Sales Report (`SalePolicy::viewReport`) | Generate own-shift sales report | `cashier`: strictly requires own `shift_id` in own assigned branch; query also locks `sales.user_id` and `sales.branch_id` | Omitted `shift_id`, other cashier's shift/user, or other branch (403); cross-tenant IDs (422) |
| Profit & COGS (`SalePolicy::viewProfitReport`) | Include `cogs_paisa` and `gross_profit_paisa` | `shop_owner` (all tenant branches), `manager` (own assigned branch) | `cashier` always denied (SQL never joins `sale_items`, fields null on DTO, keys omitted from `toArray()`) |

### Actions / Endpoints
- **`App\Actions\Reports\GenerateSalesReport::execute(User $actor, array $input): SalesReport`** (read-only Action; no HTTP controller in Phase 5).
- **Inputs**: required `period` (`daily`|`weekly`|`monthly`), required `from_date` (`YYYY-MM-DD`), required `to_date` (`YYYY-MM-DD`, inclusive); optional nullable positive integers `branch_id`, `cashier_id`, `shift_id`.
- **Authorization & resolution**:
  1. Early active-access check (`Gate::forUser($actor)->authorize('viewAny', Sale::class)`).
  2. Strict input parsing (reject bool/float IDs, invalid calendar dates like `2026-02-30`, `from_date > to_date`, and spans > 366 days daily / > 1,827 days weekly or monthly with 422).
  3. Inside `TenantContext::runFor($actor->tenant_id, ...)`, reload `$freshActor` with `tenant`, re-verify active access, resolve optional `branch_id`/`shift_id`/`cashier_id` within tenant (missing or cross-tenant -> 422), authorize `SalePolicy::viewReport` and cashier/manager `cashier_id` scope (403 on unauthorized access or cashier without `shift_id`), and reject contradictory `branch_id` vs `shift.branch_id` (422).
- **Server-computed output**: `includesProfit` via `SalePolicy::viewProfitReport`; single atomic `GROUPING SETS` query over `sales` (joined to `branches`, `users`, and conditionally 1:1 to pre-aggregated per-sale COGS) returning exact `::text` sums parsed via `Money::parseWholePaisa` / `Money::subtractPaisa`; dense zero-filled `periods` ordered chronologically ascending; `branches` ordered by `branch_name ASC, branch_id ASC`; `cashiers` ordered by `user_name ASC, user_id ASC`.

### State flow, locking & failure paths
- **Read-only consistency**: no row locks or writes; single SQL statement executes under one PostgreSQL MVCC snapshot so `summary`, `periods`, `branches`, and `cashiers` never drift under concurrent checkouts.
- **Timezone windowing**: compute conservative `created_at` pre-filter bounds in `config('app.timezone')` across in-scope branches (±2h DST margin) for index range scans, then enforce exact half-open per-branch local bounds `[from_date 00:00:00, (to_date + 1 day) 00:00:00)` and `date_trunc('day'|'week'|'month', local_ts)` on double-`AT TIME ZONE` local timestamps.
- **Failure paths**: 403 (`AuthorizationException`) for inactive user, suspended tenant, manager probing another branch/shift/staff, cashier omitting `shift_id` or probing another cashier/shift/branch; 422 (`ValidationException`) for bad period/date/range/span, non-int IDs, nonexistent/cross-tenant IDs, mismatched `branch_id`+`shift_id`, or 64-bit paisa total overflow; empty in-scope branches or zero matching sales return zeroed `summary`, zero-filled `periods`, and empty `branches`/`cashiers`.

## Out of scope
- HTTP controllers, Form Requests, routes, and Inertia/React report UI screens (deferred to Phase 6 `phase-6-mvp-screens`).
- CSV/PDF exports, product/category/payment-method breakdowns, voids/refunds, shop expenses, and net profit (Next Release / Extended).
- Schema changes or new database migrations.

## Acceptance criteria
- [x] AC1: Daily, weekly (ISO Monday start), and monthly reports bucket multi-day seeded sales accurately in each branch's timezone (`Asia/Karachi` and non-Karachi branches across midnight, Sunday-to-Monday, and month-end boundaries), independent of PostgreSQL session timezone, and zero-fill empty calendar periods while rejecting invalid dates, inverted ranges, and oversized spans with 422.
- [x] AC2: Summary, period buckets, branch breakdown, and cashier breakdown reconcile identically (`SUM(periods) === SUM(branches) === SUM(cashiers) === summary`) for multi-item sales (no join fan-out) and historical sales on inactive branches or deactivated staff.
- [x] AC3: COGS and gross profit use float-free exact per-line half-up rounding matching `Cost::lineTotalPaisa`, handle decimal pack quantities, 4-decimal weighted average costs, `track_stock = false` items (`0` COGS), and 100%-discounted sales (negative gross profit), and surface 422 on 64-bit overflow.
- [x] AC4: Access control enforces role and tenant boundaries — `shop_owner` sees all own-tenant branches + COGS/profit; `manager` sees only assigned branch + COGS/profit (403 on other branch/shift/branch-staff); `cashier` sees only own shift (403 if `shift_id` omitted or another cashier/shift/branch) with `includesProfit = false`, null DTO profit fields, and `cogs_paisa`/`gross_profit_paisa` keys absent from `toArray()`; cross-tenant filter IDs return 422 and never leak data; inactive users and suspended tenants return 403.
- [x] AC5: All 7 new report validation localization keys exist with strict parity across `en`, `ur-Latn`, and `ur`, and full Pest + Pint gates pass against PostgreSQL 16.

## Ordered tasks (1 commit each)
- [x] 1. Add `SalesReportPeriod` enum and immutable report DTOs with cashier profit-key omission — files: `app/Enums/SalesReportPeriod.php`, `app/Data/Reports/{SalesReportTotals,SalesReportPeriodRow,SalesReportBranchRow,SalesReportCashierRow,SalesReport}.php`, `tests/Unit/Reports/SalesReportDtoTest.php` — covers: AC3, AC4
- [x] 2. Extend `SalePolicy` with `viewReport` and `viewProfitReport` gates and policy tests — files: `app/Policies/SalePolicy.php`, `tests/Feature/Reports/SalesReportPolicyTest.php` — covers: AC4
- [x] 3. Add Phase 5 localization keys and implement `GenerateSalesReport` action with PostgreSQL feature tests — files: `lang/{en,ur-Latn,ur}/messages.php`, `app/Actions/Reports/GenerateSalesReport.php`, `tests/Feature/Reports/GenerateSalesReportTest.php` — covers: AC1, AC2, AC3, AC4, AC5

## Audit Verdict
- **Verdict:** `PASS / MERGE READY` (Round 2, 2026-12-16)
- **Resolved Must-Fix (Round 1 -> commit `bbd787e`):**
  - `[P0]` Bounded report years to `1900..9998` in `GenerateSalesReport::parseDate()` so extreme valid dates (`0001-01-01`, `9999-12-31`) return 422 instead of triggering PHP year-10000 or PostgreSQL year-0000 500 crashes.
  - `[Test]` Added exact even-`.5` paisa half-up tie rounding assertions (`10002.5 -> 10003`, `2.5 -> 3`), mid-week cross-year ISO weekly Monday-start + gap-week test (`2026-01-01` Thu -> `2025-12-29` Mon), empty-result SQL `GROUPING SETS` path on non-empty branches (owner + cashier), and AC4 security edge tests (DB-only stale-actor deactivation, cross-branch owner filter isolation for managers, anti-oracle 403 on own-branch + other-branch shift, and closed-shift cashier reporting).
- **Optional (P2 / Nits, left unimplemented):**
  - COGS-only 64-bit overflow test case where revenue fits in 64-bit int.
  - `parseOptionalPositiveInt` reuses `validation.integer` for `0`/negative ints (matches `CompleteSale`).
  - Optional assertion on `$quietCashierReport->toArray()['periods'][0]` keys and positive boundary smoke test at `1900-01-01` / `9998-12-31`.
- **Full Gate:** Pint PASS (216 files), `tsc --noEmit` PASS, `npm run build` PASS, Pest PASS (349 passed, 3,261 assertions on PostgreSQL 16).
