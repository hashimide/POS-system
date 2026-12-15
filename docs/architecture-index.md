# Architecture Index

> Compact map of implemented tables, models, middleware, policies, actions, routes, and seeders. Updated on every `/df-ship` so future agents skip blind discovery.

## Database schema & constraints (PostgreSQL 16)
- `tenants` (`2026_12_15_000001`): `id`, `name`, `status` (default `active`, CHECK `active|suspended`), `timestamps`.
- `branches` (`2026_12_15_000002`): `id`, `tenant_id` (FK -> `tenants.id` restrict, indexed), `name`, `address`, `timezone` (default `Asia/Karachi`), `receipt_header`, `receipt_footer`, `is_active` (default `true`), `timestamps`; UNIQUE `(tenant_id, name)` and UNIQUE `(tenant_id, id)`.
- `users` (`0001_01_01_000000` + `2026_12_15_000003` + `000010`): `id`, `tenant_id` (not null FK -> `tenants.id` restrict, indexed), `branch_id` (nullable, indexed), `name`, `email` (globally unique), `email_verified_at`, `password`, `role` (default `cashier`, CHECK `shop_owner|manager|cashier`), `is_active` (default `true`), `remember_token`, `timestamps`; UNIQUE `(tenant_id, id)`; composite FK `(tenant_id, branch_id) -> branches(tenant_id, id)` restrict; CHECK `(role = 'shop_owner' OR branch_id IS NOT NULL)`.
- `categories` (`2026_12_15_000004`): `id`, `tenant_id` (FK restrict, indexed), `parent_id` (nullable, indexed), `name`, `timestamps`; UNIQUE `(tenant_id, id)`, composite self-FK `(tenant_id, parent_id)` restrict, CHECK `parent_id <> id`, trimmed non-empty `name`; partial functional UNIQUE `(tenant_id, lower(name))` for roots and `(tenant_id, parent_id, lower(name))` for children.
- `units` (`2026_12_15_000005`): `id`, `tenant_id` (FK restrict, indexed), `code` (32, lowercase trimmed), `name` (100), `allows_decimal` (default `false`), `timestamps`; UNIQUE `(tenant_id, id)` and `(tenant_id, code)`.
- `products` (`2026_12_15_000006`): `id`, `tenant_id` (FK restrict, indexed), `category_id` (indexed, composite FK to `categories` restrict), `code` (64, uppercase trimmed), `name`, `name_ur` (nullable), `track_stock` (default `true`), `is_active` (default `true`), `timestamps`; UNIQUE `(tenant_id, id)` and `(tenant_id, code)`.
- `product_variants` (`2026_12_15_000007`): `id`, `tenant_id` (FK restrict, indexed), `product_id` & `unit_id` (indexed, composite FKs to `products`/`units` restrict), `name`, `reorder_level` `numeric(12,3)` (`>= 0`, default `0`), `is_active` (default `true`), `timestamps`; UNIQUE `(tenant_id, id)` and functional UNIQUE `(tenant_id, product_id, lower(name))`.
- `variant_packs` (`2026_12_15_000008` + `000010`): `id`, `tenant_id` (FK restrict, indexed), `variant_id` (indexed, composite FK to `product_variants` restrict), `name`, `base_quantity` `numeric(12,3)` (`> 0`), `price_paisa` bigint (`>= 0`), `barcode` (128, nullable, trimmed), `is_active` (default `true`), `timestamps`; UNIQUE `(tenant_id, id)`, `(tenant_id, variant_id, id)`, functional UNIQUE `(tenant_id, variant_id, lower(name))`, and partial functional UNIQUE `(tenant_id, lower(barcode)) WHERE barcode IS NOT NULL`.
- `vendors` (`2026_12_15_000009`): `id`, `tenant_id` (FK restrict, indexed), `code` (64, uppercase trimmed), `name`, `phone` (nullable), `address` (nullable), `is_active` (default `true`), `timestamps`; UNIQUE `(tenant_id, id)` and `(tenant_id, code)`.
- `document_counters` (`2026_12_15_000011`): `id`, `tenant_id`, `branch_id` (composite FK -> `branches` restrict), `type` (CHECK `grn|receipt`), `last_number` (`>= 0`, default `0`), `timestamps`; UNIQUE `(tenant_id, branch_id, type)`.
- `goods_receipts` (`2026_12_15_000012`): `id`, `tenant_id`, `branch_id`, `vendor_id`, `grn_no` (nullable, partial UNIQUE `(tenant_id, branch_id, grn_no)`), `vendor_invoice_no` (nullable trimmed), `received_on`, `status` (CHECK `draft|posted`), `posted_by` (composite FK -> `users`), `posted_at`, `timestamps`; composite FKs to `branches`/`vendors`/`users`, draft/posted consistency CHECK, `BEFORE UPDATE/DELETE` trigger blocking posted mutations.
- `goods_receipt_items` (`2026_12_15_000013`): `id`, `tenant_id`, `goods_receipt_id` (composite FK -> `goods_receipts` cascade), `variant_id` (composite FK -> `product_variants` restrict), `variant_pack_id` (3-col composite FK -> `variant_packs(tenant_id, variant_id, id)` restrict), `quantity` `numeric(12,3)` (`> 0`), `base_quantity_per_pack` `numeric(12,3)` (`> 0`), `unit_cost` `numeric(14,4)` (`>= 0`), `line_total_paisa` bigint (`>= 0`), `timestamps`; `BEFORE INSERT/UPDATE/DELETE` trigger locking parent `goods_receipts` `FOR SHARE` and blocking mutations on posted receipts.
- `branch_stock` (`2026_12_15_000014`): `id`, `tenant_id`, `branch_id`, `variant_id`, `quantity` `numeric(12,3)` (`>= 0`, default `0`), `average_cost` `numeric(14,4)` (`>= 0`, default `0`), `timestamps`; composite FKs to `branches`/`product_variants`; UNIQUE `(tenant_id, branch_id, variant_id)`.
- `stock_movements` (`2026_12_15_000015`): `id`, `tenant_id`, `branch_id`, `variant_id`, `type` (CHECK `grn|adjustment|sale`), `quantity` `numeric(12,3)` (`<> 0`), `reference_type`, `reference_id`, `user_id`, `note`, `timestamps`; composite FKs to `branches`/`product_variants`/`users`, GRN/adjustment/ref CHECKs, unconditional `BEFORE UPDATE/DELETE` immutability trigger.
- `shifts` (`2026_12_16_000016`): `id`, `tenant_id`, `branch_id`, `user_id`, `closed_by` (nullable), `opened_at`, `closed_at` (nullable), `opening_cash_paisa` (`>= 0`), `expected_cash_paisa` (nullable signed bigint), `counted_cash_paisa` (nullable `>= 0`), `note` (nullable trimmed), `timestamps`; composite FKs to `branches`/`users` (`user_id`, `closed_by`); UNIQUE `(tenant_id, id)`, UNIQUE `(tenant_id, branch_id, id)` (4b `sales` seam), partial UNIQUE `(tenant_id, user_id) WHERE closed_at IS NULL`; state-consistency CHECK; `BEFORE UPDATE/DELETE` trigger blocking deletes, closed edits, core-field edits, and non-closing updates.
- `cash_movements` (`2026_12_16_000017`): `id`, `tenant_id`, `shift_id`, `direction` (CHECK `in|out`), `amount_paisa` (`> 0`), `reason` (non-empty trimmed), `user_id`, `timestamps`; composite FKs to `shifts`/`users`; unconditional `BEFORE UPDATE/DELETE` append-only trigger and `BEFORE INSERT` parent `shifts FOR SHARE` open-shift trigger.
- Laravel starter tables: `password_reset_tokens`, `sessions` (database session driver), `cache`, `jobs`.

## Enums, Tenancy & Support Core
- `app/Enums/TenantStatus.php`: `Active = 'active'`, `Suspended = 'suspended'`.
- `app/Enums/UserRole.php`: `ShopOwner = 'shop_owner'`, `Manager = 'manager'`, `Cashier = 'cashier'` with capability predicates (`requiresBranch`, `canManageStaff`, `canManageBranches`, `canManageShopSettings`, `canManageCatalog`, `canManageVendors`, `canManageStock`, `canViewCostsAndProfit`, `canOverrideCashierDiscount`, `canViewAllBranchReports`, `canViewBranchReports`, `canSell`, `canManageOwnShift`).
- `app/Enums/GoodsReceiptStatus.php` (`Draft`, `Posted`), `StockMovementType.php` (`Grn`, `Adjustment`, `Sale`), `DocumentCounterType.php` (`Grn` -> `GRN-`, `Receipt` -> `RCP-`, 6-digit `format`), `CashMovementDirection.php` (`In`, `Out`).
- `app/Support/TenantContext.php`: singleton registered in `AppServiceProvider`; `set(int|Tenant)`, `id()`, `check()`, `clear()`, `runFor(int|Tenant, callable)` (`finally` restore).
- `app/Support/Money.php`: float-free PKR/paisa helper (`parsePkrToPaisa`, `parseWholePaisa`, `addExact`, `subtractExact`, `addPaisa`, `subtractPaisa`, `formatDecimal`, `formatPkr`).
- `app/Support/Quantity.php`: float-free BCMath `numeric(12,3)` helper (`normalize`, `normalizeSigned`, `add`, `multiplyExact`, `compare`, `hasFraction`).
- `app/Support/Cost.php`: float-free BCMath `numeric(14,4)` costing helper (`normalize`, `multiplyExactValue`, `addExactValues`, `lineTotalPaisa` half-up, `weightedAverage` exact integer remainder half-up).
- `app/Models/Scopes/TenantScope.php` & `app/Models/Concerns/BelongsToTenant.php`: fail-closed global tenant scope, `withoutTenantScope()`, `tenant()`, auto-assigns `tenant_id` on `creating`, blocks `tenant_id` mutation on `updating`.

## Models & Factories (`app/Models/`, `database/factories/`)
- `Tenant` (`TenantFactory`): `$fillable = ['name']`; relations `branches`, `users`, `categories`, `units`, `products`, `productVariants`, `variantPacks`, `vendors`; `isActive()`.
- `Branch` (`BranchFactory`): `BelongsToTenant`; `tenant()`, `users()`.
- `User` (`UserFactory` — default active `shop_owner` on new active `Tenant`): `TenantScope(failClosed: false)`; `tenant()`, `branch()`, `isActive()`, `hasActiveAccess()`, `belongsToTenant()`, role helpers.
- `Category` (`CategoryFactory` with `forTenant`, `childOf`): `BelongsToTenant`; `parent()`, `children()`, `products()`.
- `Unit` (`UnitFactory` with `forTenant`, `decimal`): `BelongsToTenant`; `variants()`.
- `Product` (`ProductFactory` with `forTenant`, `forCategory`, `inactive`): `BelongsToTenant`; `category()`, `variants()`.
- `ProductVariant` (`ProductVariantFactory` with `forTenant`, `forProduct`, `forUnit`, `inactive`): `BelongsToTenant`; `reorder_level` cast `decimal:3`; `product()`, `unit()`, `packs()`.
- `VariantPack` (`VariantPackFactory` with `forTenant`, `forVariant`, `inactive`): `BelongsToTenant`; `base_quantity` cast `decimal:3`, `price_paisa` cast `integer`; `variant()`.
- `Vendor` (`VendorFactory` with `forTenant`, `inactive`): `BelongsToTenant`; `goodsReceipts()`.
- `DocumentCounter` (`DocumentCounterFactory`), `GoodsReceipt` (`GoodsReceiptFactory`, immutable when `posted`), `GoodsReceiptItem` (`GoodsReceiptItemFactory`, immutable when parent `posted`), `BranchStock` (`BranchStockFactory`, table `branch_stock`), `StockMovement` (`StockMovementFactory`, strictly append-only): all `BelongsToTenant` with inverse relations on `Tenant`, `Branch`, `ProductVariant`, `Vendor`.
- `Shift` (`ShiftFactory`, immutable when closed / no-delete / `isOpen`/`isClosed`/`variancePaisa`), `CashMovement` (`CashMovementFactory`, strictly append-only): `BelongsToTenant` with inverse relations on `Tenant`, `Branch`, `User`.

## Middleware, Auth & Routes
- `bootstrap/app.php`: `ResolveTenantContext` appended to `web` before `HandleInertiaRequests` and prioritized before `SubstituteBindings`.
- `app/Http/Middleware/ResolveTenantContext.php`: enforces active user & active tenant on authenticated requests (else logs out, invalidates session, regenerates CSRF, clears `TenantContext`, redirects `/login`); binds/clears `TenantContext` in `finally`.
- `app/Http/Requests/Auth/LoginRequest.php` & `Auth/{PasswordResetLink,NewPassword}Controller.php`: rejects inactive users / suspended tenants without account enumeration.
- `routes/auth.php`, `routes/settings.php`, `routes/web.php`: public `/register` and self-delete `DELETE /settings/profile` disabled.

## Policies (`app/Policies/`)
- `TenantPolicy`: `view` (active same-tenant), `update` (same-tenant `shop_owner`), `delete` (`false`).
- `BranchPolicy`: `viewAny` (active user), `view` (`canAccessBranch`), `create`/`update` (same-tenant `shop_owner`), `delete` (`false`).
- `UserPolicy`: `viewAny`/`create`/`update`/`activate` (same-tenant `shop_owner`), `view` (`shop_owner` or self), `deactivate` (`shop_owner`, not self), `delete` (`false`).
- `CategoryPolicy`, `UnitPolicy`, `ProductPolicy`, `ProductVariantPolicy`, `VariantPackPolicy`: `viewAny`/`view` (active same-tenant `shop_owner`/`manager`/`cashier`), `create`/`update` (active same-tenant `shop_owner`/`manager`), `delete` (`false`).
- `VendorPolicy`: `viewAny`/`view`/`create`/`update` (active same-tenant `shop_owner`/`manager`; `cashier` denied), `delete` (`false`).
- `GoodsReceiptPolicy`: `viewAny`/`create` (`canManageStock` + branch access), `view` (`canManageStock` + same-tenant + `canAccessBranch`), `update`/`delete`/`post` (same + `isDraft()`); `cashier` denied.
- `BranchStockPolicy`: `viewAny`/`view` (`canManageStock` + `canViewCostsAndProfit` + branch access), `adjust` (`canManageStock` + `canAccessBranch`), `create`/`update`/`delete` (`false`); `cashier` denied.
- `StockMovementPolicy`: `viewAny`/`view` (`canManageStock` + branch access), `create`/`update`/`delete` (`false`); `cashier` denied.
- `ShiftPolicy`: `viewAny`/`create` (`canManageOwnShift` + branch access), `view` (owner all tenant branches; manager assigned branch; cashier own shift in assigned branch), `recordCashMovement`/`close` (open shift + `view`), `update`/`delete` (`false`).
- `CashMovementPolicy`: `viewAny` (`canManageOwnShift`), `view` (tenant-safe parent shift resolution + `ShiftPolicy::view`), `create` (`ShiftPolicy::recordCashMovement` when shift given), `update`/`delete` (`false`).

## Actions (`app/Actions/`)
- `Tenancy\UpdateShopSettings`, `Branches\{CreateBranch,UpdateBranch}`, `Staff\{CreateStaffUser,UpdateStaffUser,DeactivateStaffUser,ActivateStaffUser}`: shop, branch, and staff lifecycle with `FOR UPDATE` sole-owner protection and deactivation session/token purge.
- `Catalog\SeedDefaultUnits`: idempotently seeds `pcs`, `dozen`, `kg`, `g`, `l` per tenant without overwriting existing units.
- `Catalog\{CreateCategory,UpdateCategory,CreateUnit,UpdateUnit,CreateProduct,UpdateProduct,CreateProductVariant,UpdateProductVariant,CreateVariantPack,UpdateVariantPack}`: tenant-locked (`tenants FOR UPDATE`) inside `TenantContext::runFor`, PostgreSQL `lower(?)` case-folding, cycle prevention, decimal-mode enforcement, SQL `MAX` auto-generated `PRD-0001` codes, strict integer `price_paisa`, and `is_active` soft deactivation.
- `Catalog\FindVariantPackByBarcode`: active same-tenant case-insensitive barcode lookup eager-loading `variant.product` and `variant.unit` (`$onlyActive = true` requires pack, variant, and product all active).
- `Vendors\{CreateVendor,UpdateVendor}`: tenant-locked vendor CRUD with SQL `MAX` auto-generated `VND-0001` codes and `is_active` soft deactivation.
- `DocumentCounters\NextDocumentNumber`: transaction-required, `insertOrIgnore` + `FOR UPDATE` gap-free per-branch document numbering (`GRN-000001`, `RCP-000001`).
- `Purchasing\{CreateDraftGoodsReceipt,UpdateDraftGoodsReceipt,DeleteDraftGoodsReceipt,PostGoodsReceipt}`: draft GRN CRUD (server-snapshotted `base_quantity_per_pack` & half-up `line_total_paisa`, active/tracked validation) and atomic `PostGoodsReceipt` (`goods_receipts` -> `goods_receipt_items` -> `branch_stock variant_id ASC` -> `document_counters` lock hierarchy, aggregated 4-decimal half-up weighted average cost, `grn` `stock_movements`).
- `Stock\AdjustStock`: branch-authorized atomic stock adjustment (mandatory trimmed `note`, blocks negative balances without creating rows, preserves `average_cost`, permits write-offs on deactivated tracked items, appends `adjustment` `stock_movements`).
- `Shifts\{CalculateShiftCashSales,OpenShift,RecordCashMovement,CloseShift}`: shift lifecycle (`users FOR UPDATE` + partial unique index one-open-shift-per-user on `OpenShift`; `shifts FOR UPDATE` on `RecordCashMovement`/`CloseShift`; PostgreSQL exact `::text` sum + BCMath int64 reconciliation `opening + cash_sales + cash_in - cash_out` via injectable `CalculateShiftCashSales` seam returning `'0'` in 4a).

## Localization & Seeders
- `lang/{en,ur-Latn,ur}/messages.php`: 56 keys with strict parity enforced by `LocalizationScaffoldTest`.
- `database/seeders/DemoShopSeeder.php` (called by `DatabaseSeeder`): idempotent fictional shop (`Demo General Store`, `Main Branch`, 3 staff accounts, 5 standard units, `Stationery`/`Writing Instruments`/`Groceries`, Pencil 3-pack example, loose Basmati Rice, 2 fictional vendors, and posted opening GRN `DEMO-OPEN-0001` / `GRN-000001` receiving initial Pencil and Basmati Rice stock via real Actions).
