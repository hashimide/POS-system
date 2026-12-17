# Phase 6A — App Shell, Design System & Admin Screens

- **Slug:** phase-6a-shell-admin
- **Tier:** Risky (chosen by user)
- **Tier reason:** Staff authentication/deactivation, role-based access control, tenant isolation, `cashier_max_discount_bps` exact conversion, and safe Inertia serialization.
- **Status:** shipped
- **Created:** 2026-12-17
- **Decisions log:**
  - 2026-12-17: User confirmed tier `Risky` and locked compact `shadcn` UI direction (collapsible inset sidebar 220px/52px + 48px header, Warm Zinc + Emerald light/dark palette, 440px slide-over Sheet drawer for admin Create/Edit).
  - 2026-12-17: User approved plan; started build on `feature/phase-6a-shell-admin`.

## Context & Verified Facts

- **Stack & constraints:** Laravel 12 (PHP 8.4), PostgreSQL 16 (tests run on real `pos_testing`), Inertia.js v2 + React 19 + Tailwind CSS v4 + Radix UI + Lucide icons (`@radix-ui/react-{dialog,select,dropdown-menu,avatar,checkbox,separator,tooltip}` already installed; no new npm packages needed).
- **Middleware ordering (`bootstrap/app.php`):** `ResolveTenantContext` runs before `SubstituteBindings` and `HandleInertiaRequests` on `web`, guaranteeing active user + active tenant and bound `TenantContext` before route model binding and Inertia prop sharing.
- **Verified Phase 1 Actions (reused directly, zero business logic in controllers):**
  - `UpdateShopSettings::execute(User $actor, Tenant $tenant, array $input)` — updates `name` and optional integer `cashier_max_discount_bps` (`0..10000`); never alters `status`.
  - `CreateBranch::execute(User $actor, array $input)` & `UpdateBranch::execute(User $actor, Branch $branch, array $input)` — `name` (unique per tenant), `address`, `timezone` (default `Asia/Karachi`, validated `timezone:all`), `receipt_header`, `receipt_footer`, `is_active`.
  - `CreateStaffUser::execute`, `UpdateStaffUser::execute`, `DeactivateStaffUser::execute`, `ActivateStaffUser::execute` — email lowercased/trimmed, role enum (`shop_owner|manager|cashier`), branch required for non-owners and verified in tenant, `FOR UPDATE` sole-active-owner guard, session + password reset token purge on deactivation.
- **Verified Policies:** `TenantPolicy` (`view`: active same-tenant; `update`: same-tenant `shop_owner`), `BranchPolicy` (`viewAny`: active user; `view`: `canAccessBranch`; `create`/`update`: same-tenant `shop_owner`), `UserPolicy` (`viewAny`/`create`/`update`/`activate`: same-tenant `shop_owner`; `deactivate`: same-tenant `shop_owner` excluding self).
- **Verified starter-kit seams to preserve:** `DashboardTest` (`GET /dashboard`), `ProfileUpdateTest` (`/settings/profile` reads `auth.user.name`, `auth.user.email`, `auth.user.email_verified_at`), `AuthenticationTest` (`/login` -> `auth/login`), `RegistrationDisabledTest` (`GET /` -> `welcome` and `GET /login` -> `auth/login`, no `/register`), `LocalizationScaffoldTest` (exact key parity across `lang/{en,ur-Latn,ur}/messages.php`).
- **Confirmed frontend gaps:** `HandleInertiaRequests` currently leaks raw `$request->user()` and random `quote`; `AppSidebar` includes starter `Repository`/`Documentation` links; `AppLogo` hardcodes `"Laravel Starter Kit"`; `login.tsx` leaves the `remember` checkbox unwired; `resources/js/components/ui/table.tsx` and `textarea.tsx` do not exist yet.

## Decisions

- **Discount cap input contract:** Shop Settings accepts `cashier_max_discount_percent` as a string (`0` to `100`, up to 2 decimal places) and converts it server-side via exact string-digit helpers added to `App\Support\Money` (`parsePercentToBps` / `formatBpsAsPercent`, zero float math) before passing integer `cashier_max_discount_bps` to `UpdateShopSettings`. Server also sends formatted percent string to React so client never performs float division.
- **Branches nav vs. direct URL access:** Hide the `Admin` sidebar group for managers and cashiers (only render links when the user holds the corresponding management capability). If a manager or cashier visits `GET /admin/branches` directly, `BranchPolicy::viewAny` permits access, the query filters strictly to their own `branch_id`, and `canCreate`/`canEdit` props are `false` (mutations return `403`).
- **Planned 6B–6E navigation items:** Omit unbuilt 6B–6E routes from the sidebar in 6A so there are zero dead links; structure `NavMain` around `NavGroup[]` (`POS` + `Admin`) so 6B–6E screens append cleanly without refactoring the shell.
- **Welcome route (`/`):** Keep `GET /` rendering Inertia component `welcome` (preserving `RegistrationDisabledTest`), restyled with the new POS palette and zero Laravel starter boilerplate.

## Architecture & Data Design

### Data model & constraints

- No schema changes required. All columns, per-tenant unique indexes, composite FKs, and CHECK constraints already exist on `tenants`, `branches`, `users`, `shifts`, `sales`, `products`, and `vendors`.
- **Inertia shared props contract (`HandleInertiaRequests`):**
  - `name`: app name fallback. Remove `quote`.
  - `auth.user`: `null` for guests; for authenticated users, explicit allowlist projection ONLY (`id`, `name`, `email`, `email_verified_at`, `role`, `branch_id`, `is_active`) — never serialize `password`, `remember_token`, or raw Eloquent relations.
  - `tenant`: `null` for guests; for authenticated users, explicit projection (`id`, `name`, `status`, `cashier_max_discount_bps`, `cashier_max_discount_percent`).
  - `activeBranch`: `null` for guests and unassigned owners ("All Branches"); for branch-assigned users, explicit projection (`id`, `name`, `timezone`, `is_active`).
  - `capabilities`: `null` for guests; for authenticated users, boolean flags derived from `User` capability methods (`canManageShopSettings`, `canManageBranches`, `canManageStaff`, `canManageCatalog`, `canManageVendors`, `canManageStock`, `canViewCostsAndProfit`, `canOverrideCashierDiscount`, `canViewBranchReports`, `canViewAllBranchReports`, `canSell`, `canManageOwnShift`).
  - `flash`: lazy closures for `success` and `error` session keys.
  - `locale` + `translations`: `app()->getLocale()` and `trans('messages')` consumed via a shared `useTranslations` hook.

### Migrations (in order)

- None. Existing migrations `0001_01_01_000000` through `2026_12_16_000022` satisfy all 6A requirements.

### Access matrix

| Endpoint | `shop_owner` | `manager` | `cashier` | Cross-tenant / Inactive / Suspended |
|---|---|---|---|---|
| `GET /dashboard` | 200 (tenant-wide operational counts + today sales) | 200 (own branch + catalog/vendor counts + own branch today sales) | 200 (own shift + own today sales + discount cap; zero cost/profit/staff/vendor data) | Guest -> 302 `/login`; inactive/suspended -> logout + 302 `/login` |
| `GET /admin/shop-settings` | 200 (`TenantPolicy::update`) | 403 | 403 | Logout + 302 `/login` |
| `PATCH /admin/shop-settings` | 302 + flash (`UpdateShopSettings` on actor's tenant) | 403 | 403 | Logout + 302 `/login` |
| `GET /admin/branches` | 200 (all tenant branches, `canCreate`/`canEdit: true`) | 200 (own assigned branch only, read-only) | 200 (own assigned branch only, read-only) | Never returns other tenants' branches |
| `POST /admin/branches` | 302 + flash (`CreateBranch`) | 403 | 403 | Logout + 302 `/login` |
| `PATCH /admin/branches/{branch}` | 302 + flash (`UpdateBranch`, same tenant) | 403 | 403 | Cross-tenant `{branch}` -> 404 (fail-closed `BelongsToTenant` binding) |
| `GET /admin/staff` | 200 (tenant staff + filters + branch options) | 403 | 403 | Never returns other tenants' users |
| `POST /admin/staff` | 302 + flash (`CreateStaffUser`) | 403 | 403 | Cross-tenant `branch_id` -> 422 (`invalid_branch_for_tenant`) |
| `PATCH /admin/staff/{staff}` | 302 + flash (`UpdateStaffUser`) | 403 | 403 | Cross-tenant `{staff}` -> 404 (`TenantScope` binding); sole-owner demote -> 422 |
| `POST /admin/staff/{staff}/deactivate` | 302 + flash (`DeactivateStaffUser`) | 403 | 403 | Self -> 403 (`UserPolicy::deactivate`); cross-tenant -> 404; sole owner -> 422 |
| `POST /admin/staff/{staff}/activate` | 302 + flash (`ActivateStaffUser`) | 403 | 403 | Cross-tenant `{staff}` -> 404 |

### Actions / Endpoints

- **Dashboard:** `GET /dashboard` (`dashboard`) -> `DashboardController::__invoke`. Queries strictly live counts & branch-timezone today totals (integer paisa formatted via `Money::formatPkr`, zero cost/profit fields anywhere on dashboard).
- **Shop Settings:** `GET /admin/shop-settings` (`admin.shop-settings.edit`) & `PATCH /admin/shop-settings` (`admin.shop-settings.update`) -> `Admin\ShopSettingsController` + `UpdateShopSettingsRequest` -> `UpdateShopSettings`. Never accepts `tenant_id` or `status` from client input.
- **Branches:** `GET /admin/branches` (`admin.branches.index`), `POST /admin/branches` (`admin.branches.store`), `PATCH /admin/branches/{branch}` (`admin.branches.update`) -> `Admin\BranchController` + `StoreBranchRequest` / `UpdateBranchRequest` -> `CreateBranch` / `UpdateBranch`. Passes curated IANA timezone list (defaulting `Asia/Karachi`) + branch rows (`id`, `name`, `address`, `timezone`, `receipt_header`, `receipt_footer`, `is_active`, `users_count`).
- **Staff:** `GET /admin/staff` (`admin.staff.index`), `POST /admin/staff` (`admin.staff.store`), `PATCH /admin/staff/{staff}` (`admin.staff.update`), `POST /admin/staff/{staff}/deactivate` (`admin.staff.deactivate`), `POST /admin/staff/{staff}/activate` (`admin.staff.activate`) -> `Admin\StaffController` + `StoreStaffRequest` / `UpdateStaffRequest` -> Phase 1 Staff Actions. Filters: `search` (case-insensitive name/email), `role`, `branch_id`, `status` (`all|active|inactive`). Explicit row projection (`id`, `name`, `email`, `role`, `branch_id`, `branch_name`, `is_active`, `is_self`, `can_deactivate`, `can_activate`) plus `activeOwnerCount`.

### State flow, locking & failure paths

- All mutations run `Controller -> FormRequest -> Phase 1 Action` and return Inertia redirect (`back()` or named index/edit route) with `flash.success` translation key; validation failures bubble as standard Inertia 422 error bags bound inline to form fields (keeping Sheet/Dialog open and preserving typed input).
- Concurrency invariants remain enforced inside Phase 1 Actions (`UpdateStaffUser` & `DeactivateStaffUser` lock target + active owners in `id ASC` order `FOR UPDATE`; `DeactivateStaffUser` purges `sessions` and `password_reset_tokens` inside the same transaction).
- If an admin submits a duplicate branch name or staff email concurrently, DB unique constraint / Action validator rejects with field-level validation feedback without partial writes.
- If a user is deactivated or their tenant is suspended mid-session, `ResolveTenantContext` logs them out, invalidates session, regenerates CSRF, clears `TenantContext`, and redirects to `/login` with localized error.

### UI Shell & Design System (`docs/ui-system.md`)

- **Palette (Warm Zinc + Emerald):** Light mode crisp surface cards (`--card`) on soft tinted canvas (`bg-muted/30`), warm zinc borders/neutrals, Emerald-600 `--primary` accent; dark mode warm zinc-950/900 surfaces + Emerald-500 `--primary`; semantic `--success`, `--warning`, `--destructive`, `--info` tokens defined in both `:root` and `.dark` in `resources/css/app.css`.
- **Layout & compact desktop density:** Collapsible inset left sidebar (`220px` expanded / `52px` icon rail via `sidebar.tsx` width constants) + thin `48px` (`h-12`) sticky header with sidebar trigger, breadcrumbs, and tenant/branch/role context badge. Default `h-9` (36px) buttons/inputs/selects, `h-10` (40px) table rows, `p-4` (16px) card padding, `tabular-nums` on all numbers, money, codes, and percentages.
- **Reusable primitives:** Add `ui/table.tsx` and `ui/textarea.tsx`; build `PageHeader`, `StatusBadge`, `EmptyState`, and `FlashToaster` (mounted in `AppSidebarLayout`).
- **4 required states per view:** Loading (disabled submit spinner / Inertia navigation progress), Empty (`EmptyState` with filter-reset or primary CTA), Error (inline field `InputError` + dismissible `FlashToaster` / dialog alert), Success (rendered table/form + green toast).
- **Admin CRUD UX:** Branches and Staff use a `440px` right-side `Sheet` drawer (`sm:max-w-[440px]`) for Create/Edit so the table stays visible behind it; Staff Deactivate/Activate uses a compact `Dialog` confirmation showing target name/role and explicit feedback for self-deactivation or sole-owner guards.
- **Accessibility & Localization:** Every input paired with `<Label htmlFor>`, keyboard-operable Sheet/Dialog/Select (Radix focus trapping & Escape close), visible focus rings, and 100% of new 6A UI copy served via `lang/{en,ur-Latn,ur}/messages.php`.

## Out of scope

- Phase 6B–6E screens (Catalog, Vendors, GRN, Stock Adjustments, Shifts, Checkout, Receipts, Reports).
- Runtime language switcher UI or full Urdu RTL layout flip (3-locale message parity is maintained now; switcher/RTL deferred per ROADMAP).
- Multi-branch switcher state for shop owners (owner views all branches; branch-scoped pages in 6B–6E will select branch per screen).
- Platform Owner Portal, tenant suspension toggle UI, or public self-registration.

## Acceptance criteria

- [x] **AC1:** `docs/ui-system.md` documents the locked Warm Zinc + Emerald light/dark tokens, compact desktop density rules, 4-state contract, Sheet/Dialog patterns, and accessibility rules; `resources/css/app.css` implements all documented tokens.
- [x] **AC2:** `HandleInertiaRequests` shares explicit safe projections (`auth.user`, `tenant`, `activeBranch`, `capabilities`, `flash`, `locale`, `translations`), removes `quote` and raw model serialization, handles guest routes cleanly, and never leaks `password`, `remember_token`, or cost/profit fields.
- [x] **AC3:** Collapsible inset sidebar (`220px`/`52px`) + `48px` header render capability-filtered `POS` and `Admin` groups without starter-kit boilerplate (`Repository`, `Documentation`, `"Laravel Starter Kit"`), and `FlashToaster` surfaces `success`/`error` flashes.
- [x] **AC4:** `GET /dashboard` renders live, role-scoped metrics (owner: tenant-wide; manager: assigned branch + catalog/vendors; cashier: own shift + own today sales + discount cap) with zero fabricated numbers and zero cost/profit leakage to cashiers; Login and Welcome screens match the new palette with registration still disabled and `remember` checkbox wired.
- [x] **AC5:** Shop Settings (`GET/PATCH /admin/shop-settings`) lets `shop_owner` view and update shop `name` and exact `cashier_max_discount_bps` (via decimal percent input `0..100` converted without floats); `manager` and `cashier` receive `403`; `status` cannot be altered.
- [x] **AC6:** Branches (`GET/POST /admin/branches`, `PATCH /admin/branches/{branch}`) lets `shop_owner` list, create, and edit branches in a `440px` `Sheet` drawer; `manager`/`cashier` only ever see their own branch read-only and get `403` on mutations; cross-tenant `{branch}` returns `404`.
- [x] **AC7:** Staff (`GET/POST /admin/staff`, `PATCH /admin/staff/{staff}`, `POST /admin/staff/{staff}/deactivate`, `POST /admin/staff/{staff}/activate`) lets `shop_owner` filter, create, edit (in `440px` `Sheet`), deactivate, and activate (in confirmation `Dialog`) staff; `manager`/`cashier` get `403`; cross-tenant `{staff}` returns `404`; self-deactivation (`403`) and sole-owner demotion/deactivation (`422`) are blocked with clear UI feedback.
- [x] **AC8:** All new UI copy exists in `lang/{en,ur-Latn,ur}/messages.php` with strict key parity; existing starter-kit + Phase 1–5 Pest suite plus new 6A feature tests, Laravel Pint, `npx tsc --noEmit`, and `npm run build` all pass green against PostgreSQL.

## Ordered tasks

- [x] **Task 1 — Design system tokens, `docs/ui-system.md`, and localization keys:** Create `docs/ui-system.md`; update `resources/css/app.css` with Warm Zinc + Emerald light/dark & semantic tokens; add `Money::parsePercentToBps` & `Money::formatBpsAsPercent` (plus unit tests); add all 6A UI keys in lockstep across `lang/{en,ur-Latn,ur}/messages.php`. *(Maps to: AC1, AC5, AC8)*
- [x] **Task 2 — Safe Inertia shared props & TypeScript contract:** Refactor `app/Http/Middleware/HandleInertiaRequests.php` to share explicit safe projections (`auth.user`, `tenant`, `activeBranch`, `capabilities`, `flash`, `locale`, `translations`) and remove `quote`; update `resources/js/types/index.ts` and add `resources/js/hooks/use-translations.ts`. *(Maps to: AC2, AC8)*
- [x] **Task 3 — Compact App Shell, reusable primitives, Dashboard, Login & Welcome:** Tune `sidebar.tsx` (`220px`/`52px`), `button.tsx`, `input.tsx`, `select.tsx`, `card.tsx`; add `ui/table.tsx`, `ui/textarea.tsx`, `page-header.tsx`, `status-badge.tsx`, `empty-state.tsx`, `flash-toaster.tsx`; upgrade `app-sidebar.tsx`, `app-sidebar-header.tsx`, `app-sidebar-layout.tsx`, `nav-main.tsx`, `app-logo.tsx`; add `DashboardController` + role-aware `pages/dashboard.tsx`; polish `pages/auth/login.tsx` (wire `remember`), `auth-simple-layout.tsx`, and `pages/welcome.tsx`. *(Maps to: AC1, AC3, AC4)*
- [x] **Task 4 — Shop Settings & Branches backend + React/Inertia screens:** Add `Admin\ShopSettingsController`, `UpdateShopSettingsRequest`, `Admin\BranchController`, `StoreBranchRequest`, `UpdateBranchRequest`, and routes in `routes/web.php`; build `pages/admin/shop-settings.tsx` and `pages/admin/branches/index.tsx` (with `440px` Create/Edit `Sheet` drawer and 4 UI states). *(Maps to: AC5, AC6, AC8)*
- [x] **Task 5 — Staff Management backend + React/Inertia screen:** Add `Admin\StaffController`, `StoreStaffRequest`, `UpdateStaffRequest`, and routes in `routes/web.php`; build `pages/admin/staff/index.tsx` (filters, `440px` Create/Edit `Sheet` drawer, Deactivate/Activate confirmation `Dialog`, self/sole-owner UX guards, 4 UI states). *(Maps to: AC7, AC8)*
- [x] **Task 6 — Comprehensive PostgreSQL feature tests & full verification gate:** Add Pest tests covering shared Inertia props/no-leakage, Dashboard role scoping, Shop Settings (exact bps conversion & RBAC), Branches (RBAC, own-branch scoping, cross-tenant 404, validation), and Staff (filters, CRUD, deactivate/activate, self/sole-owner protection, cross-tenant 404); verify full Pest suite, Pint, `tsc --noEmit`, and `npm run build`. *(Maps to: AC2, AC4, AC5, AC6, AC7, AC8)*

## Audit Verdict

- **Verdict:** PASS / MERGE READY (Round 2 Auditor fresh-context verification after commit `a27dd6d`; automated browser smoke check skipped per user request after user tested live local server).
- **Resolved Must-Fix (Round 1 -> `a27dd6d`):**
  1. `[P1]` Added sargable `sales.created_at` ±30h app-timezone pre-filter bounds in `DashboardController::queryTodaySalesStats` ahead of the exact `AT TIME ZONE` branch-local date predicate so PostgreSQL uses composite `created_at` indexes.
  2. `[P1]` Caught `UniqueConstraintViolationException` (`branches_tenant_id_name_unique` / `users_email_unique`) in `BranchController` and `StaffController` `store`/`update`, translating concurrent duplicates into 422 field validation errors instead of 500s.
  3. `[Test]` Added same-branch sibling cashier isolation assertions in `DashboardRoleScopingTest`.
  4. `[Test]` Added multi-tenant index exclusion (`staff`, `branches`, `activeOwnerCount`), ILIKE `%`/`_` wildcard escaping, `status=inactive` filter, missing `branch_id` 422, duplicate email/branch name 422, invalid timezone 422, and JSON float/boolean rejection tests.
- **Optional P2 / Nits (deferred):**
  - `resources/js/components/flash-toaster.tsx`: depend on `[flash]` object reference instead of `[flash?.success, flash?.error]` strings so identical back-to-back flash messages re-trigger toast.
  - `resources/js/pages/admin/staff/index.tsx`: combine role + fallback `branch_id` into one functional `setData` update and sync `searchText` on browser history navigation.
  - `resources/js/pages/admin/shop-settings.tsx`: re-sync `cashier_max_discount_percent` input to server's canonical 2-decimal string after save.
  - `resources/js/components/app-header.tsx`: clean up unused starter-kit header external links if `AppHeaderLayout` is removed.
  - `StoreBranchRequest` / `UpdateBranchRequest`: add explicit `max:` bounds (e.g., `max:1000`) on `address`, `receipt_header`, and `receipt_footer`.
- **Final Full Gate:** Pint 229/229 PASS, `npx tsc --noEmit` PASS, `npm run build` PASS, full Pest suite **393 passed (3,714 assertions)** against PostgreSQL 16 `pos_testing`.
