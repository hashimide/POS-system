date | stage | slug | note
2026-12-15 | init | phase-0-foundation | created branch feature/phase-0-foundation, CLAUDE.md, and progress.md; awaiting devflow size confirmation
2026-12-15 | planned | phase-0-foundation | Medium
2026-12-15 | docs | phase-0-foundation | consolidated master plan into docs/ROADMAP.md, removed superseded docs, updated CLAUDE.md and README.md
2026-12-15 | built | phase-0-foundation | task 1: Add Docker dev stack and LF .gitattributes
2026-12-15 | built | phase-0-foundation | task 2: Scaffold Laravel React starter kit with Pest and Pint
2026-12-15 | wip | phase-0-foundation | task 3 partial: configured pgsql + Asia/Karachi (.env.example, config/app.php, config/database.php, phpunit.xml); next: .gitkeep placeholders, FoundationEnvironmentTest, .env + migrate + Pest, then tasks 4-6

2026-12-15 | built | phase-0-foundation | task 3: Added app/{Actions,Policies,Support}/.gitkeep and FoundationEnvironmentTest; verified pgsql + pos_testing + Asia/Karachi (28 passed)

2026-12-15 | built | phase-0-foundation | task 4: Disabled public self-registration in routes and UI, removed starter registration controller/page/test, added RegistrationDisabledTest (7 auth tests passed)

2026-12-15 | built | phase-0-foundation | task 5: Added lang/{en,ur-Latn,ur}/messages.php scaffold and LocalizationScaffoldTest (4 passed)

2026-12-15 | built | phase-0-foundation | task 6: Added .github/workflows/ci.yml (Postgres 16 + Vite + Pint + Pest) and Docker README onboarding; all AC1-AC9 verified (33 tests, 148 assertions, Pint 53/53 pass)

2026-12-15 | verified | phase-0-foundation | added config/inertia.php (lowercase resources/js/pages for Linux CI), checked off Phase 0 in ROADMAP.md; PR #13 CI green, ready to merge into develop

2026-12-15 | reviewed | phase-0-foundation | clean (Judge MERGE READY, Breaker PASS; 3 TS + 2 P1 security fixes in dd78195)
2026-12-15 | shipped | phase-0-foundation | closed out plan.md, review.md, and CHANGELOG.md
2026-12-15 | planned | phase-1-tenancy-access | Large
2026-12-15 | built | phase-1-tenancy-access | task 1: Add PostgreSQL migrations for tenants, branches, and users tenancy/role columns
2026-12-15 | built | phase-1-tenancy-access | task 2: Add enums, TenantContext, TenantScope, models, and factories
2026-12-15 | built | phase-1-tenancy-access | task 3: Add ResolveTenantContext middleware, active login checks, disable self-delete, and add localization keys
2026-12-15 | built | phase-1-tenancy-access | task 4: Add TenantPolicy, BranchPolicy, and UserPolicy
2026-12-15 | built | phase-1-tenancy-access | task 5: Add shop settings, branch, and staff management Action classes
2026-12-15 | built | phase-1-tenancy-access | task 6: Add idempotent DemoShopSeeder and wire DatabaseSeeder
2026-12-15 | tested | phase-1-tenancy-access | pass (78 passed, Pint + tsc pass)
2026-12-15 | reviewed | phase-1-tenancy-access | clean (Judge MERGE READY, Breaker PASS; 1 P0 + 4 P1 + 4 Judge fixes in edbc318)
2026-12-15 | shipped | phase-1-tenancy-access | closed out plan.md, review.md, architecture-index.md, ROADMAP.md, and CHANGELOG.md
2026-12-15 | planned | phase-2-catalog-vendors | Large

2026-12-15 | built | phase-2-catalog-vendors | task 1: Add PostgreSQL migrations for catalog and vendors and sync vendors.is_active in ROADMAP
2026-12-15 | built | phase-2-catalog-vendors | task 2: Add float-free Money and Quantity helpers
2026-12-15 | built | phase-2-catalog-vendors | task 3: Add Phase 2 tenant-scoped models, Tenant relationships, and factories
2026-12-15 | built | phase-2-catalog-vendors | task 4: Add CategoryPolicy, UnitPolicy, ProductPolicy, ProductVariantPolicy, VariantPackPolicy, and VendorPolicy
2026-12-15 | built | phase-2-catalog-vendors | task 5: Add Category and Unit actions and Phase 2 localization keys
2026-12-15 | built | phase-2-catalog-vendors | task 6: Add Product, ProductVariant, VariantPack, and FindVariantPackByBarcode actions
2026-12-15 | built | phase-2-catalog-vendors | task 7: Add Vendor actions and extend DemoShopSeeder with catalog and vendors
2026-12-15 | tested | phase-2-catalog-vendors | pass (162 passed, Pint + tsc + build pass)
2026-12-15 | reviewed | phase-2-catalog-vendors | clean (Judge MERGE READY, Breaker PASS; 4 P1 + Judge must-fix resolved in 0928d3b)
2026-12-15 | shipped | phase-2-catalog-vendors | closed out plan.md, spec.md, architecture-index.md, ROADMAP.md, and CHANGELOG.md
2026-12-15 | planned | phase-3-stock-grn | Large
2026-12-15 | built | phase-3-stock-grn | task 1: Add PostgreSQL migrations for stock, GRN, and document counters and sync ROADMAP
2026-12-15 | built | phase-3-stock-grn | task 2: Add Phase 3 enums and float-free BCMath Quantity and Cost helpers
2026-12-15 | built | phase-3-stock-grn | task 3: Add Phase 3 tenant-scoped models, immutability hooks, inverse relations, and factories
2026-12-15 | built | phase-3-stock-grn | task 4: Add GoodsReceiptPolicy, BranchStockPolicy, and StockMovementPolicy
2026-12-15 | built | phase-3-stock-grn | task 5: Add NextDocumentNumber, Purchasing GRN Actions, and Phase 3 localization keys
2026-12-15 | built | phase-3-stock-grn | task 6: Add AdjustStock action and extend DemoShopSeeder with idempotent opening GRN
2026-12-15 | tested | phase-3-stock-grn | pass (269 passed, Pint + tsc + build pass)
2026-12-16 | reviewed | phase-3-stock-grn | clean (Judge MERGE READY, Breaker PASS; 1 P1 + 1 Judge must-fix resolved in ab45bb7)
2026-12-16 | shipped | phase-3-stock-grn | closed out plan.md, spec.md, architecture-index.md, ROADMAP.md, and CHANGELOG.md

2026-12-16 | planned | phase-4a-shifts | Risky

2026-12-16 | built | phase-4a-shifts | task 1: Add PostgreSQL migrations for shifts and cash_movements with triggers and sync ROADMAP

2026-12-16 | built | phase-4a-shifts | task 2: Add CashMovementDirection enum and float-free Money paisa helpers

2026-12-16 | built | phase-4a-shifts | task 3: Add Shift and CashMovement models, immutability hooks, inverse relations, and factories

2026-12-16 | built | phase-4a-shifts | task 4: Add ShiftPolicy and CashMovementPolicy with RBAC and tenant isolation tests

2026-12-16 | built | phase-4a-shifts | task 5: Add shift localization keys, CalculateShiftCashSales seam, OpenShift, RecordCashMovement, and CloseShift actions with tests

2026-12-16 | shipped | phase-4a-shifts | Auditor PASS, full gate green (314 passed, 2645 assertions)

2026-12-16 | planned | phase-4b-checkout | Risky

2026-12-16 | built | phase-4b-checkout | task 1: Add PostgreSQL migrations for cashier_max_discount_bps, sales, sale_items, payments, and stock_movements sale CHECK and sync ROADMAP

2026-12-16 | built | phase-4b-checkout | task 2: Add PaymentMethod enum, Money::multiplyQuantityByPaisa & exceedsDiscountBps, and optional cashier_max_discount_bps on UpdateShopSettings

2026-12-16 | built | phase-4b-checkout | task 3: Add Sale, SaleItem, and Payment models, immutability hooks, inverse relations, and factories

2026-12-16 | built | phase-4b-checkout | task 4: Add SalePolicy, SaleItemPolicy, and PaymentPolicy with RBAC and cost-visibility tests

2026-12-16 | built | phase-4b-checkout | task 5: Add checkout localization keys, implement CompleteSale, wire CalculateShiftCashSales into live payments, and add end-to-end tests

2026-12-16 | shipped | phase-4b-checkout | Auditor PASS, full gate green (341 passed, 2952 assertions)
2026-12-16 | planned | phase-5-reports | Risky
2026-12-16 | built | phase-5-reports | task 1: Add SalesReportPeriod enum and immutable report DTOs with cashier profit-key omission
2026-12-16 | built | phase-5-reports | task 2: Extend SalePolicy with viewReport and viewProfitReport gates and policy tests
2026-12-16 | built | phase-5-reports | task 3: Add Phase 5 localization keys and implement GenerateSalesReport action with PostgreSQL feature tests
2026-12-16 | shipped | phase-5-reports | Auditor PASS, full gate green (349 passed, 3261 assertions)

2026-12-17 | planned | phase-6a-shell-admin | Risky

2026-12-17 | built | phase-6a-shell-admin | task 1: Add design tokens, docs/ui-system.md, Money bps helpers, and 3-locale UI keys

2026-12-17 | built | phase-6a-shell-admin | task 2: Refactor HandleInertiaRequests to explicit safe projections and update TypeScript contracts

2026-12-17 | built | phase-6a-shell-admin | task 3: Build compact shadcn App Shell, primitives, DashboardController, Dashboard, Login, and Welcome

2026-12-17 | built | phase-6a-shell-admin | task 4: Add Shop Settings and Branches controllers, Form Requests, Inertia screens, and HTTP tests

2026-12-17 | built | phase-6a-shell-admin | task 5: Add Staff Management controller, Form Requests, Inertia screen, and HTTP tests

2026-12-17 | built | phase-6a-shell-admin | task 6: Add Dashboard role-scoping and inactive/suspended logout tests; all 6 tasks verified (150 targeted tests, Pint, tsc, Vite build)

2026-12-17 | shipped | phase-6a-shell-admin | Auditor PASS, full gate green (393 passed, 3714 assertions)

2026-12-17 | planned | phase-6b-catalog-vendors | Risky (auto-approved by user)

2026-12-17 | built | phase-6b-catalog-vendors | task 1: Add Quantity::formatDisplay, 3-locale Phase 6B keys, TS types, and Inventory sidebar group

2026-12-17 | built | phase-6b-catalog-vendors | task 2: Add Categories and Units controllers, Form Requests, CategoryTree helper, and Inertia screens

2026-12-17 | built | phase-6b-catalog-vendors | task 3: Add Products, Variants, and VariantPacks controllers, Form Requests, and scoped routes

2026-12-17 | built | phase-6b-catalog-vendors | task 4: Build Products index, Product detail (Variants + Pack Sizes) workspace, and PaginationBar

2026-12-17 | built | phase-6b-catalog-vendors | task 5: Add Vendors controller, Form Requests, routes, and Inertia screen

2026-12-17 | built | phase-6b-catalog-vendors | task 6: Add PostgreSQL HTTP feature tests for Categories, Units, Products/Variants/Packs, and Vendors (96 passed, Pint, tsc, Vite build)

2026-12-17 | shipped | phase-6b-catalog-vendors | Auditor PASS, full gate green (409 passed, 4117 assertions)

2026-12-18 | planned | phase-6c-stock-grn | Risky (DevFlow v2); user authorized full Phase 6C build

2026-12-18 | built | local-runtime | Switched Compose to PostgreSQL-only; updated Windows setup in CLAUDE.md, README.md, .env.example, ROADMAP.md, and CHANGELOG.md

2026-12-18 | built | phase-6c-stock-grn | tasks 1-4: stock, ledger, GRN draft/post, adjustments, localized UI, and PostgreSQL HTTP tests

2026-12-18 | shipped | phase-6c-stock-grn | Auditor PASS; 417 tests (4281 assertions), Pint, tsc, Vite build green; manual browser check delegated to user

2026-12-18 | planned | phase-6d-shifts-checkout | Risky

2026-12-18 | built | phase-6d-shifts-checkout | task 1: Add POS navigation links, TypeScript types, 80 mm print CSS, and 3-locale translations

2026-12-18 | built | phase-6d-shifts-checkout | task 2: Add Shifts controller, Form Requests, routes, and Shift open/close/cash-movement UI with PostgreSQL HTTP tests

2026-12-18 | built | phase-6d-shifts-checkout | task 3: Add Checkout controller, barcode/search JSON endpoints, CompleteSaleRequest, routes, and full-width keyboard-wedge POS checkout UI

2026-12-18 | built | phase-6d-shifts-checkout | task 4: Add Sales/Receipt history controller, routes, and 80 mm printable receipt + reprint UI

2026-12-18 | built | phase-6d-shifts-checkout | task 5: Add comprehensive PostgreSQL HTTP tests for checkout, barcode lookup, discount limits, zero-stock, idempotency, cost omission, and isolation

2026-12-21 | shipped | phase-6d-shifts-checkout | Auditor PASS (round 2); 424 tests (4572 assertions), Pint, tsc, Vite build green; manual browser check pending