# Phase 4A — Shifts & Cash Movements

- **Slug:** phase-4a-shifts
- **Tier:** Risky (chosen by user)
- **Tier reason:** New DB tables/FKs/constraints/immutability triggers, tenant/branch RBAC policies, paisa money math, and single-open-shift / close concurrency locking.
- **Status:** shipped
- **Created:** 2026-12-16
- **Decisions log:**
  - 2026-12-16: Split Phase 4 into `phase-4a-shifts` and `phase-4b-checkout` for sharper audit focus and clean PR scope; user confirmed tier `Risky`.
  - 2026-12-16: User approved plan; started build on `feature/phase-4a-shifts`.

## Context & Verified Facts
- `CLAUDE.md:45-56` — Settled rules: whole integer paisa (`*_paisa`), zero floating-point math, strict ledger immutability, server-computed totals, actor/timestamp attribution, each staff member has own login and shift, PostgreSQL 16 only.
- `docs/ROADMAP.md:132-144,188-189,224-225` — All active roles (`shop_owner`, `manager`, `cashier`) can open/close own shifts and record cash in/out; max one open shift per user; expected cash formula is `opening_cash + cash_sales + cash_in - cash_out`; `shifts` and `cash_movements` table columns defined.
- `app/Enums/UserRole.php:61-74` & `app/Models/User.php:96-153` — `hasActiveAccess()`, `belongsToTenant()`, `canAccessBranch()`, `canViewBranchReports()` (owner/manager), and `canManageOwnShift()` (all active roles) already exist; `users` enforces `(role = 'shop_owner' OR branch_id IS NOT NULL)` and `UNIQUE (tenant_id, id)`.
- `app/Models/Branch.php:11-91` & `app/Models/Tenant.php:11-171` — `branches` has `UNIQUE (tenant_id, id)` and `is_active`; `App\Providers\AppServiceProvider` relies on Laravel policy auto-discovery and binds `TenantContext` singleton.
- `app/Support/Money.php:7-128` & `app/Actions/Catalog/CreateVariantPack.php:119-148` — Float-free PKR/paisa utilities exist; integer paisa inputs accept `int` or unsigned digit-only string bounds-checked against `PHP_INT_MAX` (rejecting floats, booleans, decimals, negatives).
- `database/migrations/2026_12_15_000012_create_goods_receipts_table.php:33-74`, `000013:51-130`, `000015:49-68` — Established DB patterns: composite same-tenant FKs with `RESTRICT` delete, trimmed non-empty text CHECKs, state consistency CHECKs, SQLSTATE `55000` PL/pgSQL immutability triggers, and `BEFORE INSERT` parent `FOR SHARE` triggers.
- `app/Actions/Purchasing/PostGoodsReceipt.php:29-31` & `app/Actions/Stock/AdjustStock.php:28-167` — Action conventions: `TenantContext::runFor`, `DB::transaction`, `Gate::forUser`, `withoutTenantScope()` inside locked transactions, default-constructed collaborator injection (`NextDocumentNumber`).
- `lang/en/messages.php:1-52` — 48 translation keys; `LocalizationScaffoldTest` enforces exact key parity across `en`, `ur-Latn`, and `ur`.

## Decisions (open choices only)
- **Close attribution & supervisor override:** Added nullable `closed_by` on `shifts` (required when closed, composite FK to `users`) and allowed same-branch managers and same-tenant shop owners to record drawer cash movements on or close another staff member's open shift, over strictly self-only close, so abandoned or deactivated cashiers' shifts are never trapped open while preserving full actor attribution. Sync `docs/ROADMAP.md` §6 and §14.
- **Open/closed state representation:** Derived shift state from `closed_at IS NULL` (no redundant `status` column), over adding a separate `status` column, matching `docs/ROADMAP.md` §6 and enabling a direct partial unique index.
- **`expected_cash_paisa` signedness:** Allowed signed 64-bit integer for `expected_cash_paisa` (no `>= 0` CHECK) while enforcing `opening_cash_paisa >= 0`, `counted_cash_paisa >= 0`, and `amount_paisa > 0`, over blocking cash-out against live drawer balance, so genuine physical safe drops or payouts never crash shift close if prior cash-ins were missed.
- **Phase 4b `cash_sales` seam:** Injected a small default-constructed collaborator `App\Actions\Shifts\CalculateShiftCashSales` into `CloseShift` (returns exact integer string `'0'` in 4a; wired to `SUM(payments.amount_paisa)` for cash sales in 4b), over hardcoding `0` inside `CloseShift`, matching `PostGoodsReceipt`'s `NextDocumentNumber` pattern and allowing 4a tests to verify full 4-term reconciliation and overflow bounds.
- **Inactive branch handling:** Block inactive branches on `OpenShift` and `RecordCashMovement`, but permit `CloseShift` on an already-open shift if the branch was deactivated mid-shift so open shifts can always be reconciled and closed.
- **Reusable paisa parsing:** Added float-free integer paisa parsing and overflow-checked exact BCMath addition/subtraction helpers to `App\Support\Money` rather than duplicating `parsePricePaisa` across shift actions.

## Architecture & Data Design

### Data model & constraints
- **`shifts` table:**
  - Columns: `id` (bigserial PK), `tenant_id` (not null FK -> `tenants.id` restrict), `branch_id` (not null bigint), `user_id` (not null bigint), `closed_by` (nullable bigint), `opened_at` (not null timestamp), `closed_at` (nullable timestamp), `opening_cash_paisa` (not null bigint), `expected_cash_paisa` (nullable bigint), `counted_cash_paisa` (nullable bigint), `note` (nullable text), `created_at`/`updated_at`.
  - Composite FKs (`RESTRICT` on delete): `(tenant_id, branch_id) -> branches(tenant_id, id)`, `(tenant_id, user_id) -> users(tenant_id, id)`, `(tenant_id, closed_by) -> users(tenant_id, id)`.
  - Indexes: single-column indexes on `tenant_id`, `branch_id`, `user_id`, `closed_by`; composite lookup indexes `(tenant_id, branch_id, opened_at)` and `(tenant_id, user_id, opened_at)`.
  - Unique indexes: `UNIQUE (tenant_id, id)` (for `cash_movements` FK), `UNIQUE (tenant_id, branch_id, id)` (forward seam for Phase 4b `sales` 3-col FK ensuring same tenant and branch), and partial `UNIQUE (tenant_id, user_id) WHERE closed_at IS NULL` (DB-enforced max one open shift per user).
  - CHECK constraints: `opening_cash_paisa >= 0`; `counted_cash_paisa IS NULL OR counted_cash_paisa >= 0`; trimmed non-empty `note` when non-null; state consistency requiring either all four close columns (`closed_at`, `closed_by`, `expected_cash_paisa`, `counted_cash_paisa`) NULL, OR all four NOT NULL with `closed_at >= opened_at`.
  - Trigger (`BEFORE UPDATE OR DELETE`, SQLSTATE `55000`): blocks all `DELETE`s unconditionally; blocks any `UPDATE` once `OLD.closed_at IS NOT NULL`; blocks mutating `tenant_id`, `branch_id`, `user_id`, `opened_at`, or `opening_cash_paisa`; blocks `UPDATE` that leaves `NEW.closed_at IS NULL`.
- **`cash_movements` table:**
  - Columns: `id` (bigserial PK), `tenant_id` (not null FK -> `tenants.id` restrict), `shift_id` (not null bigint), `direction` (not null varchar 16), `amount_paisa` (not null bigint), `reason` (not null text), `user_id` (not null bigint), `created_at`/`updated_at`.
  - Composite FKs (`RESTRICT` on delete): `(tenant_id, shift_id) -> shifts(tenant_id, id)`, `(tenant_id, user_id) -> users(tenant_id, id)`.
  - Indexes: single-column indexes on `tenant_id`, `shift_id`, `user_id`; composite lookup index `(tenant_id, shift_id, created_at)`.
  - CHECK constraints: `direction IN ('in', 'out')`; `amount_paisa > 0`; trimmed non-empty `reason`.
  - Triggers (SQLSTATE `55000`): `BEFORE UPDATE OR DELETE` unconditionally blocks mutation/deletion (append-only); `BEFORE INSERT` locks parent `shifts` row `(tenant_id, shift_id)` `FOR SHARE` and rejects insertion if parent `closed_at IS NOT NULL`.
- **Enums & Models:** `App\Enums\CashMovementDirection` (`In = 'in'`, `Out = 'out'`); `Shift` and `CashMovement` models use `BelongsToTenant`, strict `$fillable` (never `tenant_id`, `user_id` on `Shift`, `closed_by`, `expected_cash_paisa`, `closed_at`), `LogicException` hooks mirroring DB triggers, `Shift::isOpen()`, `Shift::isClosed()`, `Shift::variancePaisa(): ?int` (overflow-checked `counted - expected`), and inverse relations on `Tenant`, `Branch`, `User`.

### Migrations (in order)
1. `2026_12_16_000016_create_shifts_table`: Creates `shifts`, composite FKs, unique/partial indexes, CHECKs, and immutability/transition trigger; `down()` drops trigger, table, then trigger function.
2. `2026_12_16_000017_create_cash_movements_table`: Creates `cash_movements`, composite FKs to `shifts` (depends on migration 1) and `users`, CHECKs, and both append-only and open-shift `FOR SHARE` triggers; `down()` drops triggers, table, then trigger functions.

### Access matrix
| Resource | Operation | Allowed roles & row scope | Denied |
|---|---|---|---|
| `Shift` | `viewAny` | Active `shop_owner`, `manager`, `cashier` (tenant-scoped) | Inactive user, suspended tenant |
| `Shift` | `view` | Same-tenant `shop_owner` (any tenant branch); `manager` (assigned branch); `cashier` (own shift in assigned branch) | Cross-tenant, cross-branch, other cashier's shift, inactive/suspended |
| `Shift` | `create` (open) | Active `shop_owner`/`manager`/`cashier` for a branch passing `canAccessBranch` | Cross-tenant/cross-branch, inactive/suspended |
| `Shift` | `recordCashMovement`, `close` | Open shift only; same-tenant `shop_owner` (any tenant branch), `manager` (assigned branch), `cashier` (own shift in assigned branch) | Closed shift, cross-tenant, cross-branch, other cashier's shift, inactive/suspended |
| `Shift` | `update`, `delete` | None | Everyone |
| `CashMovement` | `viewAny` | Active `shop_owner`, `manager`, `cashier` | Inactive user, suspended tenant |
| `CashMovement` | `view` | Same-tenant active user allowed to view parent `shift` (resolved tenant-safely without requiring bound `TenantContext`) | Cross-tenant, cross-branch, other cashier's shift, inactive/suspended |
| `CashMovement` | `create` | Same predicate as `Shift::recordCashMovement` when shift given (`canManageOwnShift` when class-level) | Closed shift, cross-tenant, cross-branch, other cashier's shift, inactive/suspended |
| `CashMovement` | `update`, `delete` | None | Everyone |

### Actions / Endpoints
- **`App\Actions\Shifts\OpenShift::execute(User $actor, array $input): Shift`**
  - Auth: `ShiftPolicy::create` (class-level, then with resolved `Branch` after re-checking locked `User`).
  - Validation: `branch_id` (required int belonging to actor's tenant and `is_active`), `opening_cash_paisa` (required non-negative whole integer paisa via `Money`), `note` (optional trimmed nullable string).
  - Server-computed: `tenant_id`, `user_id = $actor->id`, `opened_at = now()`, close columns `null`. Returns refreshed `Shift`.
- **`App\Actions\Shifts\RecordCashMovement::execute(User $actor, Shift $shift, array $input): CashMovement`**
  - Auth: `ShiftPolicy::view` first (403 on unauthorized actor without leaking state), then after locking shift check open state (`ValidationException` if closed), then `ShiftPolicy::recordCashMovement` & `CashMovementPolicy::create` on locked shift.
  - Validation: `direction` (required `CashMovementDirection` value `'in'` or `'out'`), `amount_paisa` (required strictly positive whole integer paisa via `Money`), `reason` (required trimmed non-empty string); shift's branch must be active.
  - Server-computed: `tenant_id`, `shift_id = $locked->id`, `user_id = $actor->id`. Returns refreshed `CashMovement`.
- **`App\Actions\Shifts\CloseShift::execute(User $actor, Shift $shift, array $input): Shift`** (constructor-injects default `CalculateShiftCashSales`)
  - Auth: `ShiftPolicy::view` first (403 on unauthorized actor), then after locking shift check open state (`ValidationException` if closed), then `ShiftPolicy::close` on locked shift.
  - Validation: `counted_cash_paisa` (required non-negative whole integer paisa via `Money`), `note` (optional trimmed nullable string; preserves opening note if key omitted, updates/clears if explicitly provided).
  - Server-computed: sums `cash_in` and `cash_out` in PostgreSQL (returned as exact numeric strings), gets `cash_sales` string from `CalculateShiftCashSales`, computes `expected_cash_paisa` with exact BCMath integer arithmetic and int64 bounds check (throws `ValidationException` on overflow), sets `closed_by = $actor->id` and `closed_at = now()`. Returns refreshed `Shift` with `cashMovements` loaded.

### State flow, locking & failure paths
- **State transitions:** `Open (closed_at IS NULL) -> Closed (closed_at IS NOT NULL)`. Rejected: reopening, editing open-shift core fields, editing/deleting closed shifts, deleting open shifts, inserting/editing/deleting `cash_movements` on closed shifts, opening a second concurrent shift for the same user.
- **Global deterministic lock hierarchy (Phases 1–4b, strictly ascending, cycle-free):**
  1. `tenants` (Staff/Catalog/Vendor actions) -> 2. `users` (`OpenShift`, Staff actions) -> 3. `shifts` (`RecordCashMovement` `FOR UPDATE`, `CloseShift` `FOR UPDATE`, and Phase 4b `CompleteSale` `FOR SHARE`) -> 4. `goods_receipts` / `goods_receipt_items` -> 5. `branch_stock` (`variant_id ASC`, `FOR UPDATE`) -> 6. `document_counters` (`FOR UPDATE`).
- **Transaction steps:**
  - `OpenShift`: `TenantContext::runFor` -> `DB::transaction` -> lock actor's `users` row `FOR UPDATE` (re-verify active user/tenant) -> load & authorize active `branch` -> check no existing open shift (`ValidationException` `shift_already_open`) -> insert `shifts` (catching unique violation on `shifts_one_open_per_user_unique` as `ValidationException` safety net).
  - `RecordCashMovement`: `TenantContext::runFor` -> `DB::transaction` -> lock `shifts` row `FOR UPDATE` -> reject if closed (`shift_already_closed`) -> authorize -> verify branch active -> insert `cash_movements` (DB trigger re-verifies open shift under `FOR SHARE`).
  - `CloseShift`: `TenantContext::runFor` -> `DB::transaction` -> lock `shifts` row `FOR UPDATE` -> reject if closed (`shift_already_closed`) -> authorize -> aggregate `cash_movements` + `CalculateShiftCashSales` -> exact BCMath `expected_cash_paisa` -> update `shifts` once.
- **Failure & race handling:** Concurrent `OpenShift` for the same user serializes on `users FOR UPDATE` (plus partial unique index fallback) returning `ValidationException`; concurrent `RecordCashMovement` / `CompleteSale` vs `CloseShift` serializes cleanly on the `shifts` row lock so no movement or sale can slip in after `CloseShift` reads totals; crash mid-transaction rolls back cleanly with zero orphaned rows.

## Out of scope
- `sales`, `sale_items`, `payments`, `CompleteSale`, and wiring `CalculateShiftCashSales` to live `payments` (deferred to `phase-4b-checkout`).
- HTTP controllers, Inertia/React shift screens, and routes (deferred to `phase-6-mvp-screens`).
- `DemoShopSeeder` sample shifts/sales (deferred to `phase-4b-checkout` / `phase-5-reports`).
- Cash refunds, `udhaar` cash collections, multi-register/terminal IDs, and cash drawer hardware kick (Next Release / Extended).

## Acceptance criteria
- [x] AC1: PostgreSQL migrations enforce all composite same-tenant FKs, `UNIQUE (tenant_id, branch_id, id)`, partial unique one-open-shift-per-user index, CHECK constraints, shift immutability/no-delete trigger, and cash movement append-only + open-shift `FOR SHARE` triggers (verified by raw DB/SQL violation tests and reversible `down()`).
- [x] AC2: `Money` paisa parsing and exact integer arithmetic reject floats, booleans, decimals, negatives (or zero where disallowed), and 64-bit overflows without precision loss.
- [x] AC3: `OpenShift` opens a shift with server-assigned `tenant_id`, `user_id`, and `opened_at`; rejects inactive branches, cross-tenant/cross-branch access, inactive users/suspended tenants, invalid `opening_cash_paisa`, and a second open shift for the same user (while allowing a new shift after closing the previous one).
- [x] AC4: `RecordCashMovement` appends immutable `in`/`out` drawer movements with mandatory trimmed reason and strictly positive `amount_paisa`; rejects closed shifts, inactive branches, zero/negative amounts, blank reasons, and unauthorized actors; allows same-branch managers and shop owners to record movements on staff shifts with actor attribution.
- [x] AC5: `CloseShift` computes `expected_cash_paisa = opening_cash + cash_sales + cash_in - cash_out` using exact integer math (proven with both default `0` and injected non-zero `CalculateShiftCashSales` seam, signed/negative expected cash, overage/shortage/zero variance, and overflow rejection), records `closed_by` and `closed_at`, blocks double-close, and leaves the shift immutable.
- [x] AC6: Policies and tenant scope enforce complete isolation across tenants, branches, roles, inactive users, and suspended tenants (cashier sees/operates only own shift; manager sees/operates assigned branch; owner sees/operates all tenant branches; `update`/`delete` denied for all).
- [x] AC7: Localization keys exist with exact parity across `lang/{en,ur-Latn,ur}/messages.php`, `docs/ROADMAP.md` §6 and §14 are synced, and Pest + Pint pass cleanly against PostgreSQL.

## Ordered tasks (1 commit each)
- [x] 1. Add PostgreSQL migrations for `shifts` and `cash_movements` with triggers and sync `docs/ROADMAP.md` — files: `database/migrations/2026_12_16_000016_create_shifts_table.php`, `database/migrations/2026_12_16_000017_create_cash_movements_table.php`, `docs/ROADMAP.md`, `tests/Feature/Shifts/ShiftSchemaTest.php` — covers: AC1
- [x] 2. Add `CashMovementDirection` enum and float-free paisa parsing/checked integer arithmetic helpers on `Money` — files: `app/Enums/CashMovementDirection.php`, `app/Support/Money.php`, `tests/Unit/MoneyTest.php` — covers: AC2
- [x] 3. Add `Shift` and `CashMovement` models, immutability hooks, inverse relations, and factories — files: `app/Models/Shift.php`, `app/Models/CashMovement.php`, `app/Models/Tenant.php`, `app/Models/Branch.php`, `app/Models/User.php`, `database/factories/ShiftFactory.php`, `database/factories/CashMovementFactory.php`, `tests/Feature/Shifts/ShiftModelsTest.php` — covers: AC1, AC6
- [x] 4. Add `ShiftPolicy` and `CashMovementPolicy` with full RBAC, branch, tenant, and active-status tests — files: `app/Policies/ShiftPolicy.php`, `app/Policies/CashMovementPolicy.php`, `tests/Feature/Shifts/ShiftPoliciesTest.php` — covers: AC6
- [x] 5. Add shift localization keys (`en`, `ur-Latn`, `ur`), `CalculateShiftCashSales` seam, and `OpenShift`, `RecordCashMovement`, and `CloseShift` actions with comprehensive PostgreSQL feature tests — files: `lang/{en,ur-Latn,ur}/messages.php`, `app/Actions/Shifts/CalculateShiftCashSales.php`, `app/Actions/Shifts/OpenShift.php`, `app/Actions/Shifts/RecordCashMovement.php`, `app/Actions/Shifts/CloseShift.php`, `tests/Feature/Shifts/ShiftLifecycleTest.php` — covers: AC2, AC3, AC4, AC5, AC6, AC7

## Audit Verdict
- **Verdict:** `PASS / MERGE READY` (Round 2, 2026-12-16)
- **Full Gate:** Pint PASS (186 files), `tsc --noEmit` PASS, `npm run build` PASS, Pest PASS (`314 passed, 2645 assertions` against PostgreSQL 16).
- **Resolved Must-Fix items (in `d8395a6`):**
  - `[P1]` Tightened `OpenShift` `branch_id` validation to reject `bool` (`true`/`false`), `float` (`1.0`/`1.5`), and `< 1` values instead of allowing Laravel's loose `'integer'` coercion.
  - `[Test]` Added `CloseShift` authorization denials across roles/branches/tenants/inactive/suspended actors, shortage variance (`-750`) with default `CalculateShiftCashSales` and multiple in/out movements, and stale open `$shift` / stale DB-deactivated `$actor` transactional reload re-check tests.
- **Optional (P2 / Nits, deferred):**
  - `(P2)` `Shift::variancePaisa()` can overflow int64 if `expected_cash_paisa < 0` and `counted_cash_paisa` is near `PHP_INT_MAX`; negative `expected_cash_paisa` overflow (`< PHP_INT_MIN`) is enforced by `Money::subtractPaisa` without a dedicated `CloseShift` test.
  - `(P2)` `prevent_invalid_shift_mutation()` does not guard `created_at` against mutation during close; `ShiftSchemaTest` could assert exact PostgreSQL SQLSTATE codes (`55000`, `23505`, `23503`, `23514`).
  - `(nit)` Assert `$fillable` exclusions on `CashMovement` explicitly in `ShiftModelsTest`.
  - `(nit)` Add explicit `branch_id === null` / `user_id === null` guards in `ShiftPolicy::view`.
