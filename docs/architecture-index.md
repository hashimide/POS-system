# Architecture Index

> Compact map of implemented tables, models, middleware, policies, actions, routes, and seeders. Updated on every `/mh-ship` so future agents skip blind discovery.

## Database schema & constraints (PostgreSQL 16)
- `tenants` (`2026_12_15_000001`): `id`, `name`, `status` (default `active`, CHECK `active|suspended`), `timestamps`.
- `branches` (`2026_12_15_000002`): `id`, `tenant_id` (FK -> `tenants.id` restrict, indexed), `name`, `address`, `timezone` (default `Asia/Karachi`), `receipt_header`, `receipt_footer`, `is_active` (default `true`), `timestamps`; UNIQUE `(tenant_id, name)` and UNIQUE `(tenant_id, id)`.
- `users` (`0001_01_01_000000` + `2026_12_15_000003`): `id`, `tenant_id` (not null FK -> `tenants.id` restrict, indexed), `branch_id` (nullable, indexed), `name`, `email` (globally unique), `email_verified_at`, `password`, `role` (default `cashier`, CHECK `shop_owner|manager|cashier`), `is_active` (default `true`), `remember_token`, `timestamps`; composite FK `(tenant_id, branch_id) -> branches(tenant_id, id)` restrict; CHECK `(role = 'shop_owner' OR branch_id IS NOT NULL)`.
- Laravel starter tables: `password_reset_tokens`, `sessions` (database session driver), `cache`, `jobs`.

## Enums & Tenancy Core
- `app/Enums/TenantStatus.php`: `Active = 'active'`, `Suspended = 'suspended'`.
- `app/Enums/UserRole.php`: `ShopOwner = 'shop_owner'`, `Manager = 'manager'`, `Cashier = 'cashier'` with capability predicates (`requiresBranch`, `canManageStaff`, `canManageBranches`, `canManageShopSettings`, `canManageCatalog`, `canManageVendors`, `canManageStock`, `canViewCostsAndProfit`, `canOverrideCashierDiscount`, `canViewAllBranchReports`, `canViewBranchReports`, `canSell`, `canManageOwnShift`).
- `app/Support/TenantContext.php`: singleton registered in `AppServiceProvider`; `set(int|Tenant)` (rejects non-positive/unsaved), `id()`, `check()`, `clear()`, `runFor(int|Tenant, callable)` (`finally` restore).
- `app/Models/Scopes/TenantScope.php`: constrains `tenant_id` when `TenantContext::check()` is true; fails closed (`1 = 0`) when `failClosed: true` (default) and passive when `failClosed: false`.
- `app/Models/Concerns/BelongsToTenant.php`: fail-closed `TenantScope`, `withoutTenantScope()`, `tenant()`, auto-assigns `tenant_id` on `creating` (throws `LogicException` on context mismatch), blocks `tenant_id` mutation on `updating`.

## Models & Factories
- `app/Models/Tenant.php` (`TenantFactory`): `$fillable = ['name']`; `branches()`, `users()`, `isActive()`.
- `app/Models/Branch.php` (`BranchFactory`): uses `BelongsToTenant`; `$fillable = ['name', 'address', 'timezone', 'receipt_header', 'receipt_footer', 'is_active']`; `tenant()`, `users()`.
- `app/Models/User.php` (`UserFactory` — zero-arg default is active `shop_owner` on new active `Tenant`): uses `TenantScope(failClosed: false)`, `$fillable = ['name', 'email', 'password']`; `tenant()`, `branch()`, `isActive()`, `hasActiveAccess()`, `belongsToTenant()`, `isOwner()`, `isManager()`, `isCashier()`, `canAccessBranch()`, and role capability helpers.

## Middleware, Auth & Routes
- `bootstrap/app.php`: `ResolveTenantContext` appended to `web` before `HandleInertiaRequests` and prioritized before `SubstituteBindings` (`prependToPriorityList`), so route-model binding and `can:` checks execute inside bound `TenantContext`.
- `app/Http/Middleware/ResolveTenantContext.php`: verifies active user & active tenant on authenticated requests (else logs out, invalidates session, regenerates CSRF token, clears `TenantContext`, redirects to `/login`); binds `TenantContext` and clears in `finally`.
- `app/Http/Requests/Auth/LoginRequest.php`: stateless `Auth::once` credential check first (anti-enumeration), rejects inactive user / suspended tenant before `Auth::login`.
- `app/Http/Controllers/Auth/{PasswordResetLink,NewPassword}Controller.php`: blocks password-reset link issuance and completion for inactive users or suspended tenants.
- `routes/auth.php`, `routes/settings.php`, `routes/web.php`: public `/register` disabled; self-delete `DELETE /settings/profile` removed (`ProfileController::update` edits `name`/`email` only).

## Policies (`app/Policies/`)
- `TenantPolicy`: `view` (active same-tenant), `update` (active same-tenant `shop_owner`), `delete` (`false`).
- `BranchPolicy`: `viewAny` (active user), `view` (`canAccessBranch`), `create` / `update` (same-tenant `shop_owner`), `delete` (`false`).
- `UserPolicy`: `viewAny` / `create` / `update` / `activate` (same-tenant `shop_owner`), `view` (same-tenant `shop_owner` or self), `deactivate` (same-tenant `shop_owner`, not self), `delete` (`false`).

## Actions (`app/Actions/`)
- `Tenancy\UpdateShopSettings`: `shop_owner` updates own tenant `name` only.
- `Branches\CreateBranch`, `Branches\UpdateBranch`: `shop_owner` creates/updates branches with per-tenant unique `name` and valid IANA `timezone` (default `Asia/Karachi`).
- `Staff\CreateStaffUser`, `Staff\UpdateStaffUser`, `Staff\DeactivateStaffUser`, `Staff\ActivateStaffUser`: `shop_owner` staff lifecycle; enforces same-tenant `branch_id`, transactional `ORDER BY id FOR UPDATE` locking with `$freshTarget` reload & sole active `shop_owner` guard, and `remember_token` + `sessions` + `password_reset_tokens` purge on deactivation.

## Localization & Seeders
- `lang/{en,ur-Latn,ur}/messages.php`: key-parity enforced by `LocalizationScaffoldTest`.
- `database/seeders/DemoShopSeeder.php` (called by `DatabaseSeeder`): idempotent fictional shop (`Demo General Store`, `Main Branch`, `owner|manager|cashier@demo.pos.test`).
