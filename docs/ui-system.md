# POS System — UI Design System (`docs/ui-system.md`)

> Single source of truth for design tokens, layout geometry, density, states, and component usage across all Phase 6 MVP screens. Every screen in Phases 6A–6E must consume these tokens and patterns without introducing one-off hex colors or ad-hoc spacing.

## 1. Visual Direction & Palette

- **Style:** Modern compact `shadcn/ui` (Warm Zinc / Stone neutrals + Emerald primary accent).
- **Modes:** Light mode default, full dark mode parity via `.dark` class on `<html>`.
- **Source of truth in CSS:** `resources/css/app.css` (`@theme` + `:root` + `.dark`). Never hardcode hex/RGB colors inside React components.

### Surface & Neutral Tokens
| Token | Role | Light | Dark |
|---|---|---|---|
| `--background` | Main canvas / page backdrop | Warm off-white (`hsl(40 12% 97.5%)`) | Deep warm zinc (`hsl(24 10% 7%)`) |
| `--card` | Elevated content cards, tables, panels | Pure white (`hsl(0 0% 100%)`) | Warm zinc card (`hsl(24 9% 10%)`) |
| `--muted` | Subtle headers, recessed strips, secondary chips | Warm zinc (`hsl(36 8% 94%)`) | Elevated zinc (`hsl(24 7% 14%)`) |
| `--muted-foreground` | Secondary labels, captions, table headers | Warm stone (`hsl(24 5% 43%)`) | Muted zinc (`hsl(30 5% 63%)`) |
| `--border` | Crisp 1px card, input, and divider hairlines | `hsl(30 7% 88%)` | `hsl(24 7% 18%)` |
| `--sidebar-background` | Inset navigation rail | `hsl(36 10% 96%)` | `hsl(24 10% 8.5%)` |

### Brand & Semantic Tokens
| Token | Role | Light | Dark |
|---|---|---|---|
| `--primary` | Primary CTA, active focus, active nav accent | Emerald 600 (`hsl(160 84% 32%)`) | Emerald 500 (`hsl(160 72% 42%)`) |
| `--primary-foreground` | Text on primary surfaces | `hsl(0 0% 100%)` | `hsl(160 40% 6%)` |
| `--success` / `--success-subtle` | Active status, posted GRN, completed sale, toast | Emerald 600 / soft tint | Emerald 400 / dark tint |
| `--warning` / `--warning-subtle` | Low stock, draft GRN, caution notices | Amber 600 / soft tint | Amber 400 / dark tint |
| `--destructive` / `--destructive-subtle` | Deactivate, errors, negative stock alert | Rose 600 / soft tint | Rose 500 / dark tint |
| `--info` / `--info-subtle` | Role pills, neutral operational metadata | Sky 600 / soft tint | Sky 400 / dark tint |

## 2. Typography & Numeric Precision

- **Font stack:** `Instrument Sans` (`--font-sans`) for all UI chrome and headings; `ui-monospace` (`font-mono`) for receipts, barcodes, product/vendor codes, and IDs.
- **Scale:**
  - Page title (`PageHeader`): `text-lg font-semibold tracking-tight` (`18px`)
  - Section / Card title: `text-sm font-semibold` (`14px`)
  - Body / table cells / inputs: `text-sm` (`14px`)
  - Table column headers / micro-labels: `text-xs font-medium text-muted-foreground` (`12px`)
  - KPI stat figures: `text-2xl font-semibold tracking-tight tabular-nums` (`24px`)
- **Mandatory numeric rule:** Always apply `tabular-nums` on every currency figure (`Rs`), percentage, stock quantity, count, timestamp, and code so columns align vertically.
- **No italic headings:** Keep all display and section headings upright (`font-style: normal`).

## 3. Compact Desktop Layout & Density

- **App Shell (`AppSidebarLayout`):**
  - Collapsible inset left sidebar: `220px` (`13.75rem`) expanded, `52px` (`3.25rem`) collapsed icon rail.
  - Sticky top bar (`AppSidebarHeader`): `48px` (`h-12`) with sidebar toggle, breadcrumbs, shop/branch context pill, active role badge, and appearance toggle.
  - Main content container: padded `p-4 md:p-5`, max readable width `max-w-7xl` for admin/reporting views (full width on future POS Checkout screen).
- **Compact control geometry:**
  - Default buttons, inputs, and selects: `h-9` (`36px`). Small inline table actions: `h-8` (`32px`).
  - Table rows: `h-10` (`40px`) with `px-3 py-2` cells and subtle hover tint (`hover:bg-muted/40`).
  - Card padding: `p-4` (`16px`) header/body.
  - Border radius: `--radius: 0.5rem` (`8px` cards/sheets, `6px` inputs/buttons).
- **Responsive floor:** Desktop-first (1280px–1920px), gracefully responsive down to `375px` with sidebar collapsing into a mobile Sheet drawer and tables wrapped in `overflow-x-auto` containers (zero page-level horizontal scroll).

## 4. CRUD & Interaction Patterns

- **Admin Create / Edit (`Sheet` drawer):** Use a right-side `Sheet` (`w-full sm:max-w-[440px]`) for Create and Edit forms (Branches, Staff, and future Catalog/Vendors) so the underlying table stays visible. Place Save/Cancel in a pinned footer.
- **Destructive / Status Confirmation (`Dialog`):** Use a compact centered `Dialog` (`max-w-md`) for irreversible or sensitive status transitions (e.g., Deactivate/Activate staff), naming the target entity and consequences plainly.
- **Page Header (`PageHeader`):** Title + concise 1-line subtitle on the left; single primary action button on the right.
- **Flash Notifications (`FlashToaster`):** Floating bottom-right dismissible toast mounted in `AppSidebarLayout` for `flash.success` and `flash.error` session messages.

## 5. Mandatory Four View States

Every data view and form must handle all four states explicitly:
1. **Loading:** Disabled submit buttons with spinner + clear verb (`Saving...`) and non-jumping layout.
2. **Empty:** `EmptyState` component with icon, plain-language explanation, and either a primary CTA or a "Reset filters" button.
3. **Error:** Inline `InputError` directly beneath each invalid field (preserving user input and keeping Sheet/Dialog open), plus `FlashToaster` / inline alert for action-level errors.
4. **Success:** Crisp rendered table/cards with `StatusBadge` pills and toast confirmation on mutations.

## 6. Accessibility, Copy & Localization

- Pair every `<Input>`, `<Select>`, and `<Textarea>` with a visible `<Label htmlFor="...">`.
- Keep all Radix `Sheet`, `Dialog`, `Select`, and `DropdownMenu` controls keyboard-accessible with visible `focus-visible` emerald rings.
- Buttons use direct imperative verbs ("Add branch", "Save changes", "Deactivate"), never vague "Submit".
- Route 100% of UI labels, buttons, empty states, and flash messages through `lang/{en,ur-Latn,ur}/messages.php` via `useTranslations()`, maintaining strict 3-locale key parity.
