# Review — `phase-0-foundation`

- **Date:** 2026-12-15
- **Branch:** `feature/phase-0-foundation`
- **Reviewers:** Judge, Breaker *(Pixel skipped: Playwright not installed; UI edits limited to removing starter-kit registration links and TS/Tailwind class fixes)*
- **Final Verdict:** **CLEAN** — Judge `[MERGE READY]`, Breaker `PASS` (0 open must-fix items)

---

## Round 1 Findings (Resolved in `dd78195`)

### Judge — `[NEEDS CHANGES]`
1. **`resources/js/pages/auth/login.tsx:25`** — `interface LoginForm` lacked index signature for Inertia v2 `FormDataType` (`tsc` error `TS2344`).
   - **Fixed:** Changed `interface LoginForm` to `type LoginForm = { ... }`.
2. **`resources/js/pages/auth/reset-password.tsx:24`** — `interface ResetPasswordForm` lacked index signature (`tsc` error `TS2344`).
   - **Fixed:** Changed `interface ResetPasswordForm` to `type ResetPasswordForm = { ... }`.
3. **`resources/js/pages/welcome.tsx:213`** — `style={{ mixBlendMode: 'plus-darker' }}` failed `csstype` `MixBlendMode` check (`tsc` error `TS2322`).
   - **Fixed:** Replaced with Tailwind utility class `mix-blend-plus-darker`.

### Breaker — 0 P0, 2 P1 High
1. **[P1 High] `compose.yaml:7-9, 24`** — Ports `8000`, `5173`, and `5432` were published on `0.0.0.0` with public-repo default PostgreSQL superuser credentials and `APP_DEBUG=true`.
   - **Fixed:** Bound all three ports to loopback `127.0.0.1:` (`127.0.0.1:${APP_PORT:-8000}:8000`, `127.0.0.1:${VITE_PORT:-5173}:5173`, `127.0.0.1:${FORWARD_DB_PORT:-5432}:5432`).
2. **[P1 High] `phpunit.xml:25-26`** — Missing `force="true"` and unset `DB_URL` allowed exported container/shell env vars or `.env` `DB_URL` to bypass `pos_testing` and wipe dev `pos` via `RefreshDatabase` or fall back to SQLite.
   - **Fixed:** Added both `<server>` (`$_SERVER`) and `<env force="true">` (`putenv`/`$_ENV`) entries for `DB_CONNECTION=pgsql`, `DB_DATABASE=pos_testing`, and `DB_URL=""`. Verified against hostile env (`DB_CONNECTION=sqlite DB_DATABASE=pos DB_URL=postgresql://.../pos`) with `FoundationEnvironmentTest` passing on `pgsql` + `pos_testing`.

---

## Round 2 Verification (`dd78195`)

- **Judge:** `[MERGE READY]`
- **Breaker:** `PASS` — all P0/P1 findings resolved.
- **Checks:** `npx tsc --noEmit` (0 errors), `npx eslint` on changed TSX files (0 errors, 0 warnings), `docker compose config --quiet` (pass), `./vendor/bin/pint --test` (53/53 pass), `npm run build` (pass), Pest full suite (33 passed, 148 assertions), GitHub Actions CI (pass).

---

## Non-Blocking Items (Nits & P2 Polish — Deferred)

- **Judge (nit) — `.github/workflows/ci.yml:57`:** Add `npx tsc --noEmit` to CI now that TypeScript passes cleanly.
- **Judge (nit) / Breaker (P2) — `docker/postgres/init-testing-db.sql:1`:** Replace `CREATE DATABASE pos_testing OWNER pos;` with `CREATE DATABASE pos_testing;` so custom `DB_USERNAME` values work on fresh volume init.
- **Breaker (P2) — `routes/auth.php:46`, `routes/settings.php:13,16`:** Add `throttle:6,1` to `POST /confirm-password`, `PUT /settings/password`, and `DELETE /settings/profile`.
- **Breaker (P2) — `.gitignore:2-4`:** Ignore `.env.*` (with `!.env.example`) to prevent accidental commit of `.env.local` / `.env.testing`.
- **Breaker (P2) — `routes/settings.php:13`, `ProfileController::destroy`:** Remove self-service user hard-delete in Phase 1 when introducing owner-managed staff deactivation (`is_active`).
