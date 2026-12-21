# Phase 6D — Shifts, Checkout & 80mm Receipts

- **Slug:** phase-6d-shifts-checkout
- **Tier:** Risky (chosen by user)
- **Tier reason:** Money/discounts/payments, `idempotency_key` handling, shift/branch access, cashier cost hiding
- **Status:** shipped
- **Created:** 2026-12-18
- **Decisions log:**
  - 2026-12-18: User confirmed tier Risky.
  - 2026-12-18: User approved plan; started build.

## Context & Verified Facts
- `database/migrations/2026_12_16_000016_create_shifts_table.php:15-91` & `000019_create_sales_table.php:15-106`: `shifts`, `cash_movements`, `sales`, `sale_items`, `payments`, and `document_counters` already enforce tenant FKs, one-open-shift-per-user (`shifts_one_open_per_user_unique`), per-tenant `idempotency_key` + `request_fingerprint`, and immutability/open-shift triggers. No new migrations are needed.
- `app/Actions/Shifts/{OpenShift,RecordCashMovement,CloseShift,CalculateShiftCashSales}.php`: existing actions accept integer paisa (`opening_cash_paisa`, `amount_paisa`, `counted_cash_paisa`), lock user/shift rows, enforce branch active status, and reconcile expected cash via exact BCMath.
- `app/Actions/Sales/CompleteSale.php:44-426`: accepts `shift_id`, `idempotency_key`, `items` (`variant_pack_id`, `quantity`, `discount_paisa`), and `payment` (`method`, `tendered_paisa`); computes all totals server-side, enforces cashier `cashier_max_discount_bps` cap, locks `branch_stock` (`variant_id ASC`), blocks zero/insufficient stock, writes snapshots and `RCP-` number, and replays identical idempotency retries (or throws 422 on payload mismatch).
- `app/Actions/Catalog/FindVariantPackByBarcode.php:15-46`: active same-tenant case-insensitive barcode lookup eager-loading `variant.product` and `variant.unit`.
- `app/Policies/{ShiftPolicy,CashMovementPolicy,SalePolicy}.php`: owner accesses all tenant branches; manager accesses assigned branch (including viewing/recording cash movements/closing open cashier shifts in that branch); cashier accesses only own shifts and own sales in assigned branch; `SalePolicy::viewCost` denies cashiers.
- `app/Http/Middleware/HandleInertiaRequests.php:38-99`: shares `tenant.cashier_max_discount_bps`, `activeBranch`, and `capabilities` (`canSell`, `canManageOwnShift`, `canOverrideCashierDiscount`, `canViewCostsAndProfit`).
- `app/Support/{Money,StockUi}.php`: float-free PKR string parsing (`parsePkrToPaisa`), formatting (`formatPkr`, `formatDecimal`), accessible branch filter (`StockUi`), and pagination envelope.
- `resources/js/components/app-sidebar.tsx:14-20` & `docs/ui-system.md:48`: `POS` sidebar group currently holds only `Dashboard`; checkout uses full width without `max-w-7xl` cap.
- `lang/{en,ur-Latn,ur}/messages.php`: strict 3-locale key parity enforced by `tests/Feature/LocalizationScaffoldTest.php:17-24`.

## Decisions (open choices only)
- **PKR rupee inputs at HTTP boundary:** chose decimal PKR string inputs (`opening_cash_pkr`, `amount_pkr`, `counted_cash_pkr`, `discount_pkr`, `tendered_pkr`) converted in Form Requests via `Money::parsePkrToPaisa` (remapping `*_paisa` validation errors back to `*_pkr`) over raw paisa inputs, because cashiers enter rupees in the UI and this matches Phase 6B/6C float-free conventions.
- **Post-checkout navigation:** chose Inertia PRG redirect from `POST /pos/checkout` to `pos.sales.show` (with optional auto-print query flag and prominent New Sale / Checkout CTA) over an inline modal on `/pos/checkout`, because idempotent replay, browser refresh, and 80 mm reprint share one canonical receipt route.
- **Barcode & catalog lookup transport:** chose lightweight JSON GET endpoints (`/pos/checkout/barcode` and `/pos/checkout/search`) authorized via `SalePolicy::create` over preloading the entire catalog into Inertia props, because USB keyboard-wedge scanning needs sub-second single-item lookup without bloating page payloads.
- **Cost & profit omission in 6D:** chose omitting `unit_cost`, `average_cost`, COGS, and profit from all 6D Inertia/JSON props across all roles over conditional cost projection, because checkout, shifts, and 80 mm customer receipts never need cost data (profit reporting belongs to Phase 6E).

## Architecture & Data Design

### Data model & constraints
- No schema changes; existing `branches` (`name`, `address`, `timezone`, `receipt_header`, `receipt_footer`), `shifts`, `cash_movements`, `sales`, `sale_items`, `payments`, and `branch_stock` (`quantity` only) back all screens.
- Explicit projections only: shift detail exposes live cash-in/cash-out/cash-sales sums (`CalculateShiftCashSales`) and variance on closed shifts; receipt detail exposes branch header/footer/address, `receipt_no`, timestamps in branch timezone, cashier name, line snapshots, discount/total, tendered/change; checkout pack search/barcode exposes pack/variant/product/unit metadata, `price_paisa`, `allows_decimal`, and non-cost `available_stock` for the active shift's branch.

### Migrations (in order)
- None.

### Access matrix
| Resource | Operation | Allowed roles & row scope | Denied |
|---|---|---|---|
| Shifts (`/pos/shifts`) | list / view | Owner: all tenant branches; Manager: assigned branch; Cashier: own shifts in assigned branch | Foreign tenant/branch (404/403), inactive user, suspended tenant |
| Shift open | create | Owner (any active tenant branch), Manager/Cashier (assigned active branch) when no open shift exists | Second open shift for same user (422), inactive branch, foreign branch |
| Cash movement / Close shift | store / close | Owner (all tenant branches), Manager (assigned branch), Cashier (own open shift) while shift is open | Closed shift (422), cashier on another user's shift (403), negative/zero movement (422) |
| Checkout & lookup (`/pos/checkout*`) | view / scan / search / complete sale | Active Owner, Manager, Cashier (`canSell`) with own open shift in accessible active branch | No own open shift (blocked UI + 422), discount above `cashier_max_discount_bps` for cashier (422), zero/insufficient stock (422) |
| Sales & Receipts (`/pos/sales*`) | list / view / reprint | Owner: all tenant branches; Manager: assigned branch; Cashier: own sales in assigned branch | Foreign tenant/branch (404/403), cashier viewing another cashier's sale (403), any edit/delete (none/immutable) |

### Actions / Endpoints
- `GET /pos/shifts` (`ShiftController@index`): branch/status-filtered paginated shifts (25/page), current user's open shift summary (including live `CalculateShiftCashSales` + net drawer expected estimate), and active branch options for owner; `GET /pos/shifts/{shift}` (`ShiftController@show`) for full cash movement history & reconciliation detail.
- `POST /pos/shifts` (`ShiftController@store` + `OpenShiftRequest`): validates `branch_id` (derived from actor for non-owners or validated for owner), `opening_cash_pkr`, optional `note`; calls `OpenShift`.
- `POST /pos/shifts/{shift}/cash-movements` (`ShiftController@storeCashMovement` + `StoreCashMovementRequest`): validates `direction`, `amount_pkr`, mandatory `reason`; calls `RecordCashMovement`.
- `POST /pos/shifts/{shift}/close` (`ShiftController@close` + `CloseShiftRequest`): validates `counted_cash_pkr`, optional `note`; calls `CloseShift`.
- `GET /pos/checkout` (`CheckoutController@index`): loads actor's current open shift (or prompts to open one), `cashier_max_discount_bps`, `canOverrideCashierDiscount`, and initial active packs for fast click/fallback selection.
- `GET /pos/checkout/barcode` (`CheckoutController@lookupBarcode`): authorizes `Sale::create`, calls `FindVariantPackByBarcode`, attaches open-shift branch available stock (`quantity` only), returns 200 pack payload or 404/422 message when missing/inactive.
- `GET /pos/checkout/search` (`CheckoutController@search`): authorizes `Sale::create`, ILIKE search on product code/name/Urdu name/barcode (`CategoryTree::escapeIlike`), returns up to 20 active sellable packs with branch `available_stock`.
- `POST /pos/checkout` (`CheckoutController@store` + `CompleteSaleRequest`): rejects float/bool numeric inputs, parses `items.*.discount_pkr` and `payment.tendered_pkr` via `Money::parsePkrToPaisa`, passes `shift_id`, `idempotency_key`, normalized items, and cash payment to `CompleteSale`, remaps `*_paisa` errors to `*_pkr`, and redirects to `pos.sales.show` (`?print=1`).
- `GET /pos/sales` (`SaleController@index`) & `GET /pos/sales/{sale}` (`SaleController@show`): scoped paginated sales/receipt history (branch filter for owner, search by `receipt_no`, date/shift filter) and 80 mm printable receipt + reprint page. Never trusts client tenant, user, prices, totals, or unit costs.

### State flow, locking & failure paths
- **Shifts:** `open` -> `closed` (irreversible; `CloseShift` locks `shifts FOR UPDATE` before computing `cash_in`, `cash_out`, and `CalculateShiftCashSales`). Concurrent open-shift requests serialize on `users FOR UPDATE` and partial unique index `shifts_one_open_per_user_unique`, returning 422 `shift_already_open`.
- **Checkout & idempotency:** Client generates a UUID `idempotency_key` when a cart is initialized, keeps the exact key across retries/double-submits of the same payload, and regenerates a fresh key whenever cart lines, quantities, discounts, tendered amount, or active shift changes. `CompleteSale` locks `shifts FOR UPDATE` -> checks existing `(tenant_id, idempotency_key)` -> verifies SHA-256 `request_fingerprint` (returning the original `Sale` on exact match so controller redirects cleanly to its receipt, or 422 conflict on mismatch) -> locks `branch_stock` (`variant_id ASC`) -> allocates `document_counters` (`RCP-`) -> commits atomically.
- **UI guards vs server authority:** Frontend uses integer-paisa string math (no JS floats) to preview line totals, cashier discount cap warnings, and change due, plus disables submit while `processing`; `CompleteSale` and PostgreSQL triggers remain sole authority on prices, discounts, stock, and open-shift state.
- **80 mm thermal print CSS:** `resources/css/app.css` defines `@page` (`80mm auto`, `4mm` margin) and `@media print` rules hiding sidebar, header, buttons, and flash toasts while rendering the `.receipt-80mm` container cleanly in black-on-white monospace/sans alignment with `tabular-nums`.

## Out of scope
- Voids, refunds, customer credit (`udhaar`), non-cash/split payments, order-level proportional discounts, manager PIN override prompt inside cashier session, cart hold/resume, direct ESC/POS hardware bridge, and Phase 6E sales/profit reports & backups.

## Acceptance criteria
- [x] AC1: Owner, manager, and cashier see role- and branch-scoped shifts; open shift (max one open per user), mid-shift cash-in/out with mandatory reason, and shift close reconcile expected vs counted cash and lock closed shifts against further movements or sales.
- [x] AC2: Checkout enforces an active open shift for the actor, resolves active barcodes case-insensitively via keyboard-wedge input (`Enter`) and search, aggregates/displays live integer-paisa cart totals and change due, blocks zero/insufficient stock and above-limit cashier discounts with clear field errors, and completes sales via `CompleteSale`.
- [x] AC3: Repeated submission with the same `idempotency_key` and payload replays the original receipt without duplicating sales, stock deductions, or `receipt_no`; reusing a key with a modified payload returns a 422 conflict error.
- [x] AC4: Sales/receipt history is role-, branch-, and tenant-scoped; receipt view renders branch header/footer, line snapshots, tendered/change, 80 mm `@media print` thermal layout, and working reprint action; cross-tenant/cross-branch records return 404/403.
- [x] AC5: `unit_cost`, `average_cost`, COGS, and profit fields never appear in any Phase 6D Inertia or JSON payload; 3-locale translation keys match; PostgreSQL HTTP tests, Pint, TypeScript, and Vite build pass.

## Ordered tasks (1 commit each)
- [x] 1. Add POS navigation links, TypeScript types, 80 mm print CSS, and 3-locale translations — covers AC4, AC5.
- [x] 2. Add Shifts controller, Form Requests, routes, and Shift open/close/cash-movement UI (`/pos/shifts`, `/pos/shifts/{shift}`) with PostgreSQL HTTP tests — covers AC1, AC5.
- [x] 3. Add Checkout controller, barcode/search JSON endpoints, `CompleteSaleRequest`, routes, and full-width keyboard-wedge POS checkout UI (`/pos/checkout`) with idempotency key lifecycle — covers AC2, AC3, AC5.
- [x] 4. Add Sales/Receipt history controller, routes, and 80 mm printable receipt + reprint UI (`/pos/sales`, `/pos/sales/{sale}`) — covers AC4, AC5.
- [x] 5. Add comprehensive PostgreSQL HTTP tests for checkout, barcode lookup, cashier discount limits, zero-stock blocks, idempotency replay/conflict, cost omission, and cross-tenant/cross-branch isolation, and run full verification gates — covers AC1, AC2, AC3, AC4, AC5.

## Audit Verdict
- **Round 1:** FAIL / NEEDS CHANGES — 4 Must-Fix findings (stale open-shift branch leak after staff reassignment; float math & negative prefill in `CloseShiftSheet`; missing `date` filter on `GET /pos/sales`; missing HTTP-boundary failure-path tests).
- **Resolved in `b4aaa89`:** Scoped `$openShift` queries by accessible branch and guarded header shift actions with `openShift.can_manage`; switched `CloseShiftSheet` prefill to `formatDecimalPkr(Math.max(0, shift.expected_cash_paisa))`; added branch-timezone-safe `date` filter on `GET /pos/sales` + UI input; added HTTP tests for closed shift, wrong-user shift, tender/quantity validation, invalid shift inputs, branch reassignment, search cost omission, date/shift filters, and inactive/suspended guards.
- **Round 2:** **PASS / MERGE READY** (zero Must-Fix).
- **Optional P2 / Nits (deferred):** Global `@page { size: 80mm auto; }` scope in `app.css`; float division in `checkout.tsx` preview steppers/percent; disable cart controls while `submitting`; `multiplyMilli` vs `Quantity::multiplyExact`; `CashMovementSheet` `errors.branch_id` display; `ShiftController::cashSalesByShift` `::bigint` cast; redundant `whereHas` in `CheckoutController`; date input `aria-label`; hardcoded English +/- button labels; plural shift label on receipt; `adjustLineStep` fallback; session-expiry fetch message; `shift_id` `FILTER_VALIDATE_INT`; unpaginated shift cash movements.
