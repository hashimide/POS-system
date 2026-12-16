# Phase 4B — Checkout, Receipts & Cash Sales Reconciliation

- **Slug:** phase-4b-checkout
- **Tier:** Risky (chosen by user)
- **Tier reason:** New DB tables/FKs/constraints/immutability triggers (`sales`, `sale_items`, `payments`, `tenants.cashier_max_discount_bps`, `stock_movements` sale CHECK), server-side money/discount math, deterministic `branch_stock` & `document_counters` concurrency locking, checkout idempotency, and cashier discount-cap / cost-visibility RBAC.
- **Status:** shipped
- **Created:** 2026-12-16
- **Decisions log:**
  - 2026-12-16: Second vertical slice of Phase 4 (`phase-4b-checkout`) at tier `Risky` after `phase-4a-shifts` merged to `develop`.
  - 2026-12-16: User approved plan; started build on `feature/phase-4b-checkout`.

## Context & Verified Facts
- `CLAUDE.md:45-56` — Non-negotiable rules: whole integer paisa (`*_paisa`), 4-decimal costs (`numeric(14,4)`), 3-decimal quantities (`numeric(12,3)`), zero floating-point math, strict immutability of posted sales and `stock_movements`, sale snapshots, deterministic `branch_stock` locking (`variant_id ASC`), zero-stock blocking, gap-free `document_counters`, checkout `idempotency_key`, server authority, actor attribution, PostgreSQL 16 only.
- `docs/ROADMAP.md:132-144,188-195,226-229,317-324` — All active roles can sell and open/close own shifts; cashiers are capped at a cashier discount limit while managers/owners can override; cashiers cannot view unit cost/COGS/profit; tax is deferred (`tax_paisa = 0`); cash-only single tender in MVP (split tenders & voids deferred to Next Release).
- `app/Enums/UserRole.php:46-74` & `app/Models/User.php:162-244` — `canSell()`, `canOverrideCashierDiscount()` (owner/manager), `canViewCostsAndProfit()` (owner/manager), `canAccessBranch()`, `belongsToTenant()`, and `hasActiveAccess()` are implemented.
- `database/migrations/2026_12_16_000016_create_shifts_table.php:35-36,56` — `shifts` already provides `UNIQUE (tenant_id, branch_id, id)` (`shifts_tenant_branch_id_unique`) as the Phase 4b 3-column FK seam and partial `UNIQUE (tenant_id, user_id) WHERE closed_at IS NULL`.
- `database/migrations/2026_12_15_000014_create_branch_stock_table.php:20-41` & `000015_create_stock_movements_table.php:49-68` — `branch_stock` enforces `quantity >= 0`, `average_cost >= 0`, `UNIQUE (tenant_id, branch_id, variant_id)`; `stock_movements` already permits `type = 'sale'`, enforces `quantity <> 0`, reference-pair consistency, and unconditional immutability trigger.
- `app/Actions/DocumentCounters/NextDocumentNumber.php:15-44` & `docs/architecture-index.md:27` — `DocumentCounterType::Receipt` (`RCP-000001`) and transaction-required `insertOrIgnore` + `FOR UPDATE` counter allocation are ready.
- `app/Actions/Shifts/CloseShift.php:52-99` & `app/Actions/Shifts/CalculateShiftCashSales.php:13-16` — `CloseShift` locks `shifts FOR UPDATE`, injects `CalculateShiftCashSales` (currently returning `'0'`), and computes `expected_cash_paisa = opening_cash + cash_sales + cash_in - cash_out` with exact BCMath integer math.
- `app/Support/Money.php:82-190`, `app/Support/Quantity.php:16-169`, `app/Support/Cost.php:18-47` — Float-free paisa/quantity/cost helpers exist; `lang/en/messages.php` currently has 56 keys with strict `en`/`ur-Latn`/`ur` parity tested by `LocalizationScaffoldTest`.
- `app/Actions/Tenancy/UpdateShopSettings.php:17-29` & `database/seeders/DemoShopSeeder.php:177-220` — `UpdateShopSettings` updates shop settings (`shop_owner` only); `DemoShopSeeder` seeds opening GRN stock (`GRN-000001`) with clean zero-shift state.

## Decisions (open choices only)
- **Cashier discount cap storage:** Add `cashier_max_discount_bps` (integer basis points `0..10000`, default `500` = 5.00%) on `tenants` (optionally editable via `UpdateShopSettings` by `shop_owner`), over a global config file or per-branch column, so every tenant can configure its own policy in exact float-free integer math (`discount * 10000 <= gross * bps`).
- **`sale_items` tenant isolation:** Include non-null `tenant_id` on `sale_items` with `BelongsToTenant` and composite same-tenant FKs (including 3-col FK to `variant_packs(tenant_id, variant_id, id)`), matching Phase 3 `goods_receipt_items`. Sync `docs/ROADMAP.md` §6 and §14.
- **`sale_items.unit_cost` unit basis:** Snapshot locked `branch_stock.average_cost` directly as per-base-unit `numeric(14,4)` (`'0.0000'` when `track_stock = false`), over computing a rounded per-pack cost, eliminating intermediate rounding drift for Phase 5 COGS (`quantity * base_quantity_per_pack * unit_cost`).
- **Shift ownership & locking in `CompleteSale`:** Require explicit `shift_id` belonging to the actor (`shifts.user_id = actor.id`) and lock the `shifts` row `FOR UPDATE` (hierarchy level 3) instead of `FOR SHARE`; different cashiers never contend on `shifts`, same-shift double-submits serialize cleanly before touching `branch_stock`/`document_counters`, and `CompleteSale` vs `CloseShift` is strictly race-free.
- **Idempotency payload verification:** Store server-computed `request_fingerprint` (`char(64)` SHA-256 over canonical `shift_id`, `actor_id`, normalized lines, and normalized payment) alongside `UNIQUE (tenant_id, idempotency_key)` on `sales`, rejecting key reuse with a different payload or different actor while allowing exact retries even after stock drops to 0 or the shift closes.
- **Non-stock-tracked items (`track_stock = false`):** Allow selling active non-tracked products without reading/locking `branch_stock` or writing `stock_movements`, snapshotting `unit_cost = '0.0000'`.
- **`DemoShopSeeder`:** Leave `DemoShopSeeder` untouched in `phase-4b-checkout` so existing opening-stock assertions and clean initial cashier shift state stay intact; multi-day sample sales belong in Phase 5 fixtures.

## Architecture & Data Design

### Data model & constraints
- **`tenants` addition:** `cashier_max_discount_bps` (not null integer, default `500`), CHECK `cashier_max_discount_bps >= 0 AND cashier_max_discount_bps <= 10000`.
- **`stock_movements` addition:** CHECK `stock_movements_sale_rules_check` requiring `type <> 'sale' OR (quantity < 0 AND reference_type = 'sale' AND reference_id IS NOT NULL)`.
- **`sales` table:**
  - Columns: `id` (bigserial PK), `tenant_id` (not null FK -> `tenants.id` restrict), `branch_id` (not null bigint), `shift_id` (not null bigint), `user_id` (not null bigint), `receipt_no` (not null varchar 32), `subtotal_paisa` (not null bigint), `discount_paisa` (not null bigint), `tax_paisa` (not null bigint, default `0`), `rounding_paisa` (not null bigint, default `0`), `total_paisa` (not null bigint), `idempotency_key` (not null varchar 128), `request_fingerprint` (not null char 64), `created_at`/`updated_at`.
  - Composite FKs (`RESTRICT`): `(tenant_id, branch_id) -> branches(tenant_id, id)`, `(tenant_id, branch_id, shift_id) -> shifts(tenant_id, branch_id, id)`, `(tenant_id, user_id) -> users(tenant_id, id)`.
  - Unique indexes: `UNIQUE (tenant_id, id)`, `UNIQUE (tenant_id, branch_id, receipt_no)`, `UNIQUE (tenant_id, idempotency_key)` (`sales_tenant_idempotency_key_unique`).
  - Indexes: single-col indexes on `tenant_id`, `branch_id`, `shift_id`, `user_id`; composite indexes `(tenant_id, branch_id, created_at)`, `(tenant_id, shift_id, created_at)`, `(tenant_id, user_id, created_at)`.
  - CHECKs: trimmed non-empty `receipt_no` and `idempotency_key`; `length(request_fingerprint) = 64`; `subtotal_paisa >= 0`; `discount_paisa >= 0`; `discount_paisa <= subtotal_paisa`; `tax_paisa >= 0`; `total_paisa >= 0`; `total_paisa = subtotal_paisa - discount_paisa + tax_paisa + rounding_paisa`.
  - Triggers (SQLSTATE `55000`): `BEFORE UPDATE OR DELETE` unconditionally blocks mutation/deletion; `BEFORE INSERT` locks parent `shifts` row `(tenant_id, branch_id, shift_id)` `FOR SHARE` and rejects insertion if `closed_at IS NOT NULL`.
- **`sale_items` table:**
  - Columns: `id` (bigserial PK), `tenant_id` (not null FK -> `tenants.id` restrict), `sale_id` (not null bigint), `variant_id` (not null bigint), `variant_pack_id` (not null bigint), `product_name` (not null varchar 255), `variant_name` (not null varchar 255), `pack_name` (not null varchar 255), `base_quantity_per_pack` (`numeric(12,3)` not null), `quantity` (`numeric(12,3)` not null), `unit_price_paisa` (not null bigint), `unit_cost` (`numeric(14,4)` not null), `discount_paisa` (not null bigint, default `0`), `tax_paisa` (not null bigint, default `0`), `line_total_paisa` (not null bigint), `created_at`/`updated_at`.
  - Composite FKs (`RESTRICT`): `(tenant_id, sale_id) -> sales(tenant_id, id)`, `(tenant_id, variant_id) -> product_variants(tenant_id, id)`, `(tenant_id, variant_id, variant_pack_id) -> variant_packs(tenant_id, variant_id, id)`.
  - Indexes: single-col indexes on `tenant_id`, `sale_id`, `variant_id`, `variant_pack_id`; composite `(tenant_id, sale_id, id)`.
  - CHECKs: trimmed non-empty `product_name`, `variant_name`, `pack_name`; `base_quantity_per_pack > 0`; `quantity > 0`; `unit_price_paisa >= 0`; `unit_cost >= 0`; `discount_paisa >= 0`; `tax_paisa >= 0`; `line_total_paisa >= 0`.
  - Triggers (SQLSTATE `55000`): `BEFORE UPDATE OR DELETE` unconditionally blocks mutation/deletion; `BEFORE INSERT` locks parent sale's `shifts` row `FOR SHARE` and blocks inserts against closed shifts.
- **`payments` table:**
  - Columns: `id` (bigserial PK), `tenant_id` (not null FK -> `tenants.id` restrict), `sale_id` (not null bigint), `method` (not null varchar 32), `amount_paisa` (not null bigint), `tendered_paisa` (not null bigint), `change_paisa` (not null bigint), `created_at`/`updated_at`.
  - Composite FK (`RESTRICT`): `(tenant_id, sale_id) -> sales(tenant_id, id)` (non-unique to remain ready for Next Release split tenders).
  - Indexes: single-col indexes on `tenant_id`, `sale_id`; composite `(tenant_id, sale_id, method)`.
  - CHECKs: `method IN ('cash')`; `amount_paisa >= 0`; `tendered_paisa >= amount_paisa`; `change_paisa >= 0`; `change_paisa = tendered_paisa - amount_paisa`.
  - Triggers (SQLSTATE `55000`): `BEFORE UPDATE OR DELETE` unconditionally blocks mutation/deletion; `BEFORE INSERT` locks parent sale's `shifts` row `FOR SHARE` and blocks inserts against closed shifts.
- **Enum, Support & Models:** `App\Enums\PaymentMethod` (`Cash = 'cash'`); `Money::multiplyQuantityByPaisa(string $quantity, int $unitPricePaisa): int` (BCMath exact scale-3 product, round half-up, int64 bounds check); `Sale`, `SaleItem`, `Payment` models with `BelongsToTenant`, strict minimal/empty `$fillable` (never mass-assigning `tenant_id`, totals, `receipt_no`, `unit_cost`, `idempotency_key`, or `request_fingerprint`), `LogicException` hooks mirroring DB immutability triggers, and inverse relations on `Tenant`, `Branch`, `Shift`, `User`, `ProductVariant`, `VariantPack`.

### Migrations (in order)
1. `2026_12_16_000018_add_cashier_max_discount_bps_to_tenants_table`: Adds `cashier_max_discount_bps` (default `500`, NOT NULL, `0..10000` CHECK) safely to existing `tenants` rows; `down()` drops CHECK and column.
2. `2026_12_16_000019_create_sales_table`: Creates `sales`, composite FKs (depends on `branches`, `shifts`, `users`), unique/lookup indexes, CHECKs, and immutability + open-shift triggers; `down()` drops triggers, table, functions.
3. `2026_12_16_000020_create_sale_items_table`: Creates `sale_items` (depends on `sales`, `product_variants`, `variant_packs`), composite FKs, CHECKs, and immutability + open-shift triggers; `down()` drops triggers, table, functions.
4. `2026_12_16_000021_create_payments_table`: Creates `payments` (depends on `sales`), composite FK, CHECKs, and immutability + open-shift triggers; `down()` drops triggers, table, functions.
5. `2026_12_16_000022_add_sale_rules_check_to_stock_movements_table`: Adds `stock_movements_sale_rules_check` enforcing negative quantity and `reference_type = 'sale'` for `sale` movements; `down()` drops the constraint.

### Access matrix
| Resource | Operation | Allowed roles & row scope | Denied |
|---|---|---|---|
| `Sale` | `viewAny` | Active `shop_owner`, `manager`, `cashier` (tenant-scoped) | Inactive user, suspended tenant |
| `Sale` | `view` | Same-tenant `shop_owner` (all tenant branches); `manager` (assigned branch); `cashier` (own sales in assigned branch) | Cross-tenant, cross-branch, other cashier's sale, inactive/suspended |
| `Sale` | `create` | Active `shop_owner`, `manager`, `cashier`; when `Shift` given, must be same-tenant, accessible branch, actor's own shift (`shift.user_id = user.id`), and open | Closed shift, another user's shift, cross-tenant/cross-branch, inactive/suspended |
| `Sale` | `viewCost` | `canViewCostsAndProfit()` (`shop_owner`/`manager`) AND `Sale::view` | `cashier`, cross-tenant/cross-branch, inactive/suspended |
| `Sale` | `update`, `delete` | None | Everyone |
| `SaleItem`, `Payment` | `viewAny` | Active `shop_owner`, `manager`, `cashier` | Inactive user, suspended tenant |
| `SaleItem`, `Payment` | `view` | Active same-tenant user passing `SalePolicy::view` on tenant-safely resolved parent `sale` (works without bound `TenantContext`) | Cross-tenant, cross-branch, other cashier's sale, inactive/suspended |
| `SaleItem` | `viewCost` | `canViewCostsAndProfit()` (`shop_owner`/`manager`) AND `SaleItem::view` | `cashier`, cross-tenant/cross-branch, inactive/suspended |
| `SaleItem`, `Payment` | `create`, `update`, `delete` | None (created only atomically inside `CompleteSale`) | Everyone |

### Actions / Endpoints
- **`App\Actions\Sales\CompleteSale::execute(User $actor, array $input): Sale`** (constructor-injects default `NextDocumentNumber`)
  - Auth: Class-level `SalePolicy::create` first; inside transaction reload fresh `$actor` (with `tenant`), re-verify `SalePolicy::create`, verify locked shift belongs to actor and accessible branch (403 otherwise), authorize `SalePolicy::view` on idempotent replay, and authorize `SalePolicy::create($freshActor, $lockedShift)` for new sales.
  - Validation: `shift_id` (required strict positive int, rejecting bool/float); `idempotency_key` (required trimmed non-empty string, max 128); `items` (required non-empty sequential array, min 1) with `variant_pack_id` (required strict positive int), `quantity` (required positive `numeric(12,3)` respecting unit `allows_decimal` and exact 3dp base-quantity product), `discount_paisa` (optional non-negative whole integer paisa, default `0`); `payment` (required array) with `method` (`'cash'` only) and `tendered_paisa` (required non-negative whole integer paisa).
  - Server-computed: ignores any client prices/costs/totals; loads active pack/variant/product from tenant; computes `line_gross_paisa` (half-up via `Money::multiplyQuantityByPaisa`), validates `discount_paisa <= line_gross_paisa` and cashier cap (`discount * 10000 <= gross * tenant.cashier_max_discount_bps`), computes `subtotal_paisa`, `discount_paisa`, `tax_paisa = 0`, `rounding_paisa = 0`, `total_paisa`, `amount_paisa = total_paisa`, `change_paisa = tendered_paisa - total_paisa`, `unit_cost` snapshot, `request_fingerprint`, and gap-free `receipt_no`. Returns `Sale` with `items` and `payments` loaded.
- **`App\Actions\Shifts\CalculateShiftCashSales::execute(Shift $shift): string`**
  - Queries `payments` joined to `sales` scoped by `(tenant_id, branch_id, shift_id)` and `method = 'cash'`, returning PostgreSQL `COALESCE(SUM(payments.amount_paisa), 0)::text` as an exact integer string for `CloseShift`.
- **`App\Actions\Tenancy\UpdateShopSettings::execute(User $actor, Tenant $tenant, array $input): Tenant`**
  - Extends existing action with optional (`sometimes`) `cashier_max_discount_bps` (strict whole integer `0..10000`, rejecting bool/float).

### State flow, locking & failure paths
- **State transitions:** Sales are created directly in final immutable state (`items`, `payments`, `stock_movements`, and `receipt_no` committed atomically). Rejected: any update/delete on `sales`/`sale_items`/`payments`, selling on closed/other-user shifts, selling on inactive branches or inactive products/variants/packs, exceeding stock, exceeding cashier discount cap, underpaying cash, or reusing an `idempotency_key` with a different payload/actor.
- **Global deterministic lock hierarchy (Phases 1–4b, strictly ascending, cycle-free):**
  1. `tenants` -> 2. `users` -> 3. `shifts` (`CompleteSale` / `RecordCashMovement` / `CloseShift` `FOR UPDATE`) -> 4. `goods_receipts`/`goods_receipt_items` -> 5. `branch_stock` (`variant_id ASC`, `FOR UPDATE`) -> 6. `document_counters` (`FOR UPDATE`).
- **Transaction steps (`CompleteSale`):**
  1. Pre-tx auth + input validation + canonical `request_fingerprint`.
  2. `TenantContext::runFor` -> `DB::transaction`: reload `$freshActor` (`with('tenant')`) & re-authorize -> lock `shifts` row `FOR UPDATE` (check tenant existence -> 422, ownership/branch -> 403) -> check `(tenant_id, idempotency_key)` replay (verify `view` auth + `user_id` + `request_fingerprint`; return existing sale if exact match, else 422) -> check shift open (`shift_already_closed`) & `SalePolicy::create` -> verify branch active -> load/validate active packs/variants/products, compute exact line/header totals & discount caps, validate `tendered_paisa >= total_paisa`, aggregate tracked `variant_id` base quantities -> sort tracked `variant_id`s ASC & lock existing `branch_stock` rows `FOR UPDATE`, verify stock >= aggregated base qty (zero-stock block without creating rows), deduct stock preserving `average_cost` -> allocate `receipt_no` via `NextDocumentNumber` (`Receipt`) -> insert `sales`, `sale_items`, `payments`, and negative `stock_movements` (`sale`, `reference_type = 'sale'`).
- **Failure & race handling:** Same-shift concurrent retries serialize on `shifts FOR UPDATE` so the second request immediately observes the committed sale and returns the original receipt (even if remaining stock is now 0 or the shift closed). Cross-shift concurrent `idempotency_key` races fail on `sales_tenant_idempotency_key_unique` (`23505`), rolling back stock & counter cleanly, then re-read outside the aborted transaction to enforce replay/mismatch rules. Multi-cashier contention on shared variants deadlocks-free via `variant_id ASC`. Any validation or mid-transaction crash rolls back completely with zero counter gaps and zero orphaned rows.

## Out of scope
- Voids, refunds, order-level proportional discounts, manager PIN override flow, split/non-cash payment methods, and `udhaar` credit sales (Next Release).
- Sales & profit report queries (Phase 5 `phase-5-reports`).
- HTTP controllers, Inertia/React checkout screens, 80 mm receipt printing, and routes (Phase 6 `phase-6-mvp-screens`).
- `DemoShopSeeder` sample shifts or sales (deferred to Phase 5 fixtures).

## Acceptance criteria
- [x] AC1: PostgreSQL migrations enforce `tenants.cashier_max_discount_bps` (`0..10000`), composite FKs (including 3-col `shifts` and `variant_packs` FKs), per-tenant `idempotency_key` and per-branch `receipt_no` uniqueness, money/payment/stock-movement CHECK constraints, and immutability + open-shift `FOR SHARE` triggers on `sales`, `sale_items`, and `payments` (verified by raw DB tests and reversible `down()`).
- [x] AC2: `Money::multiplyQuantityByPaisa` computes exact float-free half-up paisa totals for integer and fractional quantities (including awkward decimals and overflow bounds), and `UpdateShopSettings` strictly validates `cashier_max_discount_bps`.
- [x] AC3: `CompleteSale` enforces server-side pricing/totals (ignoring client-tampered prices/totals), cashier line discount cap vs manager/owner override (exact basis-point floor check, `<= line_gross`), active branch/product/variant/pack checks, cash tendered >= total with exact `change_paisa`, and Rs 0 (100% discounted) sales.
- [x] AC4: `CompleteSale` aggregates multi-pack quantities for the same variant (e.g., Box + Piece), blocks zero/insufficient stock without creating `branch_stock` rows or leaving `receipt_no` gaps, preserves `average_cost`, writes negative `stock_movements` (`type = 'sale'`), snapshots all `sale_items` fields (including per-base-unit `unit_cost`), and supports `track_stock = false` items (`unit_cost = '0.0000'`, no stock deduction/movement).
- [x] AC5: `CompleteSale` idempotency returns the original receipt without duplicate sales/deductions/counter increments on exact replay (including when stock is now 0 or shift later closed), isolates identical keys across tenants, rejects same-tenant key reuse with mismatched payload or different actor, and denies unauthorized replay with 403.
- [x] AC6: `CalculateShiftCashSales` sums real completed cash `payments.amount_paisa` (net of change) for the shift, and `CloseShift` reconciles `opening_cash + cash_sales + cash_in - cash_out` end-to-end across multiple sales, mixed change, and cash movements while blocking sales on closed shifts.
- [x] AC7: Policies (`SalePolicy`, `SaleItemPolicy`, `PaymentPolicy`) and `BelongsToTenant` enforce full isolation across tenants, branches, roles (cashier sees only own sales and cannot `viewCost`), inactive users, and suspended tenants; localization keys have exact parity across `lang/{en,ur-Latn,ur}/messages.php`, `docs/ROADMAP.md` §6/§14 are synced, and Pest + Pint pass against PostgreSQL.

## Ordered tasks (1 commit each)
- [x] 1. Add PostgreSQL migrations for `tenants.cashier_max_discount_bps`, `sales`, `sale_items`, `payments`, and `stock_movements` sale CHECK with triggers, and sync `docs/ROADMAP.md` — files: `database/migrations/2026_12_16_000018_add_cashier_max_discount_bps_to_tenants_table.php`, `2026_12_16_000019_create_sales_table.php`, `2026_12_16_000020_create_sale_items_table.php`, `2026_12_16_000021_create_payments_table.php`, `2026_12_16_000022_add_sale_rules_check_to_stock_movements_table.php`, `docs/ROADMAP.md`, `tests/Feature/Sales/SaleSchemaTest.php` — covers: AC1
- [x] 2. Add `PaymentMethod` enum, `Money::multiplyQuantityByPaisa` half-up helper, and optional `cashier_max_discount_bps` support on `UpdateShopSettings` — files: `app/Enums/PaymentMethod.php`, `app/Support/Money.php`, `app/Actions/Tenancy/UpdateShopSettings.php`, `tests/Unit/MoneyTest.php`, `tests/Feature/Tenancy/ShopAndBranchAccessTest.php` — covers: AC2
- [x] 3. Add `Sale`, `SaleItem`, and `Payment` models, immutability hooks, inverse relations, and factories — files: `app/Models/Sale.php`, `app/Models/SaleItem.php`, `app/Models/Payment.php`, `app/Models/Tenant.php`, `app/Models/Branch.php`, `app/Models/Shift.php`, `app/Models/User.php`, `app/Models/ProductVariant.php`, `app/Models/VariantPack.php`, `database/factories/SaleFactory.php`, `database/factories/SaleItemFactory.php`, `database/factories/PaymentFactory.php`, `tests/Feature/Sales/SaleModelsTest.php` — covers: AC1, AC7
- [x] 4. Add `SalePolicy`, `SaleItemPolicy`, and `PaymentPolicy` with RBAC, branch, tenant, cost-visibility, and active-status tests — files: `app/Policies/SalePolicy.php`, `app/Policies/SaleItemPolicy.php`, `app/Policies/PaymentPolicy.php`, `tests/Feature/Sales/SalePoliciesTest.php` — covers: AC7
- [x] 5. Add checkout localization keys (`en`, `ur-Latn`, `ur`), implement `CompleteSale`, and wire `CalculateShiftCashSales` into live `payments` with end-to-end checkout, idempotency, multi-pack stock, discount cap, and shift reconciliation tests — files: `lang/{en,ur-Latn,ur}/messages.php`, `app/Actions/Sales/CompleteSale.php`, `app/Actions/Shifts/CalculateShiftCashSales.php`, `tests/Feature/Sales/CompleteSaleTest.php`, `tests/Feature/Shifts/ShiftLifecycleTest.php` — covers: AC3, AC4, AC5, AC6, AC7

## Audit Verdict
- **Verdict:** `PASS / MERGE READY` (Round 2, 2026-12-16)
- **Full Gate:** Pint PASS (206 files), `tsc --noEmit` PASS, `npm run build` PASS, Pest PASS (`341 passed, 2952 assertions` against PostgreSQL 16).
- **Resolved Must-Fix items (in `cf13d19`, plus dynamic rollback step fix in `52f41b1`):**
  - `[Test]` Added mid-transaction rollback atomicity test (crash after `branch_stock` deduction & `document_counters` increment) and live PostgreSQL `23505` `sales_tenant_idempotency_key_unique` race recovery tests (`403` for unauthorized other cashier, `422` `idempotency_key_conflict` for owner, zero stock/counter drift, `RCP-000001` preserved).
  - `[Test]` Expanded AC6 reconciliation test to complete competing cash sales on another same-branch shift, a second branch in the same tenant, and another tenant prior to `CloseShift` to prove strict `(tenant_id, branch_id, shift_id)` isolation in `CalculateShiftCashSales`.
  - `[Test]` Made migration rollback step counts dynamic in `ShiftSchemaTest` and `SaleSchemaTest` so future migrations never break rollback tests.
- **Optional (P2 / Nits, deferred):**
  - `(P2)` Consider `protected $hidden = ['unit_cost']` on `SaleItem` and `'request_fingerprint'` on `Sale` before Phase 6 Inertia/JSON serialization.
  - `(P2)` Consider an upper cap on `items` array length in `CompleteSale` or Phase 6 Form Requests.
  - `(P2)` Consider adding end-to-end `CompleteSale` assertions for custom `tenants.cashier_max_discount_bps` (e.g., `0`), `shop_owner` override, and canonical replay across equivalent numeric formatting.
  - `(nit)` Guard `$saleItem->sale_id === null` / `$payment->sale_id === null` in `SaleItemPolicy` / `PaymentPolicy` before comparing loaded relation IDs.
