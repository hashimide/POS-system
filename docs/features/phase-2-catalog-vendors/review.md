# Phase 2 — Catalog & Vendors Review

- **Slug:** `phase-2-catalog-vendors`
- **Commit range:** `develop...HEAD`
- **Reviewers:** Judge, Breaker (Pixel N/A — backend-only phase)

## Round 1 Findings

### Judge — `[NEEDS CHANGES]`
1. **Must-fix (`CreateCategory.php:32`, `UpdateCategory.php:32`):** Blank-string `parent_id` (`''`/`'   '`) bypasses Laravel's `['nullable', 'integer']` rule, causing PostgreSQL `QueryException` (`22P02`) on create and casting to `0` on update instead of `null`.
2. **Must-fix (`UpdateUnit.php:62` + all nullable boolean fields across Catalog & Vendor Actions):** Blank-string values (`''`/`'   '`) on `['nullable', 'boolean']` fields bypass validation and coerce `(bool) ''` to `false`, silently disabling `allows_decimal`, `track_stock`, or `is_active`.
3. **(nit) (`CreateVariantPack.php:112`, `CreateProductVariant.php:97`, `CreateProduct.php:97`):** Duplicated price/quantity/code helper methods across paired create/update and product/vendor actions.
4. **(nit) (`CreateProduct.php:100`, `CreateVendor.php:91`):** `generateNextCode()` loads all prefixed codes via `pluck('code')` instead of computing `MAX` in SQL.
5. **(nit) (`Quantity.php:44`):** Unused rejection branches in `Quantity::normalize()` when Actions pass `allowsDecimal: true, allowZero: true`.

### Breaker — `FAIL` (0 P0, 4 P1, 3 P2)
1. **P1 High:** Empty-string (`''`/`'   '`) inputs bypass `nullable` validation on `parent_id` and boolean flags across Catalog & Vendor Actions (same root cause as Judge #1–#2).
2. **P1 High:** PostgreSQL `lower(col)` vs PHP `mb_strtolower()` mismatch on 40 Unicode BMP characters (e.g., `İ` U+0130, `Ⓐ` U+24B6) causes unhandled SQLSTATE 23505 collisions on duplicate pre-checks and missed exact barcode lookups.
3. **P1 High:** `Create*` Actions do not execute inside `TenantContext::runFor($actor->tenant_id, ...)`, causing `BelongsToTenant::creating` to throw `LogicException` if `TenantContext` is bound to another tenant (inconsistent with `Update*`, `SeedDefaultUnits`, and `FindVariantPackByBarcode`).
4. **P1 High:** Unbounded `pluck('code')` load and 15-digit regex cliff (`^PRD-[0-9]{1,15}$`) in `CreateProduct::generateNextCode()` and `CreateVendor::generateNextCode()` while holding the tenant row lock.
5. **P2 Polish:** Locked `Tenant` row is not re-checked via `$lockedTenant->isActive()` inside mutating transactions (stale loaded `$actor->tenant` relation edge case).
6. **P2 Polish:** PostgreSQL 1-arg `btrim(col)` strips ASCII space only and PHP `trim()` does not strip Unicode whitespace such as NBSP (`\u{00A0}`).
7. **P2 Polish:** `UpdateCategory` loads all tenant category `(id, parent_id)` rows into PHP memory for cycle detection instead of a bounded `WITH RECURSIVE` ancestor CTE.

## Round 2 Re-Review (`0928d3b`)

### Judge — `[MERGE READY]`
- All Round 1 must-fix items resolved and verified (Pint 133/133 pass, Pest 166 passed / 1592 assertions).
- Non-blocking nits remaining: duplicated `parsePricePaisa`/`normalizeBaseQuantity`/`normalizeReorderLevel` helpers across paired create/update actions; unused guard branches in `Quantity::normalize()` lacking direct unit tests.

### Breaker — `PASS` (0 P0, 0 P1)
- All 4 Round 1 P1 High findings verified resolved with regression tests in `tests/Feature/Catalog/ReviewFixesRegressionTest.php`:
  1. Blank-string `parent_id` and nullable boolean normalization across all 12 mutating Actions.
  2. PostgreSQL `lower(col) = lower(?)` parity across all Actions and `DemoShopSeeder`.
  3. Uniform `TenantContext::runFor($actor->tenant_id, ...)` across all mutating Actions.
  4. Single scalar SQL `MAX` aggregate for `PRD-`/`VND-` code generation (`{1,18}`, capped at `900000000000000000`).
- Non-blocking P2 Polish items remaining (listed for user awareness; not blocking ship):
  1. Re-check `$lockedTenant->isActive()` on already-locked `Tenant` row inside mutating transactions.
  2. ASCII-only PostgreSQL `btrim()` and PHP `trim()` vs Unicode whitespace (e.g., NBSP `\u{00A0}`).
  3. Replace full-tenant `pluck('parent_id', 'id')` in `UpdateCategory` with a bounded `WITH RECURSIVE` ancestor CTE.
