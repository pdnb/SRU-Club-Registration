# Spec: Wall TV Realtime Dashboard

## Objective

Add a **public, no-auth** fullscreen page for a large wall TV. Students walking past should answer in ~3 seconds: which clubs still have seats, which are full, and (when full + waitlist open) how many are waiting.

Primary user: students on registration day.  
Success: fewer “ชมรมนี้เต็มยัง?” questions to staff; students decide from the screen alone.

## Tech Stack

- Laravel 13 + Livewire 4 (existing)
- MySQL 8 — read `clubs` + `club_quotas` + active `waitlist_entries`
- Livewire polling for refresh (public; no private Echo channels)
- Existing seat-chip semantics / CSS variables from `resources/css/app.css`
- PHPUnit feature tests

## Commands

```
Build assets: npm run build
Dev:          composer run dev   # or php artisan serve + npm run dev
Test:         php artisan test
Test focused: php artisan test --filter=WallTv
Lint:         vendor/bin/pint --dirty
```

## Project Structure

```
app/Livewire/Display/WallDashboard.php
resources/views/livewire/display/wall-dashboard.blade.php
resources/views/components/layouts/wall.blade.php   # fullscreen, no app nav
routes/web.php                                      # GET /wall (public)
tests/Feature/WallTvDashboardTest.php
docs/intent/wall-tv-dashboard.md
docs/specs/wall-tv-dashboard.md
```

## Code Style

Follow existing Livewire + Thai UI patterns. Mutations stay out of this page (read-only). Prefer model helpers already used on public club pages (`remainingSeats()`, round visibility).

```php
$round = RegistrationRound::currentVisible();
$clubs = $round?->clubs()
    ->where('is_open', true)
    ->with(['quota', 'waitlistEntries' => fn ($q) => $q->where('status', 'active')])
    ->orderBy('sort_order')
    ->get() ?? collect();
```

## Testing Strategy

- Feature tests for public route (200, no auth), empty/no-visible-round state, open vs full+waitlist labels
- Assert response has **no** student PII fields (name, student_code, phone, receipt)
- Assert closed/`is_open = false` clubs are omitted; draft/cancelled rounds yield empty/placeholder UI
- No browser e2e required for v1; manual TV check is enough for typography scale

## Boundaries

- Always: read-only page; public route; no PII in HTML; reuse `currentVisible()` + quota math; keep staff Echo private channels unchanged
- Ask first: public websocket/broadcast channel; password/PIN on the wall URL; changing seat-chip thresholds (≤5 = few)
- Never: register/cancel from this page; Auth::login; expose waitlist names/positions per person; commit secrets

## Behavior

### Round & club set

- Clubs from `RegistrationRound::currentVisible()` (same visibility idea as `/clubs`)
- Include only `is_open = true`
- Order by `sort_order` (then name if needed)
- If no visible round / no clubs: fullscreen placeholder (e.g. “ยังไม่มีรอบสมัครที่แสดงได้”) — still no chrome/nav

### Per-club row/card (aggregate only)

| Condition | Display |
|-----------|---------|
| `remainingSeats() > 0` | Club name + `เหลือ {n}` (reuse open/few chip thresholds if useful at large type) |
| `remainingSeats() === 0` and `allow_waitlist` | Club name + `เต็ม` + active waitlist count (e.g. `รอคิว {n}`) |
| `remainingSeats() === 0` and not `allow_waitlist` | Club name + `เต็ม` |

Do **not** show: student names, codes, phones, receipts, recent registration feed, confirmed/capacity fraction unless needed for glance (default: remaining / full+waitlist only).

### Layout & interaction

- Dedicated `layouts/wall` — no sticky app header, no nav links, no CTAs
- Designed for large TV: large type, high contrast, no hover-only affordances
- **No user interaction required** — no click, no scroll expected of viewers
- If clubs do not fit one glanceable viewport (~seed scale 23): **auto-rotate pages** on a timer (e.g. every 8–12s), looping; page indicator optional and subtle
- Polling interval: **5–10 seconds** full refresh of seat/waitlist aggregates (start at 8s unless tests/UX prefer otherwise)

### URL & access

- Public `GET /wall` (name e.g. `wall.show`) — no auth middleware
- Anyone with the URL can open it (accepted for wall deployment)

## Success Criteria

1. Unauthenticated `GET /wall` returns 200 and renders seat status for open clubs in the current visible round
2. Open clubs show remaining seats; full + waitlist shows full + active waitlist count; full without waitlist shows full only
3. No student PII appears in the rendered HTML
4. Page is usable on a large display without touch (auto-rotate when needed; no required scroll/click)
5. Data refreshes via polling within ~10s of a seat/waitlist change (manual or feature-level assert of poll wiring)
6. `php artisan test --filter=WallTv` (and full suite) passes

## Open Questions

None for v1 — assumptions below are locked unless product revisits them.

### Locked assumptions (2026-08-03)

1. Round = `currentVisible()`; no on-screen round picker  
2. Updates = Livewire polling (not public Echo)  
3. Overflow = auto-rotate pages, not shrink-to-unreadable or manual scroll  
4. Fields = name + remaining / full (+ waitlist count when applicable)  
5. Layout = dedicated fullscreen wall layout  
6. URL = public `/wall`  
7. Hide `is_open = false`; no draft/cancelled round clubs  
8. No PII, no signup, no staff tools, no activity feed  

**Status: implemented.**
