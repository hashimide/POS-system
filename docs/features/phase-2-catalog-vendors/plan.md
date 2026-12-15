# Phase 2 — Catalog & Vendors

- **Slug:** phase-2-catalog-vendors
- **Size:** Large (chosen by user)
- **Size reason:** New database tables and migrations (`categories`, `units`, `products`, `product_variants`, `variant_packs`, `vendors`), money column (`price_paisa`) and `Money` helper, role policies, and `CLAUDE.md` tenant isolation and money math risks.
- **Status:** building
- **Created:** 2026-12-15
- **Files:** spec.md | design.md | tasks.md

## Decisions log
- 2026-12-15: Added `is_active` (default `true`) to `vendors` to prohibit hard deletes and preserve future Phase 3 GRN referential integrity; sync `docs/ROADMAP.md` §6 during implementation.
- 2026-12-15: Included `App\Support\Money` in Phase 2 alongside the first `*_paisa` column (`variant_packs.price_paisa`).
