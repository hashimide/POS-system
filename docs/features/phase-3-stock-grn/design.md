## Data model
- **Enums (`app/Enums/`):**
  - `GoodsReceiptStatus`: `draft`, `posted`.
  - `StockMovementType`: `grn`, `adjustment`, `sale` (MVP movement types; extensible later).
  - `DocumentCounterType`: `grn` (prefix `GRN-`), `receipt` (prefix `RCP-`, ready for Phase 4).
- **Existing-table index additions (composite FK prerequisites):**
  - `users`: add unique `(tenant_id, id)` so operational tables can enforce same-tenant actor foreign keys.
  - `variant_packs`: add unique `(tenant_id, variant_id, id)` so line items enforce both same-tenant and pack-belongs-to-variant at the database level.
- **New tables (all include `id`, `tenant_id` FK -> `tenants.id` restrict + index, `timestamps`, and fail-closed `BelongsToTenant`):**
  - `goods_receipts`: `branch_id`, `vendor_id`, `grn_no` (string 64, nullable), `vendor_invoice_no` (string 128, nullable), `received_on` (date), `status` (string 32, default `draft`), `posted_by` (nullable user FK), `posted_at` (nullable timestamp).
    - Composite FKs: `(tenant_id, branch_id) -> branches(tenant_id, id)` restrict; `(tenant_id, vendor_id) -> vendors(tenant_id, id)` restrict; `(tenant_id, posted_by) -> users(tenant_id, id)` restrict.
    - Indexes/Uniques: unique `(tenant_id, id)`; partial unique `(tenant_id, branch_id, grn_no)` where `grn_no` is not null; indexes on `branch_id`, `vendor_id`, `posted_by`, `(tenant_id, branch_id, status)`.
    - Checks: `status` in (`draft`, `posted`); if `draft` then `grn_no`, `posted_by`, and `posted_at` are all null, else all three are non-null and `grn_no` is trimmed non-empty; `vendor_invoice_no` is null or trimmed non-empty.
    - Trigger: before update or delete, abort if old `status` is `posted`.
  - `goods_receipt_items` (*schema refinement to sync in `docs/ROADMAP.md` §6*: adds `tenant_id` to satisfy `CLAUDE.md` tenant-scoping and composite FK rules): `goods_receipt_id`, `variant_id`, `variant_pack_id`, `quantity` `numeric(12,3)`, `base_quantity_per_pack` `numeric(12,3)`, `unit_cost` `numeric(14,4)`, `line_total_paisa` `bigint`.
    - Composite FKs: `(tenant_id, goods_receipt_id) -> goods_receipts(tenant_id, id)` cascade on delete; `(tenant_id, variant_id) -> product_variants(tenant_id, id)` restrict; `(tenant_id, variant_id, variant_pack_id) -> variant_packs(tenant_id, variant_id, id)` restrict.
    - Indexes: `goods_receipt_id`, `variant_id`, `variant_pack_id`.
    - Checks: `quantity > 0`, `base_quantity_per_pack > 0`, `unit_cost >= 0`, `line_total_paisa >= 0`.
    - Trigger: before insert, update, or delete, abort if the parent `goods_receipts` row (new or old `goods_receipt_id`) currently exists with `status = posted` (draft parent cascade delete passes safely after parent `BEFORE DELETE` permits draft removal).
  - `branch_stock`: `branch_id`, `variant_id`, `quantity` `numeric(12,3)` default `0`, `average_cost` `numeric(14,4)` default `0`.
    - Composite FKs: `(tenant_id, branch_id) -> branches(tenant_id, id)` restrict; `(tenant_id, variant_id) -> product_variants(tenant_id, id)` restrict.
    - Unique/Indexes: unique `(tenant_id, branch_id, variant_id)`; index `(tenant_id, branch_id)`.
    - Checks: `quantity >= 0`, `average_cost >= 0`.
  - `stock_movements`: `branch_id`, `variant_id`, `type` (string 32), `quantity` `numeric(12,3)`, `reference_type` (string 64, nullable), `reference_id` (unsigned bigint, nullable), `user_id` (unsigned bigint), `note` (text, nullable).
    - Composite FKs: `(tenant_id, branch_id) -> branches(tenant_id, id)` restrict; `(tenant_id, variant_id) -> product_variants(tenant_id, id)` restrict; `(tenant_id, user_id) -> users(tenant_id, id)` restrict.
    - Indexes: `(tenant_id, branch_id, variant_id, created_at)`, `(tenant_id, reference_type, reference_id)`, `user_id`.
    - Checks: `type` in (`grn`, `adjustment`, `sale`); `quantity <> 0`; `reference_type` and `reference_id` are either both null or both non-null; `note` is null or trimmed non-empty; if `type = grn` then `quantity > 0`, `reference_type = goods_receipt`, and `reference_id` is not null; if `type = adjustment` then `note` is non-null trimmed non-empty.
    - Trigger: before update or delete, unconditionally abort (strictly append-only).
  - `document_counters`: `branch_id`, `type` (string 32), `last_number` (unsigned bigint, default `0`).
    - Composite FK: `(tenant_id, branch_id) -> branches(tenant_id, id)` restrict.
    - Unique: `(tenant_id, branch_id, type)`.
    - Checks: `type` in (`grn`, `receipt`); `last_number >= 0`.
- **Model relationships & guards (`app/Models/`):**
  - Models: `GoodsReceipt`, `GoodsReceiptItem`, `BranchStock`, `StockMovement`, `DocumentCounter` — all use `BelongsToTenant`, exclude `tenant_id` from `$fillable`, cast decimals/enums/booleans/timestamps explicitly, and enforce immutability hooks (`GoodsReceipt` blocks update/delete when original status is `posted`; `GoodsReceiptItem` blocks create/update/delete when parent is `posted`; `StockMovement` unconditionally blocks update/delete).
  - Extend `Tenant`, `Branch`, `ProductVariant`, and `Vendor` with inverse `HasMany` relations to the new models.

## Migrations (in order)
1. `add_composite_unique_indexes_for_stock_and_grn_fks`: add unique `(tenant_id, id)` on `users` and unique `(tenant_id, variant_id, id)` on `variant_packs`.
2. `create_document_counters_table`: table, composite FK, unique index, and CHECK constraints.
3. `create_goods_receipts_table`: table, composite FKs, partial unique `grn_no`, CHECK constraints, and posted-immutability PostgreSQL function + trigger.
4. `create_goods_receipt_items_table`: table, composite FKs (including cascade delete from `goods_receipts` and 3-column pack FK), CHECK constraints, and posted-parent-immutability PostgreSQL function + trigger.
5. `create_branch_stock_table`: table, composite FKs, unique `(tenant_id, branch_id, variant_id)`, and non-negative CHECK constraints.
6. `create_stock_movements_table`: table, composite FKs, ledger indexes, CHECK constraints, and append-only immutability PostgreSQL function + trigger.
- Every migration provides a reversible `down()` dropping triggers/functions/constraints/indexes in safe reverse order.

## Access rules
All abilities require `hasActiveAccess()` (active user + active tenant) and same-tenant ownership. Branch scope uses `canAccessBranch($branch)` (`shop_owner` = all branches in tenant; `manager` = assigned branch only).

| Resource / Policy | Ability | `shop_owner` | `manager` | `cashier` |
|---|---|:--:|:--:|:--:|
| `GoodsReceiptPolicy` | `viewAny`, `create` | Yes (tenant) | Yes (assigned branch) | No |
| `GoodsReceiptPolicy` | `view` | Yes (any tenant branch) | Yes (assigned branch) | No |
| `GoodsReceiptPolicy` | `update`, `delete`, `post` | Yes if `draft` (any tenant branch) | Yes if `draft` (assigned branch) | No |
| `BranchStockPolicy` | `viewAny`, `view` | Yes (any tenant branch) | Yes (assigned branch) | No |
| `BranchStockPolicy` | `adjust` (for a `Branch`) | Yes (any tenant branch) | Yes (assigned branch) | No |
| `BranchStockPolicy` | `create`, `update`, `delete` | No | No | No |
| `StockMovementPolicy` | `viewAny`, `view` | Yes (any tenant branch) | Yes (assigned branch) | No |
| `StockMovementPolicy` | `create`, `update`, `delete` | No | No | No |

- `DocumentCounter` has no user-facing CRUD policy; it is mutated exclusively inside atomic domain Actions.
- Policies deny all abilities when a user is inactive, their tenant is suspended, or the record belongs to another tenant or another branch (for managers).

## Endpoints / server actions
No HTTP routes or controllers in Phase 3 (deferred to Phase 6). All business logic runs through backend Action classes and float-free Support helpers:

- **Support helpers (`app/Support/`):**
  - `Quantity` (extended): add `normalizeSigned(value, allowsDecimal)` (signed non-zero `numeric(12,3)`, rejects zero/floats/>3 decimals/overflow) plus exact BCMath `add`, `multiplyExact` (verifies exact 3-decimal result without truncation and within 9 whole digits), and `compare`.
  - `Cost` (new, BCMath-backed, rejects floats): `normalize(value)` (`numeric(14,4)` >= 0), `lineTotalPaisa(quantity, unitCost)` (exact half-up integer paisa with 64-bit bounds check), and `weightedAverage(existingQty, existingAvgCost, incomingBaseQty, incomingTotalCost)` (exact half-up 4-decimal PKR per base unit; resets to `incomingTotalCost / incomingBaseQty` when `existingQty == 0`).
- **Counter helper (`app/Actions/DocumentCounters/NextDocumentNumber`):**
  - `execute(int $tenantId, int $branchId, DocumentCounterType $type): string` — must run inside an open DB transaction; inserts `(tenant_id, branch_id, type, 0)` with conflict-ignore, locks the row `FOR UPDATE`, increments `last_number` by `1`, and returns `PREFIX-000001` (6-digit zero-padded, expanding naturally past 6 digits).
- **Purchasing Actions (`app/Actions/Purchasing/`):**
  - `CreateDraftGoodsReceipt::execute(User $actor, array $input): GoodsReceipt` — authorizes `create` + branch access; validates active branch & vendor, `received_on`, optional trimmed `vendor_invoice_no`, and non-empty `items` (`variant_id`, `variant_pack_id`, `quantity`, `unit_cost`); validates active `track_stock = true` product/variant/pack, pack belongs to variant, unit decimal mode, exact 3-decimal base quantity, and non-negative 4-decimal `unit_cost`; computes `base_quantity_per_pack` and `line_total_paisa` server-side; saves `draft` GRN + items inside `TenantContext::runFor` + `DB::transaction`.
  - `UpdateDraftGoodsReceipt::execute(User $actor, GoodsReceipt $goodsReceipt, array $input): GoodsReceipt` — authorizes `update`; inside `DB::transaction`, locks the GRN row `FOR UPDATE`, re-verifies `status = draft`, runs the same header/line validations (including branch access if `branch_id` changes), updates header, and atomically replaces draft items.
  - `DeleteDraftGoodsReceipt::execute(User $actor, GoodsReceipt $goodsReceipt): void` — authorizes `delete`; inside `DB::transaction`, locks the GRN row `FOR UPDATE`, re-verifies `status = draft`, and deletes the draft (cascading draft items; never touches `document_counters`).
  - `PostGoodsReceipt::execute(User $actor, GoodsReceipt $goodsReceipt): GoodsReceipt` — authorizes `post`; executes the atomic posting flow below and returns the refreshed `posted` GRN with items.
- **Stock Actions (`app/Actions/Stock/`):**
  - `AdjustStock::execute(User $actor, array $input): StockMovement` — inputs `branch_id`, `variant_id`, `quantity` (signed non-zero base units), `note` (mandatory trimmed non-empty); authorizes `adjust` on branch; validates active branch, same-tenant variant with `product.track_stock = true` (allows inactive product/variant for write-offs), and unit decimal mode; atomically updates `branch_stock.quantity` (blocking negative stock, preserving `average_cost`) and appends an `adjustment` `stock_movements` row.
- **Seeder & Localization:**
  - `DemoShopSeeder`: idempotently checks if `Demo General Store` / `Main Branch` already has a posted opening GRN (`vendor_invoice_no = DEMO-OPEN-0001`); if absent, creates and posts one via `CreateDraftGoodsReceipt` + `PostGoodsReceipt` as `Demo Owner` receiving initial fictional stock for `Pencil` and `Basmati Rice`.
  - Add all new validation/error translation keys identically across `lang/{en,ur-Latn,ur}/messages.php`.

## State flow
- **GRN lifecycle:** `draft` (mutable header & lines; `grn_no = null`; may be deleted) -> `posted` (terminal; immutable header & items; gap-free `grn_no`, `posted_by`, `posted_at` permanently set).
- **Atomic `PostGoodsReceipt` transaction & lock order:**
  1. Enter `TenantContext::runFor($actor->tenant_id)` and `DB::transaction`.
  2. Lock `goods_receipts` row `FOR UPDATE`; fail if `status !== draft` or item list is empty.
  3. Re-validate active branch, active vendor, and every line's active `track_stock = true` product/variant/pack, unit decimal rules, and exact base quantities; re-sync `base_quantity_per_pack` and `line_total_paisa` on draft items before freezing.
  4. Aggregate per distinct `variant_id` (sorted `variant_id ASC`): total incoming base quantity (`sum(quantity * base_quantity_per_pack)`) and exact unrounded incoming cost (`sum(quantity * unit_cost)`).
  5. For the sorted `variant_id` list, upsert-ignore missing `branch_stock` rows (`quantity = 0`, `average_cost = 0`) in `variant_id ASC` order, then lock all affected `branch_stock` rows `ORDER BY variant_id ASC FOR UPDATE`.
  6. For each locked `branch_stock` row: compute new `quantity` (checking `numeric(12,3)` ceiling) and new 4-decimal half-up `average_cost`, save `branch_stock`, and insert one positive `grn` `stock_movements` row (`reference_type = goods_receipt`, `reference_id = grn.id`, `user_id = actor.id`, `quantity = incomingBaseQty`).
  7. Acquire next `grn_no` via `NextDocumentNumber` (conflict-ignore insert + `FOR UPDATE` on `document_counters`).
  8. Update `goods_receipts` to `status = posted`, `grn_no`, `posted_by`, `posted_at` and commit. Any exception rolls back all steps cleanly with zero counter gaps.
- **Atomic `AdjustStock` transaction:**
  1. Enter `TenantContext::runFor($actor->tenant_id)` and `DB::transaction`.
  2. If `quantity > 0`: upsert-ignore missing `branch_stock` row (`0.000`, `0.0000`) then lock row `FOR UPDATE`; compute `new_qty = existing + delta` (overflow check).
  3. If `quantity < 0`: lock existing `branch_stock` row `FOR UPDATE`; if row is absent or `existing + delta < 0`, fail with insufficient-stock validation error without creating a row.
  4. Persist updated `branch_stock.quantity` (leaving `average_cost` untouched) and insert the signed `adjustment` `stock_movements` row with `user_id` and trimmed `note`.
- **Global deadlock-free lock hierarchy:** `goods_receipts` -> `branch_stock` (`variant_id ASC`) -> `document_counters`. Phase 4 `CompleteSale` will follow `branch_stock` (`variant_id ASC`) -> `document_counters`, maintaining a strict partial order across all transactions.

## Jobs / webhooks
- None. All GRN posting, stock adjustments, weighted average cost recalculation, and counter increments execute synchronously inside PostgreSQL transactions to guarantee atomicity, zero-stock enforcement, and gap-free numbering.

## Invariants and open risks
- **Ledger-balance parity:** For every `(tenant_id, branch_id, variant_id)`, `SUM(stock_movements.quantity)` must always equal `branch_stock.quantity`; no Action or seeder may mutate `branch_stock` without a paired `stock_movements` row in the same transaction.
- **Zero-float arithmetic:** Every monetary, quantity, and cost calculation uses integer paisa or `bcmath` string arithmetic; passing PHP `float` values throws validation/argument errors.
- **Defense-in-depth immutability:** Posted `goods_receipts`, posted `goods_receipt_items`, and `stock_movements` are protected at four layers (Actions, Policies, Eloquent model hooks, and PostgreSQL triggers) so direct ORM or raw SQL tampering fails.
- **Concurrent lazy initialization:** Both `branch_stock` and `document_counters` use conflict-ignore upsert followed by `FOR UPDATE` (sorted by `variant_id ASC` for stock) to prevent duplicate-key exceptions and deadlocks under simultaneous first-time posts or adjustments.
- **Roadmap sync note:** Adding `tenant_id` to `goods_receipt_items` refines `docs/ROADMAP.md` §6 (which omitted `tenant_id` in the summary table) to uphold `CLAUDE.md` rule "Every business table has `tenant_id`"; update `docs/ROADMAP.md` §6 and Decision Log during ship.
- **Deferred risk (known open question in `docs/ROADMAP.md` §13 #1):** Because vendor returns and GRN voids are deferred to Next Release, a posting mistake on a GRN can only be quantity-corrected via `AdjustStock` in MVP (which does not alter `average_cost`); draft review before posting mitigates operational mistakes.
