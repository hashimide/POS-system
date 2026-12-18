# Phase 6C — Stock & GRN Screens

- **Slug:** phase-6c-stock-grn
- **Tier:** Risky (user confirmed Large under DevFlow v1; mapped to Risky in v2)
- **Tier reason:** GRN posting changes stock and weighted average cost; adjustments change immutable stock ledger; branch authorization matters.
- **Status:** shipped (local branch; user owns manual UI smoke check)
- **Created:** 2026-12-18
- **Decisions log:**
  - 2026-12-18: User chose DevFlow v2, kept Phase 6C as one slice, and authorized build.

## Context & Verified Facts

- `docs/ROADMAP.md`: Phase 6C requires draft/post GRN, branch stock, manual adjustments, and movement ledger screens.
- `routes/web.php`: no stock or GRN routes yet. Existing screens use Inertia, Form Requests, localized messages, explicit projections, and compact tables.
- `app/Actions/Purchasing/`: draft create/update/delete and atomic post actions already exist. Post locks receipt, items, stock in variant order, then document counter.
- `app/Actions/Stock/AdjustStock.php`: exact signed base-quantity adjustment preserves average cost and appends a movement; negative balances fail.
- `app/Policies/{GoodsReceipt,BranchStock,StockMovement}Policy.php`: owner and manager have branch-scoped access; cashier denied. Posted receipts cannot change.
- `docs/architecture-index.md`: PostgreSQL enforces tenant FKs, posted receipt immutability, append-only movements, and per-branch counters. No migration needed.
- `CreateDraftGoodsReceipt` takes per-pack `unit_cost` with four decimal places and quantity with three decimal places. Keep decimals as strings end to end.

## Decisions

- Use one Phase 6C slice, per user choice.
- Use list, form, and detail GRN pages. Require explicit confirmation before irreversible post.
- Show saved GRN line snapshots. Paginate lists at 25 rows and preserve filters.
- Reuse existing Actions for mutations. Controllers authorize, query, project, and redirect.

## Architecture & Data Design

### Data model & constraints

- No schema changes. Existing `goods_receipts`, `goods_receipt_items`, `branch_stock`, and `stock_movements` remain authoritative.
- Project only named fields into Inertia. GRN list shows branch, vendor, invoice, date, status, number, line count, and total. Detail shows saved quantities, pack snapshots, unit cost, line totals, and poster.
- Stock list shows accessible branch balances, average cost, and low-stock state. Ledger shows timestamp, branch, variant, type, signed quantity, actor, note, and safe reference.

### Migrations

- None.

### Access matrix

| Resource | Operation | Allowed | Denied |
|---|---|---|---|
| GRN | list/view/create | Owner: tenant branches; manager: assigned branch | Cashier, foreign tenant/branch |
| Draft GRN | update/delete/post | Owner/manager with branch access while draft | Posted, cashier, foreign branch |
| Branch stock | list | Owner: tenant branches; manager: assigned branch | Cashier, foreign branch |
| Adjustment | create | Owner/manager, accessible active branch | Cashier, foreign branch, invalid amount |
| Movements | list | Owner: tenant branches; manager: assigned branch | Cashier, foreign branch; all mutations |

- Existing middleware blocks inactive users and suspended tenants. Foreign tenant bound models return 404.

### Actions / Endpoints

- `GET /stock/goods-receipts`: filtered paginated list. `GET /stock/goods-receipts/create`: accessible branch, vendor, variant, and pack options.
- `POST /stock/goods-receipts`, `PUT /stock/goods-receipts/{goodsReceipt}`: Form Requests reject float/bool numeric JSON and call draft Actions.
- `GET /stock/goods-receipts/{goodsReceipt}`, `GET /stock/goods-receipts/{goodsReceipt}/edit`: scoped saved detail and draft form.
- `DELETE /stock/goods-receipts/{goodsReceipt}`, `POST /stock/goods-receipts/{goodsReceipt}/post`: existing draft Actions.
- `GET /stock/branch-stock`, `GET /stock/movements`: scoped paginated read-only lists.
- `POST /stock/adjustments`: Form Request for branch, variant, signed quantity string, and mandatory note; calls `AdjustStock`.
- Ignore client tenant, actor, total, price, snapshot, GRN number, and movement metadata.

### State flow, locking & failure paths

- Draft create/edit leaves stock unchanged. Edit replaces lines in one transaction.
- Posting is once-only. Existing Action locks receipt, items, branch stock, then counter and writes stock and ledger atomically. Rollback leaves no stock change or counter gap.
- Adjustment locks stock, rejects underflow, and appends exactly one movement. Average cost stays unchanged.
- Posted receipt edit/delete/repost and stale concurrent forms fail. Keep nested `items.N.*` errors visible with entered values.
- Filter by tenant scope and accessible branch before pagination. Use exact decimal helpers; no JavaScript floating point calculations for quantity or cost.

## Out of scope

- Checkout, shifts, receipt printing, vendor returns, GRN reversal, and bulk import.

## Acceptance criteria

- [x] AC1: Owner sees tenant branch GRNs; manager sees assigned branch only; cashier gets 403; cross-tenant records return 404.
- [x] AC2: Multi-line drafts create/edit with exact decimal values; invalid branch, vendor, variant, pack, and values show field errors.
- [x] AC3: Post once after confirmation; immutable detail shows saved snapshots and number; stale edit/delete/repost cannot duplicate stock or counter.
- [x] AC4: Branch stock shows accurate balance, average cost, and low-stock state; manager cannot inspect another branch; cashier denied.
- [x] AC5: Signed adjustments require note, preserve average cost, reject insufficient stock, and append one movement.
- [x] AC6: Ledger shows branch-scoped GRN, adjustment, and sale entries with signed quantities and safe references; no mutation route.
- [x] AC7: Three locales match; PostgreSQL HTTP tests, Pint, TypeScript, and Vite build pass.

**Manual UI check:** User will test desktop and narrow layouts. Local server runs at `http://127.0.0.1:8000`. No agent browser smoke test was performed, per user instruction.

## Ordered tasks

- [x] 1. Add stock navigation, localization, stock and ledger controllers and screens with focused tests — covers AC4, AC6.
- [x] 2. Add GRN list and detail with scoped projections and focused tests — covers AC1, AC3.
- [x] 3. Add draft create/edit forms and Form Requests using existing Actions with focused tests — covers AC2, AC3.
- [x] 4. Add post/delete confirmation and adjustment form, test full flow, and verify UI — covers AC3, AC5, AC7. Automated UI gates pass; manual browser check delegated to user.

## Audit Verdict

- **PASS / MERGE READY:** DevFlow v2 Auditor found no remaining Must-Fix items after two fix rounds.
- Fixed omitted ledger actor column and added PostgreSQL HTTP tests for branch/tenant access, bad inputs, existing-stock underflow, all ledger types, and late posting rollback after stock, ledger, and counter writes.
- Optional P2: movement timestamps use the browser's default locale/timezone; a future polish pass can format them in branch timezone.
- Full gate: 417 passed, 4,281 assertions; Pint, TypeScript, and Vite build pass.
