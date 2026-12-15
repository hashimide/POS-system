# Architecture Index

> Compact map of implemented tables, models, middleware, policies, actions, routes, and seeders. Updated on every `/mh-ship` so future agents skip blind discovery.

## Database schema & constraints (PostgreSQL 16)
- `tenants` (`2026_12_15_000001`): `id`, `name`, `status` (default `active`, CHECK `active|suspended`), `timestamps`.
- `branches` (`2026_12_15_000002`): `id`, `tenant_id` (FK -> `tenants.id` restrict, indexed), `name`, `address`, `timezone` (default `Asia/Karachi`), `receipt_header`, `receipt_footer`, `is_active` (default `true`), `timestamps`; UNIQUE `(tenant_id, name)` and UNIQUE `(tenant_id, id)`.
- `users` (`0001_01_01_000000` + `2026_12_15_000003`): `id`, `tenant_id` (not null FK -> `tenants.id` restrict, indexed), `branch_id` (nullable, indexed), `name`, `email` (globally unique), `email_verified_at`, `password`, `role` (default `cashier`, CHECK `shop_owner|manager|cashier`), `is_active` (default `true`), `remember_token`, `timestamps`; composite FK `(tenant_id, branch_id) -> branches(tenant_id, id)` restrict; CHECK `(role = 'shop_owner' OR branch_id IS NOT NULL)`.
- `categories` (`2026_12_15_000004`): `id`, `tenant_id` (FK restrict, indexed), `parent_id` (nullable, indexed), `name`, `timestamps`; UNIQUE `(tenant_id, id)`, composite self-FK `(tenant_id, parent_id)` restrict, CHECK `parent_id <> id`, trimmed non-empty `name`; partial functional UNIQUE `(tenant_id, lower(name))` for roots and `(tenant_id, parent_id, lower(name))` for children.
- `units` (`2026_12_15_000005`): `id`, `tenant_id` (FK restrict, indexed), `code` (32, lowercase trimmed), `name` (100), `allows_decimal` (default `false`), `timestamps`; UNIQUE `(tenant_id, id)` and `(tenant_id, code)`.
- `products` (`2026_12_15_000006`): `id`, `tenant_id` (FK restrict, indexed), `category_id` (indexed, composite FK to `categories` restrict), `code` (64, uppercase trimmed), `name`, `name_ur` (nullable), `track_stock` (default `true`), `is_active` (default `true`), `timestamps`; UNIQUE `(tenant_id, id)` and `(tenant_id, code)`.
- `product_variants` (`2026_12_15_000007`): `id`, `tenant_id` (FK restrict, indexed), `product_id` & `unit_id` (indexed, composite FKs to `products`/`units` restrict), `name`, `reorder_level` `numeric(12,3)` (`>= 0`, default `0`), `is_active` (default `true`), `timestamps`; UNIQUE `(tenant_id, id)` and functional UNIQUE `(tenant_id, product_id, lower(name))`.
- `variant_packs` (`2026_12_15_000008`): `id`, `tenant_id` (FK restrict, indexed), `variant_id` (indexed, composite FK to `product_variants` restrict), `name`, `base_quantity` `numeric(12,3)` (`> 0`), `price_paisa` bigint (`>= 0`), `barcode` (128, nullable, trimmed), `is_active` (default `true`), `timestamps`; UNIQUE `(tenant_id, id)`, functional UNIQUE `(tenant_id, variant_id, lower(name))`, and partial functional UNIQUE `(tenant_id, lower(barcode)) WHERE barcode IS NOT NULL`.
- `vendors` (`2026_12_15_000009`): `id`, `tenant_id` (FK restrict, indexed), `code` (64, uppercase trimmed), `name`, `phone` (nullable), `address` (nullable), `is_active` (default `true`), `timestamps`; UNIQUE `(tenant_id, id)` and `(tenant_id, code)`.
- Laravel starter tables: `password_reset_tokens`, `sessions` (database session driver), `cache`, `jobs`.

## Enums, Tenancy & Support Core
- `app/Enums/TenantStatus.php`: `Active = 'active'`, `Suspended = 'suspended'`.
- `app/Enums/UserRole.php`: `ShopOwner = 'shop_owner'`, `Manager = 'manager'`, `Cashier = 'cashier'` with capability predicates (`requiresBranch`, `canManageStaff`, `canManageBranches`, `canManageShopSettings`, `canManageCatalog`, `canManageVendors`, `canManageStock`, `canViewCostsAndProfit`, `canOverrideCashierDiscount`, `canViewAllBranchReports`, `canViewBranchReports`, `canSell`, `canManageOwnShift`).
- `app/Support/TenantContext.php`: singleton registered in `AppServiceProvider`; `set(int|Tenant)`, `id()`, `check()`, `clear()`, `runFor(int|Tenant, callable)` (`finally` restore).
- `app/Support/Money.php`: float-free PKR/paisa helper (`parsePkrToPaisa`, `formatDecimal`, `formatPkr`).
- `app/Support/Quantity.php`: float-free `numeric(12,3)` validator/normalizer (`normalize`, `hasFraction`).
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
- `Vendor` (`VendorFactory` with `forTenant`, `inactive`): `BelongsToTenant`.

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

## Actions (`app/Actions/`)
- `Tenancy\UpdateShopSettings`, `Branches\{CreateBranch,UpdateBranch}`, `Staff\{CreateStaffUser,UpdateStaffUser,DeactivateStaffUser,ActivateStaffUser}`: shop, branch, and staff lifecycle with `FOR UPDATE` sole-owner protection and deactivation session/token purge.
- `Catalog\SeedDefaultUnits`: idempotently seeds `pcs`, `dozen`, `kg`, `g`, `l` per tenant without overwriting existing units.
- `Catalog\{CreateCategory,UpdateCategory,CreateUnit,UpdateUnit,CreateProduct,UpdateProduct,CreateProductVariant,UpdateProductVariant,CreateVariantPack,UpdateVariantPack}`: tenant-locked (`tenants FOR UPDATE`) inside `TenantContext::runFor`, PostgreSQL `lower(?)` case-folding, cycle prevention, decimal-mode enforcement, SQL `MAX` auto-generated `PRD-0001` codes, strict integer `price_paisa`, and `is_active` soft deactivation.
- `Catalog\FindVariantPackByBarcode`: active same-tenant case-insensitive barcode lookup eager-loading `variant.product` and `variant.unit` (`$onlyActive = true` requires pack, variant, and product all active).
- `Vendors\{CreateVendor,UpdateVendor}`: tenant-locked vendor CRUD with SQL `MAX` auto-generated `VND-0001` codes and `is_active` soft deactivation.

## Localization & Seeders
- `lang/{en,ur-Latn,ur}/messages.php`: 29 keys with strict parity enforced by `LocalizationScaffoldTest`.
- `database/seeders/DemoShopSeeder.php` (called by `DatabaseSeeder`): idempotent fictional shop (`Demo General Store`, `Main Branch`, 3 staff accounts, 5 standard units, `Stationery`/`Writing Instruments`/`Groceries`, Pencil 3-pack example, loose Basmati Rice, and 2 fictional vendors).
