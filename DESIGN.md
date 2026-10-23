# Dutrun Prints Design System

## 1. Atmosphere & Identity

Dutrun uses a practical print-shop commerce interface: high-contrast black and white, warm orange action color, clear product imagery, and compact cards that help customers choose and order quickly. The signature is product-first clarity: real samples and dimensions carry the trust, while orange marks the active or ordering path.

## 2. Color

### Palette

| Role | Token | Light | Dark | Usage |
|------|-------|-------|------|-------|
| Surface/primary | --surface-primary | #FFFFFF | #201E1E | Page sections |
| Surface/secondary | --surface-secondary | #FAFAFA | #111827 | Image wells and muted bands |
| Surface/elevated | --surface-elevated | #FFFFFF | #1F2937 | Cards, panels, calculator surfaces |
| Text/primary | --text-primary | #111827 | #FFFFFF | Headlines, card titles |
| Text/secondary | --text-secondary | #6B7280 | #D1D5DB | Hints and dimensions |
| Text/tertiary | --text-tertiary | #9CA3AF | #9CA3AF | Captions and helper text |
| Border/default | --border-default | #E5E7EB | #374151 | Cards and inputs |
| Border/subtle | --border-subtle | #F0F0F0 | #565656 | Section dividers |
| Accent/primary | --accent-primary | #FF4C00 | #FF4C00 | CTA buttons and active states |
| Accent/hover | --accent-hover | #E04300 | #E04300 | CTA hover states |
| Status/info | --status-info | #2563EB | #60A5FA | Links and informational states |

### Rules

- Orange is reserved for conversion and selected states.
- Product imagery should stay full color and untinted.
- Neutral surfaces do the heavy lifting; avoid adding new decorative colors without extending this file.

## 3. Typography

### Scale

| Level | Size | Weight | Line Height | Tracking | Usage |
|-------|------|--------|-------------|----------|-------|
| Display | 68px | 900 | 72px | -0.03em | Desktop hero |
| H1 mobile | 40px | 900 | 48px | -0.03em | Mobile hero |
| H2 | 36px | 800-900 | 1.1 | 0 | Product sections |
| H3 | 18px-24px | 759-800 | 1.2-1.3 | 0 | Card titles |
| Body | 16px | 400 | 24px | 0 | Standard text |
| Body/sm | 13px-14px | 600 | 1.4 | 0 | Card metadata |

### Font Stack

- Primary: "Red Hat Display", system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif.
- Mono: none used.
- Serif: none used.

### Rules

- Product-card copy must remain readable at mobile widths.
- Keep headings tight and strong, but do not let card headings wrap awkwardly.

## 4. Spacing & Layout

### Base Unit

All spacing derives from a base of 4px.

| Token | Value | Usage |
|-------|-------|-------|
| --space-2 | 8px | Tight inner gaps |
| --space-3 | 12px | Small card padding and mobile gaps |
| --space-4 | 16px | Standard inner padding |
| --space-5 | 20px | Card image-to-title rhythm |
| --space-6 | 24px | Grid gaps and comfortable card padding |
| --space-10 | 40px | Section header spacing |
| --space-20 | 80px | Desktop section padding |
| --space-30 | 120px | Desktop page gutters |

### Grid

- Max content width: full section width with 120px desktop side gutters.
- Product grids: 5 columns only when the section can keep readable card widths, auto-fit on narrower desktop/tablet, horizontal scroll on mobile.
- Breakpoints: 980px for section gutters, 768px for mobile carousel behavior.

### Rules

- Fixed-format image cards use aspect-ratio to prevent layout shifts.
- Mobile product cards scroll horizontally when content would become cramped.

## 5. Components

### Hand Fan Shape Card

- **Structure**: interactive card button, image well, title, dimensions line.
- **Variants**: default, active.
- **Spacing**: 24px card padding, 20px image-to-title rhythm, 12px title-to-meta rhythm.
- **States**: default neutral border, hover lift with subtle shadow, active orange border and faint orange wash, focus visible orange outline.
- **Accessibility**: use a button element with `aria-pressed`; images include descriptive alt text.
- **Motion**: hover uses transform and shadow only.

### Section Header

- **Structure**: h2 plus optional link/help text.
- **Variants**: split desktop, stacked mobile.
- **Spacing**: 40px desktop bottom margin, 20px mobile bottom margin.
- **States**: links use orange default and darker hover.
- **Accessibility**: h2 preserves document outline.
- **Motion**: none.

## 6. Motion & Interaction

### Timing

| Type | Duration | Easing | Usage |
|------|----------|--------|-------|
| Micro | 150ms | ease-out | Focus and active state response |
| Standard | 250-300ms | cubic-bezier(0.4, 0, 0.2, 1) | Card hover lift |

### Rules

- Animate only transform, opacity, filter, or box-shadow.
- Keep scroll-to-calculator behavior after shape selection.
- Respect existing AOS section reveals.

## 7. Depth & Surface

### Strategy

Mixed: light borders plus subtle shadows for commerce cards.

| Level | Value | Usage |
|-------|-------|-------|
| Subtle | 0 4px 12px rgba(17, 24, 39, 0.05) | Product cards at rest |
| Default | 0 14px 28px rgba(17, 24, 39, 0.08) | Product cards on hover |
| Active | 0 10px 24px rgba(255, 76, 0, 0.14) | Selected product card |

## 8. Accessibility Constraints & Accepted Debt

### Constraints

- WCAG target: 2.2 AA, with visible focus on every interactive card and control.
- Product-card text must not overflow its card on mobile or desktop.
- Images need meaningful alt text when they communicate the selectable product.

### Accepted Debt

| Item | Location | Why accepted | Owner / Exit |
|------|----------|--------------|--------------|
| Inline legacy styles | hand-fans.html | Existing static page already mixes inline styles with external CSS; this edit uses a scoped override to avoid changing generated CSS bundles. | Consolidate into authored CSS in the next broader cleanup. |
