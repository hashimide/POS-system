# Phase 3 — Stock & GRN — Code & Security Review

- **Slug:** `phase-3-stock-grn`
- **Commit range reviewed:** `8f12b49..ab45bb7`
- **Date:** 2026-12-16
- **Final verdicts:** Judge **`[MERGE READY]`** · Breaker **`PASS`** (0 P0, 0 P1) · Pixel N/A (backend-only phase)

## Round 1 Findings (on `c5e9af3`)

### Breaker
- **P1 High (Fixed in `ab45bb7`):** `prevent_posted_goods_receipt_item_mutation()` in `database/migrations/2026_12_15_000013_create_goods_receipt_items_table.php` used a non-locking `SELECT`, creating a `READ COMMITTED` MVCC race where concurrent DML on `goods_receipt_items` during an in-flight `PostGoodsReceipt` could commit against a GRN transitioning to `posted`.
  - **Resolution:** Updated trigger to lock parent `goods_receipts` row(s) with `SELECT status INTO parent_status FROM goods_receipts WHERE id = ... FOR SHARE` (in deterministic `LEAST`/`GREATEST` ID order when `OLD.goods_receipt_id <> NEW.goods_receipt_id`), and added `->lockForUpdate()` when `PostGoodsReceipt` loads `goods_receipt_items`.

### Judge
- **Must-fix (Fixed in `ab45bb7`):** Inner `Validator::make($rawItem, ...)` in `CreateDraftGoodsReceipt` and `UpdateDraftGoodsReceipt` emitted top-level `variant_id`/`variant_pack_id` keys instead of row-indexed `items.{$index}.variant_id`/`items.{$index}.variant_pack_id` keys.
  - **Resolution:** Moved `items.*`, `items.*.variant_id`, and `items.*.variant_pack_id` validation into the outer `Validator::make()` in both draft Actions and added regression tests in `DraftGoodsReceiptTest` (plus removed unused `$pack1Deactivated` line in `PostGoodsReceiptTest`).

## Round 2 Re-Review Verdicts (on `ab45bb7`)

- **Judge:** `[MERGE READY]`
- **Breaker:** `PASS` — confirmed `FOR SHARE` trigger lock + `PostGoodsReceipt` `items` `lockForUpdate()` closes the MVCC race with zero deadlock risk (`goods_receipts` -> `goods_receipt_items` -> `branch_stock (variant_id ASC)` -> `document_counters`), and confirmed tenant isolation, float-free BCMath costing/quantity math, ledger parity, access control, and fictional demo seeding are sound.
- **Verification on `ab45bb7`:** Pint 169/169 pass; Purchasing tests 13 passed (151 assertions); Stock tests 14 passed (495 assertions).

## Optional Non-Blocking Items (Not Fixed Unless Requested)

### Breaker P2 Polish
1. Add `BEFORE TRUNCATE FOR EACH STATEMENT` triggers on `goods_receipts`, `goods_receipt_items`, and `stock_movements` to block raw SQL `TRUNCATE`.
2. Reject year `0000` (`0000-01-01`) in `parseStrictDate()` so it returns `ValidationException` instead of PostgreSQL `22008`.
3. Add `'list'` to `items` validation and reject `bool`/`float` values on ID fields.
4. Check `Gate::forUser($actor)->authorize('view', $locked)` before `! $locked->isDraft()` on stale-model updates/deletes/posts to avoid a minor cross-branch status oracle.

### Judge Nits
1. Extract shared draft header normalization / line-item validation helper under `app/Actions/Purchasing/` to remove duplication across `CreateDraftGoodsReceipt`, `UpdateDraftGoodsReceipt`, and `PostGoodsReceipt`.
2. Consolidate signed-decimal parsing in `Quantity` and call it once from `AdjustStock::normalizeSignedQuantity()`.
3. Make `$branch` optional (`?Branch $branch = null`) on `BranchStockPolicy::adjust()` and pre-authorize `adjust` instead of `viewAny` in `AdjustStock`.
