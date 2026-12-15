# Phase 1: Shops, Branches & Access

- **Slug:** phase-1-tenancy-access
- **Size:** Large (chosen by user)
- **Size reason:** Adds new database tables/columns (`tenants`, `branches`, `users` tenancy/role columns), introduces roles/permissions and multi-tenant global scoping, and triggers `CLAUDE.md` project risks (Tenant isolation, Access control).
- **Status:** building
- **Created:** 2026-12-15
- **Files:** spec.md | design.md | tasks.md

## Decisions log
- 2026-12-15: User confirmed Large size (`Scout` + `Blueprint` in `/mh-plan`, `Judge` + `Breaker` in `/mh-review`).
- 2026-12-15: Per user instruction, build tasks in `tasks.md` exclude writing/updating tests; all test authoring and execution happen in `/mh-test` (via Trap and Runner).

