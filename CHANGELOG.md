# Changelog

- 2026-12-15 - phase-0-foundation: Docker + PostgreSQL 16 dev/test stack, Laravel 12 + React starter kit with public registration disabled, Asia/Karachi & multilingual scaffold, and GitHub Actions CI.
- 2026-12-15 - phase-1-tenancy-access: Multi-tenant shops & branches schema with composite FKs, fail-closed TenantContext/TenantScope + middleware, role policies (`shop_owner`, `manager`, `cashier`), shop/branch/staff management Actions, active-account auth enforcement, and idempotent DemoShopSeeder.

- 2026-12-15 - phase-2-catalog-vendors: Tenant-scoped catalog & vendor schema (`categories`, `units`, `products`, `product_variants`, `variant_packs`, `vendors`) with composite FKs and per-tenant unique indexes, float-free `Money` & `Quantity` utilities, catalog/vendor Policies and tenant-locked Actions (auto-generated editable `PRD-`/`VND-` codes, barcode lookup, decimal-unit integrity, soft deactivation), and extended idempotent `DemoShopSeeder`.
