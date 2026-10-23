# Dutrun Admin Frontend Design System

## 1. Atmosphere & Identity

Dutrun is an operational command center for print production, sales, finance, inventory, and delivery. It should feel direct, alert, and practical: a bright workspace with strong Dutrun orange accents, black navigation, compact data cards, and enough whitespace to keep dense role dashboards readable. The signature is an orange-led status language that turns queues, risks, and handoffs into scannable work signals.

The `@efferd/dashboard-3` block is installed as a structural reference and component source. Its support-dashboard content must not be copied into product pages; reuse only the pattern language: compact stat cards, shadcn controls, dropdown row actions, filterable charts, skeleton/empty states, and responsive card/table composition.

## 2. Color

### Palette

| Role | Token | Light | Dark | Usage |
|------|-------|-------|------|-------|
| Brand/orange | `--brand-orange` | `#ff5a00` | `#ff5a00` | Primary action, active navigation, key status accents |
| Brand/orange-dark | `--brand-orange-dark` | `#d94c00` | `#ff8a3d` | Hover/action text and strong accents |
| Brand/yellow | `--brand-yellow` | `#ffd400` | `#ffd400` | Due-soon and caution signals |
| Brand/cyan | `--brand-cyan` | `#00aeef` | `#45cfff` | Focus rings, informational accents |
| Brand/red | `--brand-red` | `#ef233c` | `#ff6678` | Delays, errors, destructive risk |
| Surface/base | `--surface` | `#ffffff` | `#211914` | Panels and cards |
| Surface/soft | `--surface-soft` | `#f8fafc` | `#2a211c` | Page background, nested cards |
| Surface/warm | `--surface-warm` | `#fff7ef` | `#271f1a` | Warm emphasis panels |
| Text/primary | `--brand-ink` | `#111111` | `#ffffff` | Main headings and important values |
| Text/muted | `--text-muted` | `#667085` | `#a8b0bd` | Labels, captions, secondary text |
| Border/default | `--line` | `#d7dde7` | `#3a3029` | Card borders, input borders |
| Border/soft | `--line-soft` | `#e8edf3` | `#40352d` | Dividers and subtle chart grid lines |

### Rules

- Orange is the primary Dutrun action color; use cyan only for focus/information and red/yellow only for status severity.
- Cards should use soft tinted backgrounds for status, not saturated solid fills.
- New colors must be added here before use in component CSS.

## 3. Typography

### Scale

| Level | Size | Weight | Line Height | Tracking | Usage |
|-------|------|--------|-------------|----------|-------|
| Display | `32px / 2rem` | 800 | 1.1 | `-0.03em` | Workspace page titles |
| H1 | `30px / 1.875rem` | 800 | 1.15 | `-0.02em` | Overview hero role heading |
| H2 | `24px / 1.5rem` | 800 | 1.2 | `-0.015em` | Panel titles |
| H3 | `18px / 1.125rem` | 800 | 1.25 | `-0.01em` | Card titles and values |
| Body | `16px / 1rem` | 500 | 1.55 | 0 | Default dashboard text |
| Body/sm | `14px / 0.875rem` | 500 | 1.45 | 0 | Labels and supporting details |
| Caption | `12px / 0.75rem` | 700 | 1.35 | `0.02em` | Badges, metadata, chart labels |
| Overline | `11px / 0.6875rem` | 800 | 1.2 | `0.12em` | Role/page eyebrow text |

### Font Stack

- Primary: `Geist Variable, Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`
- Numeric data: use tabular figures via `font-variant-numeric: tabular-nums`

### Rules

- Keep body text at or above 14px.
- Dashboard numbers should use tabular figures.
- Use sentence case for panel headings except existing role/page names.

## 4. Spacing & Layout

### Base Unit

All spacing derives from a 4px base.

| Token | Value | Usage |
|-------|-------|-------|
| `--space-1` | `4px` | Tight icon gaps |
| `--space-2` | `8px` | Compact rows and chip padding |
| `--space-3` | `12px` | Input/card inner gap |
| `--space-4` | `16px` | Standard card padding |
| `--space-5` | `20px` | Hero padding |
| `--space-6` | `24px` | Panel padding |
| `--space-8` | `32px` | Page section separation |

### Grid

- App shell: fixed left sidebar plus fluid workspace.
- Overview desktop: two-column content with a `minmax(300px, 360px)` right rail.
- Responsive breakpoints: collapse dashboard grids below 920px; single-column content below 700px.

### Rules

- Dense operational pages may use compact cards, but each analytic cluster needs a clear heading and purpose.
- Specialist role dashboards should put role-specific queue analytics before broad company metrics.

## 5. Components

### App Shell

- **Structure**: sidebar navigation, topbar, workspace main content.
- **States**: active nav item, mobile open/closed, mobile topbar utilities collapsed/expanded, focus-visible, dark theme.
- **Accessibility**: active nav uses `aria-current="page"`; mobile menu has explicit close/open labels.
- **Motion**: panel entry uses existing fade/scale animations only.

### Panel

- **Structure**: `.panel` with `.panel-heading`, icon, title, optional summary, content grid.
- **Variants**: default, side-panel, chart panel, role analytics panel.
- **States**: hover only when clickable; focus ring for panel buttons.
- **Accessibility**: headings describe the card; empty states use plain text.

### Dashboard Control Bar

- **Structure**: shadcn `Card` with `Select`, `Badge`, `Button`, and `Tooltip` controls.
- **Behavior**: focus selector filters the role dashboard data in-place; flow/focus toggle switches management workboard views; refresh reloads the existing backend-backed datasets.
- **States**: active toggle, disabled refresh, tooltip help, dark theme.
- **Accessibility**: selector has an explicit label; view buttons use `aria-pressed`; tooltip content is supplemental only.

### Overview Hero

- **Structure**: role copy, health ring, three headline metrics, priority strip.
- **Variants**: operations, sales, specialist queue, finance.
- **States**: health tone success/warning/danger; priority chips by severity.
- **Accessibility**: metric labels must match the role context, not generic placeholders.

### Role Analytics

- **Structure**: metric cards plus queue mix rows with count, detail, and progress bar.
- **Variants**: sales funnel, design review, print production, finishing, delivery, finance, management.
- **States**: empty, warning, danger, success, info.
- **Accessibility**: no color-only meaning; each signal includes text and numeric value.

### Chart Card

- **Structure**: chart header, legend/subtitle, SVG or bar content, empty state.
- **Variants**: revenue, pipeline funnel, machine capacity.
- **States**: empty data must be explicit; never substitute mock values.
- **Accessibility**: chart values must also be visible as text.

### Site Visitation Analytics

- **Structure**: privacy note, time-window control, summary metrics, daily traffic chart, and ranked breakdown panels for pages, sources, devices, and referrers.
- **States**: loading, empty window, error, refreshed, and restricted role access.
- **Accessibility**: chart values are available through an expandable daily-value list; ranked rows include text labels and counts, not color alone.
- **Privacy**: display only aggregate counts and hostname-level referrers; never display raw identifiers.

### Priority Row Actions

- **Structure**: job row, status pill, primary open action, shadcn dropdown menu for secondary routes.
- **Behavior**: menu items route to job detail, invoices, bottlenecks, or audit trail.
- **Accessibility**: trigger has a job-specific aria-label; menu labels include the job number.

### Webmail Workspace

- **Structure**: summary metrics row, status/configuration notice, mailbox list cards, and modal forms for account create/edit, password update, and deletion confirmation.
- **Variants**: manager view for admin and super admin, self-service view for a single staff mailbox.
- **States**: configured, configuration warning, empty mailbox list, password-saved, password-missing, destructive confirmation, busy submit actions, inline modal success/error notices, and live password-strength guidance with rule-by-rule confirmation.
- **Accessibility**: mailbox actions use explicit button labels with the target email, password forms require confirmation fields, warning notices state the exact setup or sync problem in text, and password guidance must not rely on color alone.

### Remote Attendance Workspace

- **Structure**: warm-emphasis management header, three compact attendance summary cards, a horizontally scrollable register table, and a focused add/edit dialog. The public clock-in route uses a single, centered credential card with the window clearly stated before the form.
- **States**: code pending, awaiting clock-in, clocked in, window closed, inactive worker, form busy, and inline public success/error confirmation.
- **Accessibility**: every input has a visible label; table status always includes text; edit/deactivate buttons use worker-specific labels; the public status response is announced through a `role="status"` region.
- **Responsive behavior**: summary cards stack below 700px; the operational table scrolls rather than truncating its columns; the form dialog becomes single-column on mobile.

### Invoice Builder

- **Structure**: customer/document section, charges section, delivery note section, line items, notes, and modal actions.
- **States**: new invoice, edit invoice, locked identity fields for customer and generated document numbers after creation, busy submit, draft save, and reset.
- **Accessibility**: locked document identity fields must remain readable in edit mode and be explained in text, not only by disabling controls.

## 6. Motion & Interaction

### Timing

| Type | Duration | Easing | Usage |
|------|----------|--------|-------|
| Micro | 120-160ms | ease-out | Button and card hover |
| Standard | 200-260ms | ease-in-out | Panel, menu, dropdown transitions |
| Emphasis | 360-480ms | cubic-bezier(0.16, 1, 0.3, 1) | Page/panel entry |

### Rules

- Animate `transform`, `opacity`, and safe color transitions only.
- Every clickable card/button needs hover, active, and focus-visible affordances.
- Respect `prefers-reduced-motion` for non-essential animation.
- Shared motion tokens from `transitions-dev` live in `App.css` as `--duration-*`, `--ease-*`, `--distance-*`, `--scale-*`, and `--blur-*`.

## 7. Depth & Surface

### Strategy

Mixed: borders define operational structure, soft shadows lift primary panels, tinted status backgrounds communicate severity.

| Level | Value | Usage |
|-------|-------|-------|
| Border/default | `1px solid var(--line)` | Panels, forms, cards |
| Border/soft | `1px solid var(--line-soft)` | Nested metrics and rows |
| Shadow/subtle | `0 4px 18px rgba(16, 24, 40, 0.03)` | Chart and quiet panels |
| Shadow/default | `0 12px 28px rgba(16, 24, 40, 0.06)` | Overview hero and key panels |
| Shadow/prominent | `0 26px 80px rgba(16, 24, 40, 0.32)` | Dialogs |

## 8. Accessibility Constraints & Accepted Debt

### Constraints

- Target WCAG 2.2 AA for contrast, keyboard reachability, focus visibility, and responsive reflow.
- Do not rely on color alone for status; pair status color with text and counts.
- Overview analytics must remain useful at 375px, 768px, and 1280px.
- Empty states must state what data is missing instead of showing fake numbers.

### Accepted Debt

| Item | Location | Why accepted | Owner / Exit |
|------|----------|--------------|--------------|
| Full screen-reader audit not completed | Whole app | This pass uses screenshots, keyboard/build checks, and visible DOM review; full AT testing needs a separate QA pass. | Run NVDA/VoiceOver regression before production sign-off. |
