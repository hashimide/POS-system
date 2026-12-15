# Review — Phase 1: Shops, Branches & Access (`phase-1-tenancy-access`)

- **Commit range:** `develop...HEAD` (`1f49b46`)
- **Reviewers run:** Judge, Breaker (Pixel skipped: Phase 1 is backend-first; only a 3-line removal of `<DeleteUser />` on `settings/profile.tsx` and no UI dev server running).

---

## Round 1

### Judge — `[NEEDS CHANGES]`
- **Must-fix:**
  - `app/Actions/Staff/CreateStaffUser.php:45` — Passing `'branch_id' => ''` skips Laravel's non-implicit `integer` rule, bypasses `$branchId === null`, and crashes PostgreSQL with `QueryException`. Normalize `''` to `null` before validation and cast non-null IDs to `int`.
  - `app/Actions/Staff/UpdateStaffUser.php:52` — Same empty-string `branch_id` crash as `CreateStaffUser`. Normalize `''` to `null` before validation and cast non-null IDs to `int`.
  - `app/Support/TenantContext.php:13` — Casting `$tenant->getKey()` directly with `(int)` silently sets `$this->tenantId = 0` (`check() === true`) for an unsaved `Tenant`. Reject `null` / non-positive IDs by throwing `InvalidArgumentException`.
  - `app/Models/User.php:96` — `belongsToTenant(Tenant|int $tenant)` casts both IDs with `(int)`, matching `0 === 0` on unsaved models and throwing `TypeError` when `$branch->tenant_id` or `$target->tenant_id` is `null`. Accept `Tenant|int|null` and return `false` when either side is `null`.
- **Nits (not auto-fixed unless requested):**
  - `app/Http/Middleware/ResolveTenantContext.php:27` — `(nit)` Guest requests return early without clearing any stale `TenantContext`.
  - `resources/js/components/delete-user.tsx:21` — `(nit)` Unused starter-kit component remains in the tree and still calls removed `route('profile.destroy')`.
  - `app/Policies/UserPolicy.php:31` — `(nit)` `messages.cannot_deactivate_self` is unused in `app/` because `deactivate()` returns `bool` instead of `Response::deny(...)`.

### Breaker — `1 P0, 4 P1, 2 P2`
- **P0 Critical:**
  1. `bootstrap/app.php:16-22` — `ResolveTenantContext` runs after `SubstituteBindings` and `Authorize`, causing cross-tenant `User` route-model binding and breaking `BelongsToTenant` route-model bindings (`404`). Fix: `$middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenantContext::class)`.
- **P1 High:**
  2. `app/Policies/{Tenant,Branch,User}Policy.php`, `app/Models/User.php` — Policies and Actions never verify `tenant.status`, allowing active users of a suspended tenant to act outside `ResolveTenantContext`. Fix: add `User::hasActiveAccess()` checking `$this->isActive() && ($this->tenant?->isActive() ?? false)` and enforce in Policies and capability predicates.
  3. `app/Http/Controllers/Auth/{PasswordResetLink,NewPassword}Controller.php`, `app/Actions/Staff/DeactivateStaffUser.php` — Deactivated staff and suspended-tenant users can request/complete password resets, mutating `password` and restoring `remember_token`. Fix: block reset link sending and reset completion for inactive/suspended accounts, and purge `password_reset_tokens` on deactivation.
  4. `app/Actions/Staff/{Deactivate,Update,Activate}StaffUser.php` — Stale `$target` Eloquent model causes silent no-op writes under concurrent state changes (and stale `$target->branch_id` reads). Fix: lock and reload `$freshTarget` in deterministic `ORDER BY id FOR UPDATE` inside `DB::transaction()`.
  5. `app/Models/Concerns/BelongsToTenant.php`, `app/Models/Branch.php`, `app/Models/Tenant.php` — `Branch::$fillable` exposes `tenant_id`, `Tenant::$fillable` exposes `status`, and `BelongsToTenant` does not block mismatched `tenant_id` on `creating` or `tenant_id` mutation on `updating`. Fix: remove `tenant_id`/`status` from `$fillable` and enforce immutable/context-matching `tenant_id` in `BelongsToTenant`.
- **P2 Polish (not auto-fixed unless requested):**
  6. `app/Http/Middleware/ResolveTenantContext.php:25-29` — Does not clear stale `TenantContext` on guest requests.
  7. `app/Actions/{Branches,Staff}/*.php` — Concurrent duplicate branch names or staff emails throw unhandled HTTP 500 `UniqueConstraintViolationException` instead of 422 `ValidationException` (DB integrity still enforced).

---

## Round 2 (after `edbc318`)

### Judge — `[MERGE READY]`
- All 4 Round 1 must-fix items verified resolved with no regressions.

### Breaker — `PASS — 0 P0, 0 P1 remaining`
- **P0 #1 (`bootstrap/app.php`)**: Verified resolved (`prependToPriorityList(SubstituteBindings::class, ResolveTenantContext::class)`).
- **P1 #2 (`User::hasActiveAccess()`, Policies)**: Verified resolved.
- **P1 #3 (`PasswordResetLinkController`, `NewPasswordController`, `DeactivateStaffUser`)**: Verified resolved.
- **P1 #4 (`DeactivateStaffUser`, `UpdateStaffUser`, `ActivateStaffUser` row locking & fresh reload)**: Verified resolved.
- **P1 #5 (`BelongsToTenant` immutability/context guards, `Branch`/`Tenant` `$fillable`, `DemoShopSeeder`)**: Verified resolved.
- **Remaining optional polish (P2 / nits):** P2 #6 (clear stale `TenantContext` on guest requests), P2 #7 (map concurrent `UniqueConstraintViolationException` to 422 `ValidationException`), unused `resources/js/components/delete-user.tsx`, and unused `messages.cannot_deactivate_self` key in `UserPolicy::deactivate`.
