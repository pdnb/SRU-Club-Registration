# Implementation Plan: Student Directory Resilience

## Overview

Add layered, non-silent resilience around `StudentDirectory` / `StudentIdentityService` so open-day SIS outages do not hard-stop all new guest registrations. Deliver as vertical slices: cache+circuit → stale DB → **JSON fallback UI + decorator** → resync + ops docs.

## Architecture Decisions

- **Decorator for cache + circuit** wrapping the bound `HttpStudentDirectory` (Fake/LoadTest remain direct). Keeps HTTP client thin and testable.
- **Stale lives in `StudentIdentityService`**, not in the directory contract — directory stays “what SIS knows”; identity decides “may we create a user.”
- **Layer 4 is JSON fallback** (upload + `system_settings` switch), not env degraded any-code. HTTP first; JSON only on `STUDENT_DIRECTORY_UNAVAILABLE`.
- **Positive cache only by default**; optional short negative 404 TTL.
- **Reuse Redis** via Laravel Cache for record cache and circuit counters/state.

## Dependency graph

```
Config (.env.example + services.php)
    │
    ├── CachingStudentDirectory (cache + circuit) + AppServiceProvider bind
    │       │
    │       └── Tests: cache hit / circuit open
    │
    ├── StudentIdentityService stale path
    │       │
    │       └── Tests: stale ok / stale reject
    │
    ├── system_settings + JsonStudentDirectory + FallbackJson decorator
    │       │
    │       ├── Staff StudentDirectorySettings UI (system.manage)
    │       └── Guest banner when fallback enabled
    │
    ├── ResyncStudentProfilesJob (+ optional artisan command)
    │
    └── Deploy docs / runbook + README error code
```

## Task List

### Phase 1: Foundation (cache + circuit)

- [ ] Task 1: Config keys + `.env.example`
- [ ] Task 2: `CachingStudentDirectory` decorator + provider wiring for `http` driver
- [ ] Task 3: Feature tests for cache hit and circuit breaker

### Checkpoint: Foundation

- [ ] Http happy path still green
- [ ] Cache/circuit tests pass
- [ ] Fake/loadtest drivers unaffected

### Phase 2: Stale local fallback

- [ ] Task 4: Stale-from-DB path in `StudentIdentityService` when directory UNAVAILABLE
- [ ] Task 5: Tests for stale success and rejection edges

### Checkpoint: Stale

- [ ] Unknown code still UNAVAILABLE when JSON fallback off
- [ ] Guest registration regression still passes

### Phase 3: JSON fallback + UX

- [ ] Task 6: `system_settings` + `JsonStudentDirectory` + `FallbackJsonStudentDirectory` binding
- [ ] Task 7: Staff upload + toggle UI (`system.manage`) + guest banner
- [ ] Task 8: Tests for JSON fallback on/off/miss/auth

### Checkpoint: JSON fallback

- [ ] Banner only when switch on
- [ ] No silent success without switch + file

### Phase 4: Resync + docs

- [ ] Task 9: `ResyncStudentProfilesJob` (and thin artisan command if useful)
- [ ] Task 10: Ops docs (deploy-checklist, deploy-hestia, docs/README error codes) + pint

### Checkpoint: Complete

- [ ] All success criteria in spec met
- [ ] `php artisan test` green
- [ ] Human review before production open-day drill

## Risks and Mitigations

| Risk | Impact | Mitigation |
|------|--------|------------|
| Stale eligible allows graduated students briefly | Med | Bound by `STALE_DAYS`; resync when SIS up |
| JSON list stale / incomplete | Med | Ops-owned upload; banner; miss = NOT_FOUND; re-upload anytime |
| Circuit too aggressive | Med | Tunable failures/seconds; half-open via TTL expiry |
| Cache stampede on expiry under load | Low–Med | Accept v1; optional lock later |
| Migration for `directory_source` contested | Low | Ask first; can use null `synced_at` + log only in v1 |

## Open Questions

- Persist `directory_source` column? → **Prefer yes**; confirm before profile migration
