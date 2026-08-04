# Implementation Plan: Wall TV Realtime Dashboard

## Overview

Ship a public fullscreen `/wall` Livewire page that shows open clubs in `RegistrationRound::currentVisible()` with glanceable seat status (เหลือ N / เต็ม / เต็ม+รอคิว N), auto-rotates when the list is too long for one TV viewport, and refreshes via Livewire polling — no auth, no PII, no mutations.

Spec: `docs/specs/wall-tv-dashboard.md`  
Intent: `docs/intent/wall-tv-dashboard.md`

## Architecture Decisions

- **Read-only Livewire component** `App\Livewire\Display\WallDashboard` — no register/cancel actions
- **Round source:** `RegistrationRound::currentVisible()` (same idea as `ClubIndex`); filter `is_open = true`; order `sort_order`, `name`
- **Waitlist count:** `withCount` of `waitlistEntries` where `status = active` (aggregate only — never load user rows)
- **Refresh:** `wire:poll.8s` (within spec 5–10s); do **not** add a public Echo channel in v1
- **Layout:** new `components.layouts.wall` — no app header/nav; reuse existing CSS variables / seat-chip tokens at larger type
- **Overflow:** client-side page rotation (Alpine or Livewire page index) every ~10s when clubs exceed a fixed page size (e.g. 8–12 per page); looping; subtle page indicator OK
- **Empty state:** fullscreen copy when no visible round / no open clubs

## Dependency graph

```
Feature tests (public /wall contract)
        │
        ├── Route + WallDashboard shell + wall layout
        │         │
        │         ├── Club query + status labels (remaining / full / waitlist)
        │         │         │
        │         │         └── TV UI + poll + auto-rotate
        │         │
        │         └── docs/README status row (optional last)
```

## Task List

### Phase 1: Public shell

#### Task 1: Route + wall layout + empty shell

**Description:** Add public `GET /wall`, dedicated fullscreen layout (no nav), and a Livewire component that renders a placeholder when there is no visible round / no open clubs.

**Acceptance criteria:**
- [ ] Unauthenticated `GET /wall` returns 200
- [ ] Response uses wall layout (no “ชมรมของฉัน” / staff nav)
- [ ] Empty/no-round state shows a clear Thai placeholder

**Verification:**
- [ ] `php artisan test --filter=WallTv`
- [ ] Manual: open `/wall` in browser — fullscreen, no app chrome

**Dependencies:** None  
**Files likely touched:**
- `routes/web.php`
- `app/Livewire/Display/WallDashboard.php`
- `resources/views/livewire/display/wall-dashboard.blade.php`
- `resources/views/components/layouts/wall.blade.php`
- `tests/Feature/WallTvDashboardTest.php`

**Estimated scope:** M (3–5 files)

### Checkpoint: Shell
- [ ] Public route + empty state tests pass
- [ ] No auth required

### Phase 2: Seat status data

#### Task 2: Club list + status labels + PII guard

**Description:** Load open clubs for `currentVisible()` with quota + active waitlist counts; render name + `เหลือ {n}` / `เต็ม` / `เต็ม` + `รอคิว {n}` per spec table; omit `is_open = false` clubs; assert HTML has no student PII.

**Acceptance criteria:**
- [ ] Open club with remaining seats shows `เหลือ {n}`
- [ ] Full + `allow_waitlist` shows `เต็ม` and active waitlist count
- [ ] Full without waitlist shows `เต็ม` only
- [ ] Closed/`is_open = false` clubs omitted
- [ ] Rendered HTML contains no student name / student_code / phone / receipt

**Verification:**
- [ ] `php artisan test --filter=WallTv`
- [ ] Manual: seed data — statuses match `/clubs` seat math

**Dependencies:** Task 1  
**Files likely touched:**
- `app/Livewire/Display/WallDashboard.php`
- `resources/views/livewire/display/wall-dashboard.blade.php`
- `tests/Feature/WallTvDashboardTest.php`

**Estimated scope:** M

### Checkpoint: Data
- [ ] Status label cases covered by tests
- [ ] PII absence asserted

### Phase 3: TV presentation

#### Task 3: Large-type UI + poll + auto-rotate

**Description:** Style for distance readability (large type, high contrast, seat-chip-like status colors). Add `wire:poll.8s`. When club count exceeds page size, auto-rotate pages on a timer with optional subtle page indicator — no required scroll/click.

**Acceptance criteria:**
- [ ] Polling wired (`wire:poll` ~8s)
- [ ] Auto-rotate when clubs > page size; loops
- [ ] Single page when clubs fit; no interaction required
- [ ] Still no CTAs / registration controls

**Verification:**
- [ ] `php artisan test --filter=WallTv` (poll attribute / rotate page size if asserted)
- [ ] Manual: shrink page size or use 23 seeded clubs — pages advance without touch
- [ ] Manual: change seats elsewhere — wall updates within ~10s

**Dependencies:** Task 2  
**Files likely touched:**
- `resources/views/livewire/display/wall-dashboard.blade.php`
- `resources/views/components/layouts/wall.blade.php`
- `resources/css/app.css` (wall-only utilities if needed)
- `app/Livewire/Display/WallDashboard.php` (page size constant / helpers)
- `tests/Feature/WallTvDashboardTest.php`

**Estimated scope:** M

### Phase 4: Close-out

#### Task 4: Docs status + full suite

**Description:** Mark Wall TV in `docs/README.md` implementation status; run focused + full test suite; pint dirty files.

**Acceptance criteria:**
- [ ] README status reflects Wall TV dashboard
- [ ] `php artisan test --filter=WallTv` passes
- [ ] Full `php artisan test` passes
- [ ] `vendor/bin/pint --dirty` clean

**Verification:**
- [ ] Commands above
- [ ] Spec success criteria 1–6 checked against implementation

**Dependencies:** Task 3  
**Files likely touched:**
- `docs/README.md`

**Estimated scope:** S

### Checkpoint: Complete
- [ ] All spec success criteria met
- [ ] Ready for human review / TV smoke test

## Risks and Mitigations

| Risk | Impact | Mitigation |
|------|--------|------------|
| 23 clubs unreadable if forced on one screen | High | Fixed page size + auto-rotate (Task 3) |
| N+1 or loading waitlist users | Med | `withCount` only; never `with('waitlistEntries.user')` |
| Poll vs rotate timers fight | Low | Separate data poll (Livewire) from page timer (Alpine/`setInterval`) |
| Staff expect websocket push on wall | Low | Spec locks polling v1; public Echo = ask first |

## Open Questions

None — locked in spec assumptions (2026-08-03).
