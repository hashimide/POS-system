### Data model

All six tables use bigint auto-increment primary keys (`id`), nullable `created_at` / `updated_at` timestamps, a not-null indexed `tenant_id` foreign key to `tenants.id` (restrict on delete), and a unique composite index on `(tenant_id, id)` so child and future Phase 3–4 tables enforce same-tenant composite foreign keys. Every foreign key column is indexed.

#### `categories`
| Column | Type | Null / Default | Constraints & indexes |
|---|---|---|---|
| `parent_id` | bigint | nullable | Indexed; composite FK `(tenant_id, parent_id)` -> `categories(tenant_id, id)` (restrict) |
| `name` | string (255) | not null | Check: trimmed non-empty |
- Check: `parent_id` is null or differs from `id`.
- Sibling uniqueness (case-insensitive): partial unique index on `(tenant_id, lower(name))` for root rows (`parent_id` null), and partial unique index on `(tenant_id, parent_id, lower(name))` for child rows (`parent_id` not null).

#### `units`
| Column | Type | Null / Default | Constraints & indexes |
|---|---|---|---|
| `code` | string (32) | not null | Unique `(tenant_id, code)`; check: non-empty trimmed lowercase |
| `name` | string (100) | not null | Check: trimmed non-empty |
| `allows_decimal` | boolean | not null, default `false` | — |

#### `products`
| Column | Type | Null / Default | Constraints & indexes |
|---|---|---|---|
| `category_id` | bigint | not null | Indexed; composite FK `(tenant_id, category_id)` -> `categories(tenant_id, id)` (restrict) |
| `code` | string (64) | not null | Unique `(tenant_id, code)`; check: non-empty trimmed uppercase |
| `name` | string (255) | not null | Check: trimmed non-empty |
| `name_ur` | string (255) | nullable | — |
| `track_stock` | boolean | not null, default `true` | — |
| `is_active` | boolean | not null, default `true` | — |

#### `product_variants`
| Column | Type | Null / Default | Constraints & indexes |
|---|---|---|---|
| `product_id` | bigint | not null | Indexed; composite FK `(tenant_id, product_id)` -> `products(tenant_id, id)` (restrict) |
| `unit_id` | bigint | not null | Indexed; composite FK `(tenant_id, unit_id)` -> `units(tenant_id, id)` (restrict) |
| `name` | string (255) | not null | Check: trimmed non-empty; unique functional index `(tenant_id, product_id, lower(name))` |
| `reorder_level` | numeric (12, 3) | not null, default `0` | Check: greater than or equal to zero |
| `is_active` | boolean | not null, default `true` | — |

#### `variant_packs`
| Column | Type | Null / Default | Constraints & indexes |
|---|---|---|---|
| `variant_id` | bigint | not null | Indexed; composite FK `(tenant_id, variant_id)` -> `product_variants(tenant_id, id)` (restrict) |
| `name` | string (255) | not null | Check: trimmed non-empty; unique functional index `(tenant_id, variant_id, lower(name))` |
| `base_quantity` | numeric (12, 3) | not null | Check: strictly greater than zero |
| `price_paisa` | bigint | not null | Check: greater than or equal to zero |
| `barcode` | string (128) | nullable | Check: null or non-empty trimmed; partial unique functional index `(tenant_id, lower(barcode))` where `barcode` is not null |
| `is_active` | boolean | not null, default `true` | — |

#### `vendors`
| Column | Type | Null / Default | Constraints & indexes |
|---|---|---|---|
| `code` | string (64) | not null | Unique `(tenant_id, code)`; check: non-empty trimmed uppercase |
| `name` | string (255) | not null | Check: trimmed non-empty |
| `phone` | string (64) | nullable | — |
| `address` | text | nullable | — |
| `is_active` | boolean | not null, default `true` | Added to support soft deactivation; sync `docs/ROADMAP.md` §6 |

### Migrations (in order)

Run six new migrations in dependency order (rollback reverses this order cleanly):
1. **Create `categories`:** Table, `tenant_id` FK (restrict), `(tenant_id, id)` unique index, self-referencing composite FK `(tenant_id, parent_id)` (restrict), non-self check, non-empty name check, and root + child partial functional unique indexes.
2. **Create `units`:** Table, `tenant_id` FK (restrict), `(tenant_id, id)` unique index, `(tenant_id, code)` unique index, and trimmed-lowercase `code` + non-empty `name` checks.
3. **Create `products`:** Table, `tenant_id` FK (restrict), `(tenant_id, id)` unique index, composite FK `(tenant_id, category_id)` (restrict), `(tenant_id, code)` unique index, and trimmed-uppercase `code` + non-empty `name` checks.
4. **Create `product_variants`:** Table, `tenant_id` FK (restrict), `(tenant_id, id)` unique index, composite FKs to `products` and `units` (restrict), case-insensitive `(tenant_id, product_id, lower(name))` unique index, and `reorder_level >= 0` + non-empty `name` checks.
5. **Create `variant_packs`:** Table, `tenant_id` FK (restrict), `(tenant_id, id)` unique index, composite FK to `product_variants` (restrict), case-insensitive `(tenant_id, variant_id, lower(name))` unique index, partial case-insensitive `(tenant_id, lower(barcode))` unique index, and `base_quantity > 0`, `price_paisa >= 0`, non-empty `name`, and trimmed/null `barcode` checks.
6. **Create `vendors`:** Table, `tenant_id` FK (restrict), `(tenant_id, id)` unique index, `(tenant_id, code)` unique index, and trimmed-uppercase `code` + non-empty `name` checks.

### Access rules

All six models use `BelongsToTenant` (fail-closed `TenantScope` when `TenantContext` is unset; `tenant_id` immutable on update). Every policy requires `user.hasActiveAccess()` (active user + active tenant) and same-tenant ownership on model-level checks. Deactivation/reactivation (`is_active`) is authorized under `update`.

| Policy / Resource | `viewAny` & `view` | `create` | `update` (incl. `is_active`) | `delete` |
|---|---|---|---|---|
| `CategoryPolicy` (`categories`) | Active same-tenant `shop_owner`, `manager`, `cashier` | Active `shop_owner`, `manager` | Active same-tenant `shop_owner`, `manager` | Denied for all |
| `UnitPolicy` (`units`) | Active same-tenant `shop_owner`, `manager`, `cashier` | Active `shop_owner`, `manager` | Active same-tenant `shop_owner`, `manager` | Denied for all |
| `ProductPolicy` (`products`) | Active same-tenant `shop_owner`, `manager`, `cashier` | Active `shop_owner`, `manager` | Active same-tenant `shop_owner`, `manager` | Denied for all |
| `ProductVariantPolicy` (`product_variants`) | Active same-tenant `shop_owner`, `manager`, `cashier` | Active `shop_owner`, `manager` | Active same-tenant `shop_owner`, `manager` | Denied for all |
| `VariantPackPolicy` (`variant_packs`) | Active same-tenant `shop_owner`, `manager`, `cashier` | Active `shop_owner`, `manager` | Active same-tenant `shop_owner`, `manager` | Denied for all |
| `VendorPolicy` (`vendors`) | Active same-tenant `shop_owner`, `manager` (`cashier` denied) | Active `shop_owner`, `manager` | Active same-tenant `shop_owner`, `manager` | Denied for all |

### Endpoints / server actions

- **HTTP endpoints:** None in Phase 2 (thin controllers, Form Requests, routes, and Inertia screens belong to Phase 6).
- **`App\Support\Money` utility (zero floats; pure string/integer arithmetic):**
  - `parsePkrToPaisa(int|string $amount): int` — trims input, allows optional leading sign, optional comma thousands separators, and up to 2 fractional digits; returns exact integer paisa; rejects floats, >2 decimals, malformed/empty strings, or integer overflow with `InvalidArgumentException`.
  - `formatDecimal(int $paisa): string` — exact two-decimal string without currency symbol (`1500` -> `15.00`, `5` -> `0.05`, `-50` -> `-0.50`).
  - `formatPkr(int $paisa): string` — comma-grouped PKR display string (`1500` -> `Rs 15.00`, `125075` -> `Rs 1,250.75`, `-50` -> `-Rs 0.50`).
- **Backend Action classes (`app/Actions/Catalog/` & `app/Actions/Vendors/`):** Every user-invoked Action authorizes the actor via Gate/Policy first, derives `tenant_id` exclusively from the actor, trims/normalizes inputs, and runs tenant-invariant transactions locking the actor's `tenants` row for update (single lock root per tenant -> zero deadlocks, zero cross-tenant contention).

| Action | Authorized actor | Key inputs, locking & rules | Output / errors |
|---|---|---|---|
| `Catalog\SeedDefaultUnits` | System/seeder (`Tenant`) | Idempotently inserts missing standard units (`pcs` whole, `dozen` whole, `kg` decimal, `g` decimal, `l` decimal) matched by lowercase `code` without overwriting existing records | Collection of 5 `Unit`s |
| `Catalog\CreateCategory` | `shop_owner`, `manager` | Trimmed `name`, nullable same-tenant `parent_id`; case-insensitive sibling uniqueness | Created `Category` / 403, validation error |
| `Catalog\UpdateCategory` | Same-tenant `shop_owner`, `manager` | Target `Category`, trimmed `name`, nullable same-tenant `parent_id`; locks tenant row in transaction, rejects self-parent and any ancestor cycle, enforces sibling uniqueness excluding self | Updated `Category` / 403, validation error |
| `Catalog\CreateUnit` | `shop_owner`, `manager` | Lowercase trimmed `code` (unique per tenant), trimmed `name`, `allows_decimal` (default `false`) | Created `Unit` / 403, validation error |
| `Catalog\UpdateUnit` | Same-tenant `shop_owner`, `manager` | Target `Unit`, normalized `code` (unique excluding self), `name`, `allows_decimal`; when flipping `true -> false`, locks tenant row in transaction and rejects if any variant of this unit has fractional `reorder_level` or any pack under it has fractional `base_quantity` | Updated `Unit` / 403, validation error |
| `Catalog\CreateProduct` | `shop_owner`, `manager` | Same-tenant `category_id`, trimmed `name`, optional trimmed `name_ur`, optional `code` (trimmed uppercase), `track_stock` (default `true`), `is_active` (default `true`); if `code` omitted/blank, locks tenant row in transaction and generates next unused `PRD-0001`.. sequence strictly above highest existing `PRD-<digits>` | Created `Product` / 403, validation error |
| `Catalog\UpdateProduct` | Same-tenant `shop_owner`, `manager` | Target `Product`, same-tenant `category_id`, trimmed uppercase `code` (required, unique excluding self), `name`, optional `name_ur`, `track_stock`, optional `is_active` (preserved if omitted) | Updated `Product` / 403, validation error |
| `Catalog\CreateProductVariant` | `shop_owner`, `manager` | Same-tenant `product_id`, same-tenant `unit_id`, trimmed `name` (case-insensitively unique per product), `reorder_level` (default `0`, `>= 0`, max 3 decimals), `is_active` (default `true`); locks tenant row in transaction, validates `reorder_level` scale against unit's `allows_decimal` | Created `ProductVariant` / 403, validation error |
| `Catalog\UpdateProductVariant` | Same-tenant `shop_owner`, `manager` | Target `ProductVariant` (cannot change `product_id`), same-tenant `unit_id`, `name` (unique per product excluding self), `reorder_level`, optional `is_active`; locks tenant row in transaction, validates `reorder_level` and all existing child packs' `base_quantity` against target unit's `allows_decimal` | Updated `ProductVariant` / 403, validation error |
| `Catalog\CreateVariantPack` | `shop_owner`, `manager` | Same-tenant `variant_id`, trimmed `name` (case-insensitively unique per variant), `base_quantity` (`> 0`, max 3 decimals), integer `price_paisa` (`>= 0`, rejects floats), optional `barcode` (blank -> null; trimmed, case-insensitively unique per tenant), `is_active` (default `true`); locks tenant row in transaction and validates `base_quantity` against variant's unit `allows_decimal` | Created `VariantPack` / 403, validation error |
| `Catalog\UpdateVariantPack` | Same-tenant `shop_owner`, `manager` | Target `VariantPack` (cannot change `variant_id`), `name` (unique per variant excluding self), `base_quantity`, integer `price_paisa` (`>= 0`), optional `barcode` (blank -> null, unique excluding self), optional `is_active`; locks tenant row in transaction and validates `base_quantity` against variant's unit `allows_decimal` | Updated `VariantPack` / 403, validation error |
| `Catalog\FindVariantPackByBarcode` | Any active same-tenant user (`shop_owner`, `manager`, `cashier`) | Trimmed `barcode` and `bool $onlyActive = true`; case-insensitive lookup in actor's tenant eager-loading `variant.product` and `variant.unit`; when `$onlyActive` is `true`, requires pack, variant, and product all active | Matching `VariantPack` or `null` / 403 |
| `Vendors\CreateVendor` | `shop_owner`, `manager` | Trimmed `name`, optional `code` (trimmed uppercase), optional `phone`, optional `address`, `is_active` (default `true`); if `code` omitted/blank, locks tenant row in transaction and generates next unused `VND-0001`.. sequence strictly above highest existing `VND-<digits>` | Created `Vendor` / 403, validation error |
| `Vendors\UpdateVendor` | Same-tenant `shop_owner`, `manager` | Target `Vendor`, required trimmed uppercase `code` (unique excluding self), `name`, optional `phone`, optional `address`, optional `is_active` (preserved if omitted) | Updated `Vendor` / 403, validation error |

### State flow

- **Active / inactive lifecycle (`products`, `product_variants`, `variant_packs`, `vendors`):** Created with `is_active = true`; toggled freely via each entity's `Update*` action; never hard-deleted. Deactivating a product or variant does not overwrite child `is_active` flags so reactivating the parent restores prior child configuration; effective sellability in `FindVariantPackByBarcode(..., onlyActive: true)` requires active status across pack, variant, and product.
- **Auto-generated editable code lifecycle (`products`, `vendors`):** Omitted/blank `code` on create acquires the tenant row lock, finds the highest numeric suffix matching `PRD-<digits>` / `VND-<digits>` within safe integer bounds for that tenant, increments by 1 (zero-padded to at least 4 digits, expanding naturally past `9999`), verifies non-existence, and inserts. Manual creates or updates may claim any valid normalized uppercase code; subsequent auto-generations always skip above claimed prefixed numbers without colliding.
- **Category hierarchy reparenting:** Updating `parent_id` acquires the tenant row lock, loads the tenant's category parent links, walks upward from the requested `parent_id` to root, and rejects if the category itself is reached. Because concurrent reparents serialize on the tenant lock, two parallel updates (`A -> B` and `B -> A`) cannot both commit a cycle.
- **Decimal-mode integrity (`units`, `product_variants`, `variant_packs`):** Moving a unit `allows_decimal` from `false -> true` is always permitted. Moving `true -> false`, changing a variant's `unit_id`, or saving a variant/pack quantity all serialize on the tenant row lock so a concurrent fractional quantity write can never race past a unit flip to whole-only mode.

### Invariants and open risks

| Critical invariant | Database enforcement | App / Action / Policy enforcement |
|---|---|---|
| Zero cross-tenant reads, writes, or foreign references | Not-null `tenant_id` FKs + unique `(tenant_id, id)` + composite FKs (restrict) on all parent-child links | Fail-closed `BelongsToTenant` scope, actor-derived `tenant_id`, same-tenant validation, Policies |
| Per-tenant uniqueness reusable across shops | Unique `(tenant_id, code)` on units/products/vendors; functional unique on category siblings, variant/pack names; partial functional unique on non-null barcodes | Trimmed case normalization + tenant-scoped uniqueness validation in Actions |
| No category self-parenting or cycles | Check `parent_id <> id` | Tenant-locked ancestor walk in `UpdateCategory` |
| Exact integer money & exact 3-decimal quantities (zero floats) | `price_paisa` bigint (`>= 0`); `base_quantity` numeric(12,3) (`> 0`); `reorder_level` numeric(12,3) (`>= 0`) | `App\Support\Money` string/int parser; strict scale + non-float validation in Actions |
| Whole units reject fractional quantities (incl. unit changes) | — (cross-table rule) | Tenant-locked scale check across `UpdateUnit`, `Create/UpdateProductVariant`, `Create/UpdateVariantPack` |
| Collision-free auto-generated editable codes | Unique `(tenant_id, code)` | Tenant-locked `PRD-`/`VND-` sequence computation skipping manual codes |
| Role isolation & no hard deletes | Restrict-on-delete FKs | Policies: `cashier` catalog read-only & vendor-denied; `delete` always `false`; active access required |

**Open risks:**
- **Roadmap sync for `vendors.is_active`:** `docs/ROADMAP.md` §6 must be updated during build/ship to record `vendors.is_active` alongside `products`/`product_variants`/`variant_packs`.
- **Tenant-row lock contention:** Serializing catalog/vendor structural writes on the `tenants` row guarantees zero deadlocks and is negligible for back-office edits; future high-throughput bulk CSV import (Extended scope) should batch within one transaction rather than per-row commits.
- **Zero-priced packs (`price_paisa = 0`):** Permitted at the catalog layer for free samples/zero-priced items; Phase 4 checkout must decide whether `0`-paisa lines are allowed at checkout.
- **Tenant onboarding hook:** `SeedDefaultUnits` is invoked by `DemoShopSeeder` now and must also be called when future Platform Owner Portal tenant provisioning is built.
