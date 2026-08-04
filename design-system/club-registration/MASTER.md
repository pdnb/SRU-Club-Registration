# Design System Master File

> **LOGIC:** When building a specific page, first check `design-system/club-registration/pages/[page-name].md`.
> If that file exists, its rules **override** this Master file.
> If not, strictly follow the rules below.

---

**Project:** Club Registration  
**Generated:** 2026-08-03  
**Revised:** Mobile-first campus app (overrides auto-picked kids/sports palette)  
**Category:** University education · student registration  
**Stack target:** Laravel Livewire or Inertia + Tailwind (html-tailwind conventions)  
**Primary viewport:** 375px → enhance at `md` (768) / `lg` (1024) / `xl` (1440)

---

## Product intent

High-concurrency university club registration (~15k concurrent at open). Students browse clubs, enter a waiting room, then register or waitlist — mostly on phones. Staff/admin surfaces can be denser; **student surfaces stay single-column and thumb-first**.

**Core student journey (mobile):** Browse clubs → Club detail → Waiting room (if gated) → Register / Waitlist → My registration status

---

## Global Rules

### Color Palette

Campus blue brand with red reserved for danger/destructive only. Urgency states stay semantic (green / amber / red).

| Role | Hex | CSS Variable | Usage |
|------|-----|--------------|-------|
| Primary | `#1D4ED8` | `--color-primary` | Brand marks, links, key chrome |
| Primary muted | `#1E3A8A` | `--color-primary-muted` | Hover / pressed primary |
| Secondary | `#334155` | `--color-secondary` | Secondary text chrome, icons |
| CTA | `#1D4ED8` | `--color-cta` | Primary actions (Register, Join waitlist) |
| CTA pressed | `#1E3A8A` | `--color-cta-pressed` | Active/pressed buttons |
| Background | `#F8FAFC` | `--color-background` | App canvas |
| Surface | `#FFFFFF` | `--color-surface` | Sheets, panels, inputs |
| Text | `#0F172A` | `--color-text` | Body / titles (slate-900) |
| Text muted | `#475569` | `--color-text-muted` | Meta, helpers (slate-600 min) |
| Border | `#E2E8F0` | `--color-border` | Dividers, input borders |
| Success | `#15803D` | `--color-success` | Confirmed seat |
| Warning | `#C2410C` | `--color-warning` | Few seats / round closing |
| Danger | `#B91C1C` | `--color-danger` | Errors, full, cancel confirm |
| Focus ring | `#2563EB` | `--color-focus` | Keyboard focus (3px / 40% alpha) |

**Do not** use purple-indigo gradients, cream+#terracotta serif kits, or teal as the brand.

### Typography

**Full stack = Anuphan only** (Cadson Demak). One family for headings, body, UI chrome, buttons, chips, and countdown — Thai + Latin + Vietnamese. No secondary display font. Avoid Inter / system-only stacks as the designed face.

- **Family:** Anuphan (variable `wght` 100–700)
- **Mood:** Geometric, calm UI workhorse for Thai campus products
- **Google Fonts:** [Anuphan](https://fonts.google.com/specimen/Anuphan)

**CSS Import (full variable range):**
```css
@import url('https://fonts.googleapis.com/css2?family=Anuphan:wght@100..700&display=swap');
```

**Global apply:**
```css
html {
  font-family: 'Anuphan', ui-sans-serif, system-ui, sans-serif;
}
```

**Tailwind:**
```js
fontFamily: {
  sans: ['Anuphan', 'ui-sans-serif', 'system-ui', 'sans-serif'],
}
```

| Role | Size (mobile → md+) | Weight | Notes |
|------|---------------------|--------|-------|
| Page title (h1) | `1.5rem` → `1.875rem` | 600 | One per page · Anuphan |
| Section (h2) | `1.25rem` → `1.5rem` | 600 | Anuphan |
| Subsection (h3) | `1.125rem` | 500 | Anuphan |
| Body | `1rem` (16px min) | 400 | Never &lt;16px on inputs (iOS zoom) |
| Meta / helper | `0.875rem` | 400 | Muted color only if ≥4.5:1 |
| Seat / countdown | `1.25rem`–`2rem` tabular | 600 | `font-variant-numeric: tabular-nums` |
| Thin / light (rare) | — | 100–300 | Optional for large decorative numerals only |

### Spacing Variables

8px base. Mobile-first padding: `px-4` → `md:px-6` → `lg:px-8`.

| Token | Value | Usage |
|-------|-------|-------|
| `--space-xs` | `4px` / `0.25rem` | Icon inset |
| `--space-sm` | `8px` / `0.5rem` | Min gap between touch targets |
| `--space-md` | `16px` / `1rem` | Standard padding |
| `--space-lg` | `24px` / `1.5rem` | Section gaps |
| `--space-xl` | `32px` / `2rem` | Large blocks |
| `--space-2xl` | `48px` / `3rem` | Page top under sticky chrome |
| `--touch-min` | `44px` | Min tap height/width |

### Radius & Shadow

Keep flat. Shadows only for sticky bars and bottom sheets.

| Token | Value | Usage |
|-------|-------|-------|
| `--radius-sm` | `6px` | Inputs, chips |
| `--radius-md` | `8px` | Buttons |
| `--radius-lg` | `12px` | Bottom sheets / dialogs |
| `--shadow-sticky` | `0 -1px 0 rgba(15,23,42,0.06), 0 -4px 12px rgba(15,23,42,0.06)` | Sticky CTA bar |
| `--shadow-sheet` | `0 -8px 24px rgba(15,23,42,0.12)` | Bottom sheet |

Default: **no card shadows**. Prefer hairline `border` + surface color.

---

## Mobile-first layout

1. **Default = phone.** Write base styles for ~375px; add `md:` / `lg:` only when the layout truly needs more columns.
2. **Single column** for all student flows. Multi-column only at `lg+` for staff tables.
3. **Thumb zone:** Primary CTA lives in a sticky bottom bar on mobile (`safe-area-inset-bottom`). Do not bury Register behind scroll-only content.
4. **Touch:** `min-h-[44px] min-w-[44px]`, `gap-2`+ between adjacent controls, `touch-action: manipulation`.
5. **Content max width:** Student pages `max-w-lg` centered; lists can go `max-w-2xl`. Staff dashboards `max-w-7xl`.
6. **Sticky chrome:** Account for header height + bottom CTA when padding content (`pb-24` typical).
7. **Overscroll:** `overscroll-behavior: contain` on waiting-room and register confirm sheets to reduce accidental refresh.
8. **Breakpoint checks:** 375 · 768 · 1024 · 1440 — no horizontal scroll.

```html
<!-- Pattern: sticky primary action (mobile) -->
<main class="px-4 pb-28 pt-4 md:px-6">…</main>
<div class="fixed inset-x-0 bottom-0 border-t border-slate-200 bg-white p-4 pb-[max(1rem,env(safe-area-inset-bottom))] shadow-[var(--shadow-sticky)] md:static md:border-0 md:bg-transparent md:p-0 md:shadow-none">
  <button class="btn-primary w-full md:w-auto">Register</button>
</div>
```

---

## Component Specs

### Buttons

```css
.btn-primary {
  background: var(--color-cta);
  color: #fff;
  min-height: 44px;
  padding: 12px 20px;
  border-radius: var(--radius-md);
  font-weight: 600;
  font-size: 1rem;
  cursor: pointer;
  transition: background-color 200ms ease, opacity 200ms ease;
  touch-action: manipulation;
}
.btn-primary:hover { background: var(--color-cta-pressed); }
.btn-primary:active { background: var(--color-cta-pressed); }
.btn-primary:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.btn-primary:focus-visible {
  outline: none;
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--color-focus) 40%, transparent);
}

.btn-secondary {
  background: var(--color-surface);
  color: var(--color-text);
  border: 1px solid var(--color-border);
  min-height: 44px;
  padding: 12px 20px;
  border-radius: var(--radius-md);
  font-weight: 500;
  cursor: pointer;
  transition: background-color 200ms ease, border-color 200ms ease;
}
.btn-secondary:hover { background: #F1F5F9; }

.btn-danger {
  background: var(--color-danger);
  color: #fff;
  min-height: 44px;
  /* same padding/radius as primary */
}
```

One primary CTA per viewport. Secondary actions are text or outline, never competing solid colors.

### List rows (not cards)

Club discovery is a **list**, not a card grid on mobile.

```css
.list-row {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 56px;
  padding: 12px 0;
  border-bottom: 1px solid var(--color-border);
  cursor: pointer;
  transition: background-color 150ms ease;
}
.list-row:active { background: #F1F5F9; }
```

Use a bordered surface block only when the block is the interaction container (e.g. confirm sheet). If removing border/shadow/radius doesn’t hurt understanding, don’t use a card.

### Inputs

```css
.input {
  width: 100%;
  min-height: 44px;
  padding: 12px 16px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  font-size: 16px; /* prevent iOS zoom */
  background: var(--color-surface);
  color: var(--color-text);
  transition: border-color 200ms ease, box-shadow 200ms ease;
}
.input:focus {
  border-color: var(--color-cta);
  outline: none;
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--color-focus) 35%, transparent);
}
.label {
  display: block;
  margin-bottom: 6px;
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--color-text);
}
```

Always associate `<label>` — never placeholder-only.

### Seat / status chips

Color is **not** the only signal — pair with text.

| State | Chip | Text |
|-------|------|------|
| Open seats | Teal tint bg | “12 seats left” |
| Few seats (≤10% or ≤5) | Warning tint | “Few seats left” |
| Full + waitlist | Neutral + warning text | “Full · waitlist open” |
| Full · no waitlist | Danger tint | “Full” |
| Confirmed | Success tint | “Registered” |
| Waitlisted | Warning tint | “Waitlisted · #N” |
| Round closed | Muted | “Closed” |

### Bottom sheet / confirm

Used for register confirm, cancel, and error recovery with a clear next step.

```css
.sheet-overlay { background: rgba(15, 23, 42, 0.45); }
.sheet {
  background: var(--color-surface);
  border-radius: var(--radius-lg) var(--radius-lg) 0 0;
  padding: 24px 16px max(24px, env(safe-area-inset-bottom));
  box-shadow: var(--shadow-sheet);
  max-height: 90dvh;
  overflow: auto;
}
```

On `md+`, the same content may become a centered dialog (`max-w-md`).

### Skeletons & live updates

- Club list / seat counts: pulse skeletons while loading; never a blank white screen.
- Live seat updates (WebSocket): update the number in place; announce meaningful changes with `aria-live="polite"` (e.g. became full).
- Mutations &gt;300ms: disable CTA + show inline pending label (“Registering…”) — keep layout stable (no spinner-only freeze).

---

## Style Guidelines

**Style:** Minimal & Direct (app chrome) — functional Swiss clarity, not storytelling marketing.

**Keywords:** Single column, high contrast, calm under load, thumb CTAs, essential chrome only

**Motion (2–3 intentional uses, respect `prefers-reduced-motion`):**
1. Sticky CTA bar slides up once on first paint of registerable club detail
2. Seat count digit crossfade / tick on WS update
3. Bottom sheet enter/exit (200–250ms ease)

No parallax, no character animations, no scroll-jacking.

### Page pattern (student)

**Pattern:** Minimal single column + sticky action

1. Compact top bar (round name / back)
2. Primary content (list or detail)
3. Status strip (seats / countdown) when relevant
4. Sticky primary CTA
5. Footer legal / help link only if required

---

## Domain ↔ UI mapping

Map domain errors to recoverable UI (see `docs/README.md`):

| Code | UI treatment |
|------|----------------|
| `CLUB_FULL` | Danger/warning banner + Waitlist CTA if available |
| `ALREADY_REGISTERED` | Status panel linking to My registration |
| `ROUND_NOT_OPEN` | Disabled CTA + opens_at countdown |
| `NOT_ELIGIBLE` | Blocking message, no register control |
| `QUEUE_REQUIRED` | Redirect / gate to waiting room |
| `RATE_LIMITED` / `LOCK_BUSY` | Inline retry with backoff copy |
| `CANCEL_NOT_ALLOWED` | Hide/disable cancel; explain policy |

Public club detail is viewable without login; Register still requires auth — show login CTA in the sticky bar when anonymous.

---

## Anti-Patterns (Do NOT Use)

- ❌ Desktop-first CSS (`max-md:` as the main strategy)
- ❌ Touch targets &lt; 44px or packed `gap-0` / `gap-1` controls
- ❌ Card grids for club discovery on mobile
- ❌ Multiple competing solid CTAs in one viewport
- ❌ Placeholder-only inputs; color-only status
- ❌ Purple/indigo “AI SaaS” gradients; cream + terracotta + display serif kits; broadsheet dense columns
- ❌ Kids fonts (Comic Neue, Baloo) or sports-championship red brand
- ❌ Emojis as icons — use Lucide/Heroicons SVG
- ❌ Layout-shifting hover scales; missing `cursor-pointer` on clickable rows
- ❌ Low-contrast muted text (`slate-400` body)
- ❌ Accidental pull-to-refresh on waiting room / confirm
- ❌ Blank loading / silent failures (no `role="alert"` on errors)

---

## Pre-Delivery Checklist

- [ ] Base styles work at 375px without horizontal scroll
- [ ] Primary action reachable in thumb zone (sticky bottom on mobile)
- [ ] All tap targets ≥ 44×44px; ≥8px gaps
- [ ] Inputs ≥16px; visible labels; focus rings visible
- [ ] Seat/status not color-only
- [ ] Loading, empty, and error states with recovery
- [ ] `prefers-reduced-motion` respected
- [ ] No emoji icons; Lucide/Heroicons only
- [ ] `cursor-pointer` on interactive rows/buttons
- [ ] Safe-area padding on sticky bottom bars
- [ ] Checked at 375 · 768 · 1024 · 1440
