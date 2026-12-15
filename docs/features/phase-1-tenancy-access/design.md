## Data model

All new tables use big-integer auto-increment primary keys (`id`) and standard nullable `created_at` / `updated_at` timestamps. Enum-like columns use strings backed by PHP string enums and PostgreSQL check constraints rather than native database enum types so future roles remain easy to add.

### `tenants`
| Column | Type | Null / Default | Constraints & indexes |
|---|---|---|---|
| `id` | bigint | not null, PK | Primary key |
| `name` | string (255) | not null | — |
| `status` | string (32) | not null, default `active` | Check constraint: must be `active` or `suspended` |
| `created_at`, `updated_at` | timestamp | nullable | — |

### `branches`
| Column | Type | Null / Default | Constraints & indexes |
|---|---|---|---|
| `id` | bigint | not null, PK | Primary key |
| `tenant_id` | bigint | not null | FK to `tenants.id` (restrict on delete); indexed |
| `name` | string (255) | not null | Unique composite index on `(tenant_id, name)` |
| `address` | text | nullable | — |
| `timezone` | string (64) | not null, default `Asia/Karachi` | Validated as IANA timezone at app layer |
| `receipt_header`, `receipt_footer` | text | nullable | — |
| `is_active` | boolean | not null, default `true` | — |
| `created_at`, `updated_at` | timestamp | nullable | — |
- Additional index: unique composite index on `(tenant_id, id)` to back cross-table composite foreign keys.

### `users` (additions to existing starter table)
Existing columns (`id`, `name`, globally unique `email`, `email_verified_at`, `password`, `remember_token`, timestamps) remain unchanged.
| Column | Type | Null / Default | Constraints & indexes |
|---|---|---|---|
| `tenant_id` | bigint | not null | FK to `tenants.id` (restrict on delete); indexed |
| `branch_id` | bigint | nullable | Indexed; part of composite FK below |
| `role` | string (32) | not null, default `cashier` | Check constraint: `shop_owner`, `manager`, or `cashier` |
| `is_active` | boolean | not null, default `true` | — |
- Composite FK: `(tenant_id, branch_id)` references `branches(tenant_id, id)` (restrict on delete); PostgreSQL match-simple allows null `branch_id` for owners while guaranteeing any non-null branch belongs to the same tenant.
- Role-branch check constraint: `role` must equal `shop_owner`, or `branch_id` must be not null.

## Migrations (in order)

Do not edit `0001_01_01_000000_create_users_table.php`. Run three new migrations in strict order:
1. **Create `tenants`:** Creates table with primary key, `name`, `status` (default `active`), timestamps, and status check constraint.
2. **Create `branches`:** Creates table with FK to `tenants.id`, index on `tenant_id`, unique index on `(tenant_id, name)`, and unique index on `(tenant_id, id)`.
3. **Add tenancy, branch, role, and active flag to `users`:** Adds `tenant_id` (initially nullable), `branch_id` (nullable), `role` (default `cashier`), and `is_active` (default `true`). If any legacy dev rows exist in `users` with null `tenant_id`, creates one fallback active tenant and backfills those rows with that `tenant_id` and role `shop_owner` (so null `branch_id` satisfies the role-branch rule); on an empty or fresh database this backfill is a no-op. Then alters `tenant_id` to not null, adds indexes on `tenant_id` and `branch_id`, attaches the `tenant_id` FK and composite `(tenant_id, branch_id)` FK, and adds both check constraints. Reversing drops the check constraints, both FKs, both indexes, and the four columns before rolling back `branches` and `tenants`.

## Access rules

- **Defense in depth:** Every policy requires an active actor (`is_active` true) and denies cross-tenant targets (`actor.tenant_id` must match target `tenant_id`). Beneath policies, `TenantScope` on `Branch` (and all future business models) fails closed when `TenantContext` is unset, while `User` applies tenant scoping whenever `TenantContext` is bound and stays passive before authentication so login, session hydration, and password reset work without recursion.
- **Role capability predicates** on `UserRole` / `User` mirror `docs/ROADMAP.md` §4: `shop_owner` holds all capabilities across all tenant branches; `manager` holds catalog, vendor, GRN, stock, above-limit discount, and cost/profit visibility scoped to their assigned branch; `cashier` holds checkout/shift capabilities scoped to their own branch and is denied catalog/stock/cost/profit/override/admin capabilities.

| Policy / Resource | Read (`viewAny` / `view`) | Create | Update | Activate / Deactivate | Delete |
|---|---|---|---|---|---|
| `TenantPolicy` (`tenants`) | `view`: any active user of the same tenant; cross-tenant denied | Not exposed to shop users | `shop_owner` of the same tenant (`name` only; never `status`) | Platform-only (out of scope) | Denied for all roles |
| `BranchPolicy` (`branches`) | `viewAny`: any active user (tenant-scoped); `view`: same tenant AND (`shop_owner` OR user's assigned `branch_id`); cross-tenant and other-branch staff denied | `shop_owner` only (within own tenant) | `shop_owner` of the same tenant only | Included in branch update (`is_active`) for same-tenant `shop_owner` | Denied for all roles |
| `UserPolicy` (`users`) | `viewAny`: `shop_owner` only; `view`: same tenant AND (`shop_owner` OR self); cross-tenant denied | `shop_owner` only (within own tenant) | `shop_owner` of the same tenant only | `deactivate`: same-tenant `shop_owner` AND target is not self; `activate`: same-tenant `shop_owner` | Denied for all roles |

## Endpoints / server actions

### HTTP endpoints & middleware
- **`ResolveTenantContext` middleware (`web` group, registered before `HandleInertiaRequests`):** Registered with singleton `TenantContext` in `AppServiceProvider`. For guest requests, passes through with `TenantContext` unset. For authenticated requests, verifies `user.is_active` is true and `user.tenant.status` is `active`; if either fails, logs out, invalidates session, regenerates CSRF token, clears `TenantContext`, and redirects to `/login` with a localized error. Otherwise sets `TenantContext` to `user.tenant_id`, runs the request inside a `try / finally` block, and always clears `TenantContext` on exit.
- **`POST /login` (`LoginRequest::authenticate`):** Rate-limits and validates credentials first. Wrong password always returns generic `auth.failed` (no account-status enumeration). Immediately after valid credentials succeed, checks `user.is_active` and `tenant.status`; if inactive or suspended, logs out, leaves the session guest, and throws a localized validation error on `email` (`account_inactive` or `tenant_suspended`).
- **`DELETE /settings/profile` removed:** Route deleted from `routes/settings.php`, `ProfileController::destroy` removed, and self-delete UI component removed from `settings/profile` page; requests return HTTP 404 or 405. `PATCH /settings/profile` remains restricted to `name` and `email` only.

### Backend Action classes (`app/Actions/`)
Every Action authorizes the actor via Gate/Policy first, derives `tenant_id` strictly from the actor (never from input), and returns the persisted model or throws authorization/validation errors.
| Action | Authorized actor | Key inputs & rules | Output / errors |
|---|---|---|---|
| `Tenancy\UpdateShopSettings` | Same-tenant `shop_owner` | Target `Tenant`, `name` (required string, max 255); ignores/forbids `status` | Updated `Tenant` / 403, validation error |
| `Branches\CreateBranch` | `shop_owner` | `name` (required, unique in tenant), optional `address`, `timezone` (valid IANA, default `Asia/Karachi`), optional `receipt_header`, `receipt_footer`, optional `is_active` (default true) | Created `Branch` / 403, validation error |
| `Branches\UpdateBranch` | Same-tenant `shop_owner` | Target `Branch`, same validated fields (`name` unique in tenant excluding self) | Updated `Branch` / 403, validation error |
| `Staff\CreateStaffUser` | `shop_owner` | `name`, lowercased globally unique `email`, `password` (hashed), `role`, `branch_id` (required same-tenant branch for `manager`/`cashier`; nullable same-tenant branch for `shop_owner`); forces `is_active` true | Created `User` / 403, validation error |
| `Staff\UpdateStaffUser` | Same-tenant `shop_owner` | Target `User`, `name`, unique `email` (excluding target), `role`, same-tenant `branch_id` (required if `manager`/`cashier`), optional `password`; blocks demoting sole active `shop_owner` | Updated `User` / 403, validation error |
| `Staff\DeactivateStaffUser` | Same-tenant `shop_owner` (not self) | Target `User`; blocks deactivating sole active `shop_owner`, sets `is_active` false, clears `remember_token`, deletes target's rows in `sessions` | Updated `User` / 403, validation error |
| `Staff\ActivateStaffUser` | Same-tenant `shop_owner` | Target `User`; sets `is_active` true | Updated `User` / 403 |

## State flow

- **Tenant lifecycle (`active` <-> `suspended`):** Tenants start `active`. Only future platform-owner tooling toggles `status`. Moving to `suspended` immediately blocks new logins and logs out existing sessions on their next web request; returning to `active` restores access for active users.
- **User lifecycle (`active` <-> `inactive`):** Staff accounts are created `active` and are never hard-deleted so future audit trails stay intact. Deactivation immediately clears `remember_token`, purges rows for that `user_id` in `sessions`, and blocks both new logins and any surviving session via `ResolveTenantContext`. Reactivation sets `is_active` true with existing tenant, role, and branch intact.
- **Concurrent sole-owner protection:** Whenever `UpdateStaffUser` demotes an active `shop_owner` or `DeactivateStaffUser` deactivates an active `shop_owner`, the Action runs inside a database transaction, acquires row-level update locks on all active `shop_owner` rows for that `tenant_id` ordered by `id` ascending, counts locked active owners, and rejects with a validation error if fewer than two remain. Two concurrent requests targeting the last two owners serialize on the lock so one succeeds and the second safely fails.
- **HTTP `TenantContext` lifecycle:** Request enters with context unset -> auth session hydrates `User` safely -> `ResolveTenantContext` checks active user and active tenant -> binds `tenant_id` -> downstream middleware (`HandleInertiaRequests`), controllers, and actions execute under tenant scope -> `finally` clears `TenantContext` even on exceptions or redirects. Non-HTTP callers use `TenantContext::runFor`, which restores the prior tenant ID (or unset state) in `finally`.

## Jobs / webhooks

None in Phase 1. Future queued jobs must bind tenant context explicitly via `TenantContext::runFor` because `TenantScope` fails closed when unset.

## Invariants and open risks

| Critical invariant | Database enforcement | App / Action / Middleware enforcement |
|---|---|---|
| Every branch and user belongs to a valid tenant | Not-null `tenant_id` FK to `tenants.id` (restrict) | `BelongsToTenant` auto-assigns `tenant_id`; Actions derive `tenant_id` from actor |
| No cross-tenant branch assignment on users | Unique `(tenant_id, id)` on `branches` + composite FK `(tenant_id, branch_id)` on `users` | `CreateStaffUser` / `UpdateStaffUser` validate branch exists in actor's tenant |
| `manager` and `cashier` always have a branch | Check constraint: `role` is `shop_owner` or `branch_id` not null | `UserRole::requiresBranch()` validation in staff Actions |
| Valid `tenants.status` and `users.role` values | PostgreSQL check constraints on both columns | PHP string enums (`TenantStatus`, `UserRole`) + Action validation |
| Branch names unique per shop, reusable across shops | Unique composite index on `branches(tenant_id, name)` | `CreateBranch` / `UpdateBranch` tenant-scoped uniqueness rule |
| Zero cross-tenant reads or writes | Composite FK prevents cross-tenant references | Fail-closed `TenantScope`, `User` context scope, Policies, `ResolveTenantContext` |
| Every shop retains at least one active `shop_owner` | — (multi-row invariant) | Transaction + ordered row-level locks on active owners in `UpdateStaffUser` & `DeactivateStaffUser` + no self-deactivate |
| Inactive users and suspended tenants cannot act | — | `LoginRequest::authenticate` (after password check), `ResolveTenantContext`, `DeactivateStaffUser` session/token purge, Policies require active actor |
| No hard deletion of staff or branches | Restrict-on-delete FKs | `DELETE /settings/profile` removed; `BranchPolicy::delete` & `UserPolicy::delete` always false |

**Open risks:**
- **Unscoped `User` queries outside HTTP:** Because `User`'s scope is passive when `TenantContext` is unset, future console commands or queued jobs querying `User` must bind `TenantContext::runFor` or filter `tenant_id` explicitly.
- **Future route groups:** Any non-`web` route group (e.g., future API endpoints) must explicitly attach `ResolveTenantContext` or authenticated queries will hit fail-closed `TenantScope`.
- **Non-database session drivers:** `DeactivateStaffUser` purges rows from the `sessions` table assuming the default `database` driver; if a cache/cookie driver is ever adopted, immediate mid-session eviction still relies on `ResolveTenantContext` on the next request.
- **Globally unique user emails:** Keeping `users.email` globally unique enables slug-free login for MVP, which means one email address cannot belong to two separate shops until multi-shop membership is designed later.
