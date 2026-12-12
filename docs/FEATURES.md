# POS System — Features

A comprehensive overview of the features for the multi-tenant Point of Sale (POS) and inventory management system, organized by release stage and aligned with the project's proposed plan (`docs/PROPOSED_PLAN.md`) and roadmap (`docs/ROADMAP.md`).

---

## 1. System Overview

- **Multi-Tenant & Branch-Ready:** Designed from day one so multiple shops (tenants) can share one application with strict data isolation, and each shop can expand to multiple branches.
- **Tech Stack:** Laravel + PostgreSQL backend (built first via Action classes and feature tests) with an Inertia + React frontend.
- **Multilingual Ready:** Translation keys structured from day one for **English**, **Roman Urdu**, and **Urdu** (including optional Urdu product names and planned RTL support).

---

## 2. Core Features (First Release / MVP)

The first release supports a single shop with one branch handling end-to-end daily operations: catalog setup, stock receiving, cash sales, shift closing, and sales reporting.

### 2.1 Shops, Branches & Role-Based Access Control
- **Tenant & Branch Setup:** Shop profiles, branch details, custom receipt headers/footers, and branch-level timezone configuration (defaulting to `Asia/Karachi`).
- **User Management:** Shop owners manage staff accounts (create, edit, deactivate) without public self-registration; every cashier has their own login.
- **Role-Based Permissions:**
  - **Shop Owner:** Full access to all branches, users, settings, catalog, stock, and reports.
  - **Manager:** Manages their assigned branch — categories, products, prices, vendors, GRNs, stock adjustments, higher discounts, cost/profit visibility, and branch reports.
  - **Cashier:** Opens and closes their own shift, processes sales, prints receipts, applies discounts within allowed limits, and views their own shift summary.

### 2.2 Product Catalog & Pack-Size Selling
- **Categories & Sub-Categories:** Reusable product categories with optional parent/child nesting for fast browsing and reporting.
- **Units of Measure:** Standard units (`piece`, `kg`, `g`, `litre`, `dozen`) with per-unit decimal rules (`allows_decimal`).
- **Products:** Unique auto-generated (editable) product codes per shop, English name, optional Urdu name, active/inactive status, and stock-tracking toggle.
- **Product Variants:** Stockable items tied to a base unit with exact decimal quantity support and configurable reorder levels.
- **Flexible Pack Sizes:** Sell a single piece, partial pack, or full box/carton from the same stock pool — each pack size has its own selling price, barcode, and base-unit multiplier (e.g., selling 1 box of 24 deducts 24 pieces from stock).

### 2.3 Purchasing & Goods Received Notes (GRN)
- **Vendor Directory:** Register suppliers with vendor code, name, phone, and address.
- **Draft-to-Post GRN Workflow:** Create draft Goods Received Notes with vendor, branch, invoice number, received date, pack sizes, quantities, and unit costs; review and post atomically.
- **Weighted Average Costing:** Automatically recalculates branch-level weighted average unit cost (stored to 4 decimal places) when a GRN is posted.
- **Immutable Receiving Records:** Once posted, a GRN receives a gap-free sequential GRN number and cannot be edited or deleted.

### 2.4 Inventory & Stock Management
- **Per-Branch Stock Balances:** Tracks current quantity and weighted average cost per variant per branch.
- **Immutable Stock Ledger:** Every stock increase or decrease records a corresponding `stock_movements` entry in the same database transaction, noting reference, user, and reason.
- **Manual Stock Adjustments:** Authorized managers and owners can record stock corrections (opening stock, damage, shrinkage, count corrections) with mandatory notes.
- **Zero-Stock Protection:** Sales are blocked when branch stock is insufficient, using consistent row-level locking to prevent overselling (even when multiple pack sizes of the same variant appear in one cart).

### 2.5 Shifts & Cash Drawer Control
- **Shift Lifecycle:** Cashiers open a shift with an opening cash count (limited to one open shift per cashier) and close it with a physical counted cash amount.
- **Cash Movements:** Record mid-shift cash-in and cash-out drawer events (e.g., safe drops, change replenishment, petty cash) with a mandatory reason.
- **Drawer Reconciliation:** Automatically computes expected cash (`opening cash + cash sales + cash in - cash out`) to highlight shortages or overages at closing time.

### 2.6 Point of Sale (Checkout) & Receipts
- **Fast Cash Checkout:** Supports barcode scanning (keyboard-wedge scanner), instant product search, pack-size selection, quantity controls, line-level discounts, tendered amount, and automatic change calculation.
- **Server-Side Calculation:** All prices, discounts, and totals are computed and validated by the server — client totals are never trusted.
- **Historical Snapshots:** Each sale line stores snapshots of product name, variant, pack size, selling price, and unit cost at the time of sale so future price/cost edits never alter past records.
- **Printable Receipts & Sales Lookup:** 80 mm thermal-ready receipt layout, gap-free sequential receipt numbers per branch, and receipt history search/reprint.
- **Double-Submit Protection:** Request idempotency keys ensure duplicate checkout submissions return the original receipt instead of creating duplicate sales.

### 2.7 Sales & Profit Reports
- **Time-Period Reporting:** Daily, weekly, and monthly sales reports aligned with the shop's configured timezone.
- **Key Metrics:** Total sales count, gross/net revenue, total discounts, breakdowns by cashier and by branch.
- **Gross Profit Visibility:** Cost of goods sold (COGS) and gross profit margins restricted to managers and shop owners.

---

## 3. Next Release Features

Planned immediately after the MVP is running smoothly:

- **Voids & Refunds:** Manager-approved sale voids and partial/full refunds with mandatory reason logging, stock reversal, shift/payment tracking, and validation against originally sold quantities.
- **Vendor Returns:** Return damaged, expired, or excess stock back to suppliers with matching stock ledger deductions and reference numbers.
- **Customer Profiles & Credit (`Udhaar`) Ledger:**
  - Customer directory with phone, address, purchase history, and configurable credit limits.
  - Append-only debit (credit sale) and credit (payment received) ledger with live calculated balances and printable customer statements.
  - Manager approval required when a credit sale exceeds a customer's limit.
- **Order-Level Discounts & Manager Override:** Whole-bill discounts distributed proportionally across sale lines (handling rounding remainders cleanly), plus quick manager PIN/credential approval for above-limit discounts or voids.
- **Additional Payment Methods & Split Payments:** Record card, bank transfer (IBFT/Raast), and mobile wallet (JazzCash/EasyPaisa) payments, plus split payments across multiple methods on a single receipt.
- **Hold & Resume Cart:** Park an in-progress cart (e.g., while a customer grabs another item) and serve the next customer without losing the cart.
- **Keyboard-First Fast Checkout:** Full keyboard shortcuts for search, quantity change, discount, tender, and complete sale for high-speed counters.
- **Report Exports:** One-click CSV and PDF exports for sales, shifts, best sellers, low stock, and customer ledgers.
- **Platform Owner Portal:** Separate admin portal (on its own domain and user table) for onboarding client shops, toggling tenant status, and recording manual subscription/dues payments.

---

## 4. Extended & Future Features

### 4.1 Checkout Experience & Customer Engagement
- **Promotions, Bundles & Tiered Pricing:** Scheduled percentage/flat promotions, Buy-X-Get-Y (BOGO) offers, combo bundles, and automatic wholesale/volume price tiers.
- **Loyalty Points & Rewards:** Earn points per rupee spent and redeem points as checkout discounts with configurable expiry rules.
- **Gift Cards & Store Credit Vouchers:** Issue, check balance, and redeem serialized store credit or gift vouchers.
- **Digital Receipts:** Send receipts and `udhaar` payment reminders via WhatsApp, SMS, or email.
- **Customer-Facing Display:** Secondary screen/pole display showing scanned items, running subtotal, discounts, and change due.

### 4.2 Inventory, Warehouse & Supply Chain
- **Physical Stocktaking / Cycle Counts:** Guided shelf-count sessions (full or per-category) that compare counted vs. system stock, generate variance reports, and post approved adjustments.
- **Multi-Branch Operations & Stock Transfers:** Day-to-day multi-branch management with dispatch/receive inter-branch transfer orders and in-transit stock tracking.
- **Purchase Orders (PO):** Issue formal purchase orders to vendors, track pending deliveries, and convert POs directly into GRNs (including partial deliveries).
- **Batch & Expiry Management:** Track batch/lot numbers and expiry dates with FEFO (First-Expired, First-Out) guidance and near-expiry alerts.
- **Barcode & Shelf Label Printing:** Generate and print custom barcode stickers (Code128/EAN-13) and shelf price tags for loose or unbarcoded products.
- **Low-Stock Alerts & Automated Reorder Suggestions:** Dashboard alerts and suggested vendor reorder quantities based on reorder levels and recent sales velocity.
- **Bulk Catalog Import & Price Updates:** Import/export products, pack sizes, and bulk price changes via CSV/Excel templates with validation previews.

### 4.3 Accounting, Expenses & Compliance
- **Shop Expenses & Petty Cash:** Record daily operating expenses (utilities, rent, salaries, maintenance) by category to distinguish gross profit from net profit.
- **Vendor Credit & Payables Ledger:** Track purchases made on credit from suppliers, partial vendor payments, and outstanding supplier balances.
- **Tax Engine & FBR POS Integration:** Configurable tax rates (inclusive or exclusive per product/category), tax summaries for filing, and FBR POS real-time invoice reporting with QR codes.
- **Executive Dashboard & Analytics:** Real-time KPI cards, hourly peak-sales heatmaps, slow-moving/dead-stock reports, category performance, and inventory valuation summaries.

### 4.4 Hardware, Offline & Multi-Device Support
- **Direct Thermal Printer & Cash Drawer Kick:** Native ESC/POS printing without browser print dialogs and automatic cash drawer opening on cash sales/refunds.
- **Weighing Scale Integration:** Support barcode-embedded weight/price labels and digital scale input for loose grocery, meat, or bulk items.
- **Offline-Capable Checkout Mode:** Continue scanning and billing during temporary internet outages with automatic background sync and conflict checks once reconnected.
- **Tablet & Touch-Friendly POS Layout:** Responsive grid-based touch interface with product thumbnails and quick-tap category tiles for counters without keyboards.
- **Multi-Register / Terminal Tracking:** Separate register/counter IDs within the same branch for independent drawer tracking and printer routing.

### 4.5 Administration, Localization & Operations
- **Full Urdu (RTL) & Roman Urdu Localization:** Complete right-to-left Urdu UI screens, Roman Urdu interface option, and bilingual English/Urdu printed receipts.
- **Audit Log UI & Compliance Reports:** Searchable screens and exports showing who performed every sensitive action (price changes, discounts, voids, stock adjustments, role edits) and when.
- **Specialized Staff Roles & Custom Permissions:** Dedicated `Stock Keeper`, `Accountant`, and `Auditor` roles, plus fine-grained per-role permission toggles.
- **Scheduled Automated Backups:** Automated daily `pg_dump` backups with retention policies, offsite storage options, and documented restore verification.
- **Custom Receipt Branding:** Upload shop logo, tax/NTN numbers, WhatsApp contact, QR codes, and return/exchange policies per branch.

---

## 5. Core Financial & Technical Guarantees

- **Exact Money & Quantity Math:** Monetary amounts are stored as whole integer **paisa** (no floating-point arithmetic); unit costs use 4-decimal precision and quantities use exact decimals.
- **Transactional Integrity:** Sales, refunds, transfers, and GRNs are committed all-or-nothing in database transactions alongside their stock and financial ledger entries.
- **Strict Immutability:** Posted sales, GRNs, stock movements, and credit ledger entries are never modified or deleted — corrections always happen via explicit reversing entries.
- **Concurrency Safety:** Deterministic row-level locking prevents race conditions and negative inventory under simultaneous checkouts.
- **Tenant Isolation:** Global tenant scoping, per-tenant uniqueness constraints (product codes, barcodes), and automated tests guarantee one shop can never access another shop's data.
