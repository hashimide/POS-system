# Phase 6B — Catalog & Vendors Screens

- **Slug:** phase-6b-catalog-vendors
- **Tier:** Risky (auto-approved by user)
- **Tier reason:** Pack pricing (`price_paisa` PKR decimal conversion without floats), pack `base_quantity` & decimal-unit integrity, per-tenant unique codes/barcodes, role-based access (`shop_owner`/`manager` mutations, `cashier` catalog read-only & vendors 403), and strict tenant isolation.
- **Status:** shipped
- **Created:** 2026-12-17
- **Decisions log:**
  - 2026-12-17: User requested automatic plan approval and immediate build for `phase-6b-catalog-vendors` on `feature/phase-6b-catalog-vendors`.

## Context & Verified Facts

- **Stack & shell baseline (Phase 6A shipped):** Laravel 12 (PHP 8.4), PostgreSQL 16 (`pos_testing`), Inertia.js v2 + React 19 + Tailwind CSS v4 + Radix UI + Lucide icons. Warm Zinc + Emerald design tokens, `docs/ui-system.md`, explicit allowlist `HandleInertiaRequests` shared props (`capabilities.canManageCatalog`, `capabilities.canManageVendors`), `useTranslations()`, `PageHeader`, `StatusBadge`, `EmptyState`, `FlashToaster`, `ui/table`, and `ui/textarea` are all already in place. No new npm or Composer packages needed.
- **Middleware ordering (`bootstrap/app.php`):** `ResolveTenantContext` executes before `SubstituteBindings` and `HandleInertiaRequests` on `web`, enforcing active user + active tenant and binding fail-closed `TenantScope` before route model binding.
- **Verified Phase 2 schema & exact PostgreSQL unique constraints (zero migrations needed):**
  - `categories`: `categories_tenant_root_lower_name_unique`, `categories_tenant_parent_lower_name_unique`; composite self-FK `(tenant_id, parent_id)`; CHECK `parent_id <> id`.
  - `units`: `units_tenant_id_code_unique`; `code` lowercase trimmed (`<= 32`), `name` (`<= 100`), `allows_decimal` boolean.
  - `products`: `products_tenant_id_code_unique`; composite FK to `categories`; `code` uppercase trimmed (`<= 64`), `name`, `name_ur`, `track_stock`, `is_active`.
  - `product_variants`: `product_variants_tenant_product_lower_name_unique`; composite FKs to `products`/`units`; `reorder_level` `numeric(12,3)` (`>= 0`), `is_active`.
  - `variant_packs`: `variant_packs_tenant_variant_lower_name_unique`, `variant_packs_tenant_lower_barcode_unique` (partial `WHERE barcode IS NOT NULL`); composite FK to `product_variants`; `base_quantity` `numeric(12,3)` (`> 0`), `price_paisa` bigint (`>= 0`), `barcode` (`<= 128`), `is_active`.
  - `vendors`: `vendors_tenant_id_code_unique`; `code` uppercase trimmed (`<= 64`), `name`, `phone` (`<= 64`), `address`, `is_active`.
- **Verified Phase 2 Actions (reused directly; all lock `tenants FOR UPDATE` inside `TenantContext::runFor`):**
  - `Catalog\CreateCategory`, `Catalog\UpdateCategory` (parent tenant check, full ancestor cycle walk, case-insensitive sibling uniqueness).
  - `Catalog\CreateUnit`, `Catalog\UpdateUnit` (lowercase `code`, blocks `allows_decimal: true -> false` when any variant `reorder_level` or pack `base_quantity` is fractional with `unit_has_fractional_quantities`).
  - `Catalog\CreateProduct` (auto-generates `PRD-0001` when `code` omitted/blank), `Catalog\UpdateProduct` (`code` required & editable).
  - `Catalog\CreateProductVariant`, `Catalog\UpdateProductVariant` (enforces unit `allows_decimal` on `reorder_level` and existing packs when switching unit).
  - `Catalog\CreateVariantPack`, `Catalog\UpdateVariantPack` (accepts whole integer `price_paisa`, validates `base_quantity > 0` against unit decimal mode, case-insensitive pack name per variant & tenant-wide barcode uniqueness).
  - `Vendors\CreateVendor` (auto-generates `VND-0001` when `code` omitted/blank), `Vendors\UpdateVendor` (`code` required & editable).
- **Verified Policies (`app/Policies/`):**
  - `CategoryPolicy`, `UnitPolicy`, `ProductPolicy`, `ProductVariantPolicy`, `VariantPackPolicy`: `viewAny`/`view` permit active same-tenant `shop_owner`, `manager`, and `cashier`; `create`/`update` permit `shop_owner` & `manager` (`canManageCatalog`); `delete` is `false`.
  - `VendorPolicy`: `viewAny`/`view`/`create`/`update` permit `shop_owner` & `manager` (`canManageVendors`) only — `cashier` is denied (`403`) on all vendor routes; `delete` is `false`.
- **Verified helpers & localization:** `App\Support\Money` (`parsePkrToPaisa`, `formatDecimal`, `formatPkr`) and `App\Support\Quantity` (`normalize`, `hasFraction`) exist with zero float math. All Phase 2 validation error keys already exist in `lang/{en,ur-Latn,ur}/messages.php`.

## Decisions (open choices only)

- **Inventory sidebar visibility for cashiers:** Follow Phase 6A's Branches pattern — render the `Inventory` sidebar group (`Categories`, `Units`, `Products`, `Vendors`) only when `capabilities.canManageCatalog` or `capabilities.canManageVendors` is `true` (`shop_owner` & `manager`). Cashiers see a clean counter sidebar; if a cashier visits `/catalog/*` directly by URL, policies grant read-only `200` access (`canManage: false`, Create/Edit hidden, read-only banner shown) while mutations return `403`. Direct cashier visits to `/vendors` return `403`.
- **Post-create redirect on Products:** `POST /catalog/products` redirects to `/catalog/products/{product}` (`catalog.products.show`) with a success flash so managers can immediately add variants and pack sizes in one flow. `PATCH /catalog/products/{product}` accepts an allowlisted `redirect_to` flag (`show` vs `index`, defaulting to `index`) so editing from either screen returns deterministically without open-redirect risk.
- **Pagination strategy:** Paginate `Products` and `Vendors` at 25 rows per page with explicit safe pagination metadata (`data`, `current_page`, `last_page`, `per_page`, `total`, `prev_page_url`, `next_page_url`) and query-string preservation; keep `Categories` and `Units` as ordered flat lists (small bounded sets required in full for parent hierarchy and unit selectors).
- **Float-free quantity display helper:** Add a pure string `Quantity::formatDisplay(string $value): string` helper (trims redundant fractional zeros without float conversion: `12.000 -> "12"`, `0.500 -> "0.5"`, `1.250 -> "1.25"`) so whole packs (`1`, `12`, `24`) and decimal packs (`0.5`, `1.25`) render cleanly in tables and edit drawers.

## Architecture & Data Design

### Data model & constraints

- No schema changes. All tables, per-tenant unique indexes, composite tenant FKs, and CHECK constraints already exist.
- **Explicit Inertia prop projections (zero raw Eloquent models, zero cost/stock/profit fields):**
  - **Categories index:** `categories[]` (`id`, `name`, `parent_id`, `parent_name`, `depth`, `path_label`, `children_count`, `products_count`), `parentOptions[]` (`id`, `name`, `parent_id`, `path_label`), `filters` (`search`), `canManage`.
  - **Units index:** `units[]` (`id`, `code`, `name`, `allows_decimal`, `variants_count`), `filters` (`search`, `mode`), `canManage`.
  - **Products index:** `products` (explicit paginated envelope of `id`, `code`, `name`, `name_ur`, `category_id`, `category_name`, `track_stock`, `is_active`, `variants_count`, `packs_count`), `categories[]` (`id`, `name`, `path_label`), `filters` (`search`, `category_id`, `status`), `canManage`.
  - **Product detail (`show`):** `product` (`id`, `code`, `name`, `name_ur`, `category_id`, `category_name`, `track_stock`, `is_active`), `variants[]` (`id`, `name`, `unit_id`, `unit_code`, `unit_name`, `unit_allows_decimal`, `reorder_level`, `reorder_level_display`, `is_active`, `packs[]` containing `id`, `name`, `base_quantity`, `base_quantity_display`, `price_paisa`, `price_decimal`, `price_formatted`, `barcode`, `is_active`), `categories[]`, `units[]` (`id`, `code`, `name`, `allows_decimal`), `canManage`.
  - **Vendors index:** `vendors` (explicit paginated envelope of `id`, `code`, `name`, `phone`, `address`, `is_active`), `filters` (`search`, `status`), `canManage`.

### Migrations (in order)

- None. Existing migrations `2026_12_15_000004` through `2026_12_15_000009` satisfy all Phase 6B requirements.

### Access matrix

| Endpoint | `shop_owner` | `manager` | `cashier` | Cross-tenant / Mismatched parent / Inactive / Suspended |
|---|---|---|---|---|
| `GET /catalog/categories` | 200 (`canManage: true`) | 200 (`canManage: true`) | 200 (read-only, `canManage: false`) | Other tenant rows excluded by `TenantScope`; inactive/suspended -> logout + 302 `/login` |
| `POST /catalog/categories` | 302 + flash (`CreateCategory`) | 302 + flash | 403 | Cross-tenant `parent_id` -> 422 (`invalid_parent_category_for_tenant`) |
| `PATCH /catalog/categories/{category}` | 302 + flash (`UpdateCategory`) | 302 + flash | 403 | Cross-tenant `{category}` -> 404; self/descendant parent -> 422 (`category_parent_cycle`) |
| `GET /catalog/units` | 200 (`canManage: true`) | 200 (`canManage: true`) | 200 (read-only, `canManage: false`) | Other tenant rows excluded; inactive/suspended -> logout + 302 `/login` |
| `POST /catalog/units` | 302 + flash (`CreateUnit`) | 302 + flash | 403 | Duplicate `code` -> 422 (`duplicate_unit_code`) |
| `PATCH /catalog/units/{unit}` | 302 + flash (`UpdateUnit`) | 302 + flash | 403 | Cross-tenant `{unit}` -> 404; fractional in-use -> 422 (`unit_has_fractional_quantities`) |
| `GET /catalog/products` | 200 (`canManage: true`) | 200 (`canManage: true`) | 200 (read-only, `canManage: false`, zero cost/stock fields) | Other tenant products & barcodes excluded |
| `POST /catalog/products` | 302 -> `show` + flash (`CreateProduct`) | 302 -> `show` + flash | 403 | Cross-tenant `category_id` -> 422 (`invalid_category_for_tenant`) |
| `GET /catalog/products/{product}` | 200 (`canManage: true`) | 200 (`canManage: true`) | 200 (read-only, zero cost/stock fields) | Cross-tenant `{product}` -> 404 |
| `PATCH /catalog/products/{product}` | 302 + flash (`UpdateProduct`) | 302 + flash | 403 | Cross-tenant `{product}` -> 404; cross-tenant `category_id` -> 422 |
| `POST /catalog/products/{product}/variants` | 302 -> `show` + flash (`CreateProductVariant`) | 302 -> `show` + flash | 403 | Cross-tenant `{product}` -> 404; cross-tenant `unit_id` -> 422; fractional on whole unit -> 422 |
| `PATCH /catalog/products/{product}/variants/{variant}` | 302 -> `show` + flash (`UpdateProductVariant`) | 302 -> `show` + flash | 403 | Cross-tenant or `{variant}` not owned by `{product}` -> 404 (`scopeBindings`); fractional packs on whole unit -> 422 |
| `POST /catalog/products/{product}/variants/{variant}/packs` | 302 -> `show` + flash (`CreateVariantPack`) | 302 -> `show` + flash | 403 | Cross-tenant or parent mismatch -> 404; float/negative `price_pkr` -> 422; duplicate barcode -> 422 |
| `PATCH /catalog/products/{product}/variants/{variant}/packs/{pack}` | 302 -> `show` + flash (`UpdateVariantPack`) | 302 -> `show` + flash | 403 | Cross-tenant or parent mismatch -> 404; duplicate pack name/barcode -> 422 |
| `GET /vendors` | 200 (`canManage: true`) | 200 (`canManage: true`) | 403 (`VendorPolicy::viewAny`) | Other tenant vendors excluded; inactive/suspended -> logout + 302 `/login` |
| `POST /vendors` | 302 + flash (`CreateVendor`) | 302 + flash | 403 | Duplicate `code` -> 422 (`duplicate_vendor_code`) |
| `PATCH /vendors/{vendor}` | 302 + flash (`UpdateVendor`) | 302 + flash | 403 | Cross-tenant `{vendor}` -> 404; duplicate `code` -> 422 |

### Actions / Endpoints

- **Categories (`Catalog\CategoryController` + `StoreCategoryRequest` / `UpdateCategoryRequest`):** `GET/POST /catalog/categories`, `PATCH /catalog/categories/{category}`. Search escapes PostgreSQL ILIKE wildcards (`\`, `%`, `_`) and matches category name or parent name. Parent hierarchy ordered topologically (roots then children) in PHP from the tenant's category list.
- **Units (`Catalog\UnitController` + `StoreUnitRequest` / `UpdateUnitRequest`):** `GET/POST /catalog/units`, `PATCH /catalog/units/{unit}`. Filters: `search` (code/name ILIKE escaped), `mode` (`all|decimal|whole`). Includes `withCount('variants')`.
- **Products (`Catalog\ProductController` + `StoreProductRequest` / `UpdateProductRequest`):** `GET/POST /catalog/products`, `GET/PATCH /catalog/products/{product}`. Index filters: `search` (ILIKE escaped across `code`, `name`, `name_ur`, and child `variants.packs.barcode`), `category_id`, `status` (`all|active|inactive`). Index eagerly loads `category:id,name`, `withCount('variants')`, and a tenant-scoped pack count subquery (`variant_packs` joined via `product_variants`).
- **Product Variants (`Catalog\ProductVariantController` + `StoreProductVariantRequest` / `UpdateProductVariantRequest`):** nested under `/catalog/products/{product}/variants` with `scopeBindings()`. Injects `product_id = $product->id` server-side; Form Requests explicitly reject JSON `float`/`bool` on `reorder_level`.
- **Variant Packs (`Catalog\VariantPackController` + `StoreVariantPackRequest` / `UpdateVariantPackRequest`):** nested under `/catalog/products/{product}/variants/{variant}/packs` with `scopeBindings()`. Injects `variant_id = $variant->id` server-side; Form Requests reject JSON `float`/`bool` on `base_quantity` and `price_pkr`, parse `price_pkr` via `Money::parsePkrToPaisa` (requiring `>= 0`) into `$request->pricePaisa()`, and remap any Action `price_paisa` validation errors to `price_pkr`.
- **Vendors (`Vendors\VendorController` + `StoreVendorRequest` / `UpdateVendorRequest`):** `GET/POST /vendors`, `PATCH /vendors/{vendor}`. Filters: `search` (ILIKE escaped across `code`, `name`, `phone`), `status` (`all|active|inactive`). Form Requests cap `address` at `max:1000`.

### State flow, locking & failure paths

- Every mutation follows `Controller -> FormRequest (authorize + shape/float guards) -> Phase 2 Action (Policy + tenants FOR UPDATE + invariant checks) -> Inertia redirect + localized flash.success`.
- **Nested route integrity:** Nested variant and pack routes use Laravel `scopeBindings()` plus explicit model relationship definitions (`Product::variants`, `ProductVariant::packs`), guaranteeing a 404 before any Policy/Action executes if a URL pairs a valid variant or pack with the wrong product/variant.
- **Concurrent `23505` defense-in-depth:** Even though Phase 2 Actions serialize per tenant via `tenants FOR UPDATE`, each controller catches `UniqueConstraintViolationException` and maps the exact PostgreSQL index names (`categories_tenant_root_lower_name_unique`, `categories_tenant_parent_lower_name_unique` -> `name`; `units_tenant_id_code_unique` -> `code`; `products_tenant_id_code_unique` -> `code`; `product_variants_tenant_product_lower_name_unique` -> `name`; `variant_packs_tenant_variant_lower_name_unique` -> `name`; `variant_packs_tenant_lower_barcode_unique` -> `barcode`; `vendors_tenant_id_code_unique` -> `code`) to localized 422 `ValidationException`s instead of 500s.
- **Form failure preservation:** Validation errors return 422 inline under the matching field (`InputError`) while keeping the `440px` `Sheet` open and preserving all typed values.

### UI Shell & Design System (`docs/ui-system.md`)

- **Sidebar navigation (`AppSidebar`):** Add `Inventory` group between `POS` and `Administration` containing `Categories` (`/catalog/categories`), `Units` (`/catalog/units`), `Products` (`/catalog/products`), and `Vendors` (`/vendors`) using Lucide icons (`FolderTree`, `Ruler`, `Package`, `Truck`), gated by `capabilities.canManageCatalog` and `capabilities.canManageVendors`.
- **Compact desktop density & tokens:** Strictly consume semantic CSS tokens (`--card`, `--muted`, `--primary`, `--success`, `--warning`, `--destructive`, `--info`); `h-9` filters/inputs/buttons, `h-8` inline row buttons, `h-10` table rows, `p-4` cards, `font-mono tabular-nums` on codes/barcodes and `tabular-nums` on prices/quantities/counts.
- **Create/Edit CRUD `Sheet` (`sm:max-w-[440px]`):** Used consistently for Categories, Units, Products, Variants, Pack Sizes, and Vendors with pinned Cancel/Save footer and visible `<Label htmlFor>` on every control. Category Edit filters out self and descendants from the parent `<Select>`.
- **Product Detail Workspace (`/catalog/products/{product}`):** Compact product summary header (`Edit product` + `Add variant` CTAs) above stacked Variant cards, each containing its base unit & reorder metadata, `Edit variant` / `Add pack` inline buttons, and a compact Pack Sizes table (`Name`, `Base Qty`, `Price (PKR)`, `Barcode`, `Status`, `Edit`) making multi-pack setups (e.g., Pencil 1 / 12 / 24) effortless.
- **Four mandatory states & localization:** Every screen handles Loading (disabled submit with spinner + localized `Saving...`), Empty (`EmptyState` with CTA or `Reset filters`), Error (inline `InputError` + `FlashToaster`), and Success (`StatusBadge` + toast). 100% of new UI strings added in lockstep across `lang/{en,ur-Latn,ur}/messages.php`.

## Out of scope

- Phase 6C–6E screens (GRN receiving, branch stock balances, manual stock adjustments, stock movement ledger, shifts, checkout, receipts, sales/profit reports).
- Displaying `branch_stock.quantity` or `average_cost` on catalog screens (belongs in Phase 6C Stock screens and respects strict cost visibility).
- Hard-deleting categories, units, products, variants, packs, or vendors (all Policies return `delete: false`; deactivation uses `is_active`).
- Bulk CSV import, barcode label printing, or inline quick-add modals inside GRN/Checkout (deferred per ROADMAP).

## Acceptance criteria

- [x] **AC1:** `AppSidebar` renders the capability-gated `Inventory` group (`Categories`, `Units`, `Products`, `Vendors`) for `shop_owner` and `manager` and hides it from `cashier`; all routes enforce Policy boundaries (cashier read-only `200` on `/catalog/*`, `403` on all `/catalog/*` mutations and all `/vendors` routes; inactive/suspended users logged out to `/login`).
- [x] **AC2:** Categories (`/catalog/categories`) supports escaped ILIKE search, hierarchical parent display + product counts, and Create/Edit via `440px` `Sheet` (`CreateCategory`/`UpdateCategory`); duplicate sibling names and parent cycles return inline 422 errors; cross-tenant `{category}` returns 404 and cross-tenant `parent_id` returns 422.
- [x] **AC3:** Units (`/catalog/units`) supports search + decimal/whole mode filter, variants count, and Create/Edit via `440px` `Sheet` (`CreateUnit`/`UpdateUnit`); duplicate unit codes and disabling `allows_decimal` while fractional variant/pack quantities exist return inline 422 errors; cross-tenant `{unit}` returns 404.
- [x] **AC4:** Products index (`/catalog/products`) supports paginated listing, search across `code`/`name`/`name_ur`/pack `barcode`, category & status filters, and Create/Edit via `440px` `Sheet` (`CreateProduct` auto-generating `PRD-0001` when blank; `UpdateProduct` editing code/name/Urdu name/category/`track_stock`/`is_active`); cross-tenant `{product}` returns 404 and cross-tenant `category_id` returns 422.
- [x] **AC5:** Product detail workspace (`/catalog/products/{product}`) displays product details, Variants (`CreateProductVariant`/`UpdateProductVariant`), and each variant's Pack Sizes (`CreateVariantPack`/`UpdateVariantPack`) in `440px` `Sheet` drawers, supporting the full 3-pack Pencil workflow (1 / 12 / 24 with distinct PKR prices & barcodes); mismatched nested parent/child routes return 404.
- [x] **AC6:** Pack PKR prices accept decimal strings (`"15"`, `"15.00"`, `"320.50"`), convert server-side via `Money::parsePkrToPaisa` with zero float math (rejecting JSON floats, negatives, >2 decimals with 422 on `price_pkr`), and render via server-formatted `price_formatted` (`Rs 15.00`) and `price_decimal`; whole-only units reject fractional `reorder_level`/`base_quantity` with 422; duplicate pack names/barcodes return 422; zero cost/profit/stock fields serialize into Inertia props.
- [x] **AC7:** Vendors (`/vendors`) supports paginated listing, search by `code`/`name`/`phone`, status filter, and Create/Edit via `440px` `Sheet` (`CreateVendor` auto-generating `VND-0001` when blank; `UpdateVendor` toggling `is_active`); `cashier` receives `403` on index and mutations; cross-tenant `{vendor}` returns 404 and duplicate code returns 422.
- [x] **AC8:** Concurrent `23505` unique constraint violations map cleanly to 422 field errors; 100% of new UI strings exist in lockstep across `lang/{en,ur-Latn,ur}/messages.php` (`LocalizationScaffoldTest` passes); full PostgreSQL Pest suite, Laravel Pint, `npx tsc --noEmit`, and `npm run build` all pass green.

## Ordered tasks

- [x] **Task 1 — `Quantity::formatDisplay`, localization keys, TypeScript types & `AppSidebar` Inventory group:** Add float-free `Quantity::formatDisplay` (+ unit tests); add all Phase 6B UI/flash/validation keys in lockstep across `lang/{en,ur-Latn,ur}/messages.php`; add catalog & vendor TypeScript prop interfaces in `resources/js/types/index.ts`; wire capability-gated `Inventory` nav group in `resources/js/components/app-sidebar.tsx`. *(Maps to: AC1, AC6, AC8)*
- [x] **Task 2 — Categories & Units backend + Inertia screens:** Add `Catalog\CategoryController`, `StoreCategoryRequest`, `UpdateCategoryRequest`, `Catalog\UnitController`, `StoreUnitRequest`, `UpdateUnitRequest`, and routes in `routes/web.php` (with `23505` -> 422 translation); build `resources/js/pages/catalog/categories/index.tsx` and `resources/js/pages/catalog/units/index.tsx` using `440px` `Sheet` drawers and all 4 UI states. *(Maps to: AC1, AC2, AC3, AC8)*
- [x] **Task 3 — Products, Variants & Pack Sizes backend:** Add `Catalog\ProductController`, `Catalog\ProductVariantController`, `Catalog\VariantPackController`, their 6 Form Requests (float/bool rejection, `Money::parsePkrToPaisa`, `price_paisa` -> `price_pkr` error remapping), and `scopeBindings()` routes in `routes/web.php` (with `23505` -> 422 translation and explicit safe projections). *(Maps to: AC1, AC4, AC5, AC6, AC8)*
- [x] **Task 4 — Products Index & Product Detail (Variants + Pack Sizes) Inertia screens:** Build `resources/js/pages/catalog/products/index.tsx` (search incl. barcode, category/status filters, pagination, Product Create/Edit `440px` `Sheet`) and `resources/js/pages/catalog/products/show.tsx` (compact product header + Variant cards + Pack Sizes table + Product/Variant/Pack `440px` `Sheet` drawers with all 4 UI states). *(Maps to: AC4, AC5, AC6, AC8)*
- [x] **Task 5 — Vendors backend + Inertia screen:** Add `Vendors\VendorController`, `StoreVendorRequest`, `UpdateVendorRequest`, and routes in `routes/web.php` (with `23505` -> 422 translation and `VendorPolicy` enforcement); build `resources/js/pages/vendors/index.tsx` (search, status filter, pagination, `440px` Create/Edit `Sheet` drawer, 4 UI states). *(Maps to: AC1, AC7, AC8)*
- [x] **Task 6 — Comprehensive PostgreSQL HTTP feature tests & full verification gate:** Add Pest HTTP feature tests covering Categories, Units, Products/Variants/Packs (including 3-pack Pencil workflow, float-free `price_pkr` conversion, whole/decimal enforcement, barcode search, nested parent mismatch 404, no cost/stock leakage), Vendors, RBAC (`shop_owner`/`manager`/`cashier`), cross-tenant 404/422 isolation, ILIKE wildcard escaping, duplicate `23505` -> 422, and 3-locale parity; run full Pest suite, Pint, `npx tsc --noEmit`, and `npm run build`. *(Maps to: AC1–AC8)*

## Audit Verdict

- **Verdict:** PASS / MERGE READY (Round 2 Auditor fresh-context verification after commit `04387b5`; automated browser smoke check skipped per user preference).
- **Resolved Must-Fix (Round 1 -> `04387b5`):**
  1. `[P1]` Fixed `UpdateProductVariantRequest` and `StoreProductVariantRequest` `prepareForValidation()` to normalize explicit empty/null `reorder_level` inputs (after `ConvertEmptyStringsToNull`) to `'0'` so clearing a variant's reorder level persists `'0.000'` instead of silently retaining the old value.
  2. `[Test]` Expanded `ProductsVariantsPacksHttpTest` with variant `PATCH` (including `reorder_level: ''` -> `'0.000'`), pack `PATCH` happy path + decimal `price_pkr` + float/negative/duplicate-barcode 422, `POST` pack `scopeBindings` mismatch 404, cross-tenant `unit_id` 422, fractional string `reorder_level: '0.5'` 422, and whole-unit switch rejection when fractional packs exist.
  3. `[Test]` Added inactive-user and suspended-tenant logout + `/login` redirect tests across `/catalog/categories`, `/catalog/products`, and `/vendors` in `CategoriesAndUnitsHttpTest`.
- **Optional P2 / Nits (deferred):**
  - `tests/Feature/Catalog/CategoriesAndUnitsHttpTest.php`: add `'catalog.units.index'` to inactive/suspended logout loop plus happy-path `PATCH` tests for categories/units and unit `%` search.
  - Mocked-action `23505` unit test per unique constraint family (all 8 PostgreSQL constraint names verified character-for-character against migrations).
  - `resources/js/pages/catalog/products/index.tsx`: add explicit `placeholder` prop on Category `<SelectValue />` for empty-category shops.
- **Final Full Gate:** Pint PASS, `npx tsc --noEmit` PASS, `npm run build` PASS (2,020 modules), full Pest suite **409 passed (4,117 assertions)** against PostgreSQL 16 `pos_testing`.
