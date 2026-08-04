# Page override: Staff login

> Overrides `MASTER.md` for `/login` (staff & club officers only).

## Purpose

Let authorized staff/officers sign in via university SSO (OIDC). Local password is emergency/dev only. Students must leave this page for guest registration — never imply students need an account.

## Design read

Staff auth · trust-first campus chrome · Minimal & Direct · brand + single primary CTA · no student nav clutter.

## Layout

**Mobile (default):**
1. Brand wordmark (hero-level product name)
2. One headline: staff sign-in
3. One short helper line (staff-only)
4. Primary CTA: เข้าสู่ระบบด้วย SSO มหาวิทยาลัย
5. Optional local password form when `AUTH_LOCAL_LOGIN_ENABLED` (secondary path)
6. Text link: students browse/register without login

**`≥900px`:** Split composition — brand rail (primary muted gradient) left with product name + one supporting sentence; form column right. One composition, not a dashboard.

## Rules

- Dedicated auth layout (no student sticky header / “ชมรมของฉัน” chrome)
- Use existing tokens only (`--color-primary*`, Anuphan, flat borders)
- SSO is the primary interaction; local form is secondary when enabled
- Errors: `role="alert"` near the field or SSO flash; keep submit enabled until request starts
- Loading: disable local CTA + inline “กำลังเข้าสู่ระบบ…”
- Touch targets ≥44px; inputs 16px; visible focus rings
- Motion (respect `prefers-reduced-motion`): form enter fade (~200ms); optional soft brand wash; no parallax

## Anti-patterns

- Purple/gold “AI SaaS” kits or Inter override
- Student waiting-room / seat chrome on this page
- Multiple equal solid CTAs (SSO must read as primary)
- Placeholder-only fields
