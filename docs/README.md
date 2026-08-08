# Club Registration — Design Artifacts

Schema and domain contract for a high-concurrency university club registration system (target ~15,000 concurrent users at open).

**This folder is the domain contract.** The Laravel Livewire application at the repo root implements these invariants. App setup: root [`README.md`](../README.md).

## System architecture

![สถาปัตยกรรมระบบ Club Registration](assets/system-architecture-infographic.png)

Layers: Clients (guest / staff / Wall TV) → Auth (OIDC SSO, Student Directory, Sanctum) → App (Livewire + `RegistrationService` + virtual queue) → Infra (Redis, Horizon, Reverb) → Data (MySQL 8).

## Implementation status

| Area | Status |
|------|--------|
| Migrations from schema + seeders (RBAC, demo users) | Done |
| Guest student register / waitlist / cancel (no password) | Done |
| StudentDirectory (Fake + Http) + registration intents | Done |
| Student Directory resilience (cache / circuit / stale / JSON fallback) | Specced + JSON fallback implemented — see intent + spec + `tasks/` |
| Background virtual queue → auto-register after admit | Done |
| Staff rounds/clubs/quotas/years | Done |
| Officer roster, members, waitlist, Excel export, officer assign | Done |
| Metrics + audit log + students eligibility view | Done |
| Reverb seat/user events + Echo client | Done |
| Public Wall TV seat dashboard (`/wall`, Livewire poll) | Done |
| Staff OIDC SSO + pending page + `/staff/users` | Done |
| Horizon package (use with Redis in production) | Done |
| Load-test / production Redis ops | See [load-test.md](load-test.md) + [deploy-checklist.md](deploy-checklist.md) |

## Locked decisions

| Topic | Choice |
|-------|--------|
| Deliverable | Database schema + concurrency/RBAC/realtime docs (no public REST/OpenAPI) |
| UI | Same-domain Livewire (server actions / form posts) |
| Student auth | Guest: student code via StudentDirectory + name (no password login) |
| Staff auth | OIDC SSO primary for staff / officers / admin; local password emergency/dev |
| Target stack | Laravel 13, MySQL 8, Redis, Horizon, Reverb |
| Seat rule | 1 active registration (`confirmed` or `waitlisted`) per student per round |
| Club QR print | Per-club print sheet; `clubs.print_qr` |
| Public club detail | Viewable without login; guest mutations via identity form |
| Virtual queue UX | Background only — no student waiting-room page; intents auto-register after admit |
| Wall TV | Public `/wall`; glanceable seats; refresh via Livewire poll (not private Echo) |

## Artifact map

| File | Purpose |
|------|---------|
| [assets/system-architecture-infographic.png](assets/system-architecture-infographic.png) | System architecture infographic (clients → auth → app → infra → data) |
| [assets/club-registration-infographic.png](assets/club-registration-infographic.png) | Guest registration steps infographic (QR → form → confirm → status) |
| [intent/guest-club-registration.md](intent/guest-club-registration.md) | Confirmed product intent (guest registration) |
| [specs/guest-club-registration.md](specs/guest-club-registration.md) | Feature spec |
| [intent/student-directory-resilience.md](intent/student-directory-resilience.md) | Confirmed product intent (SIS outage resilience) |
| [intent/student-directory-json-fallback.md](intent/student-directory-json-fallback.md) | Confirmed intent: admin JSON upload + fallback switch |
| [specs/student-directory-resilience.md](specs/student-directory-resilience.md) | Cache, circuit, stale DB, ops-gated JSON fallback |
| [intent/staff-sso-login.md](intent/staff-sso-login.md) | Confirmed product intent (staff SSO) |
| [specs/staff-sso-login.md](specs/staff-sso-login.md) | Staff OIDC SSO feature spec |
| [intent/wall-tv-dashboard.md](intent/wall-tv-dashboard.md) | Confirmed product intent (Wall TV dashboard) |
| [specs/wall-tv-dashboard.md](specs/wall-tv-dashboard.md) | Wall TV public seat dashboard spec |
| [domain-model.md](domain-model.md) | Entities, state machines, hard invariants |
| [erd.md](erd.md) | Mermaid ERD + index strategy |
| [schema.sql](schema.sql) | MySQL 8 design DDL |
| [concurrency.md](concurrency.md) | Atomic register, locks, waitlist, virtual queue, rate limits |
| [rbac.md](rbac.md) | Roles, permissions, UI action enforcement map |
| [websocket-events.md](websocket-events.md) | Channels and event payloads |
| [deploy-checklist.md](deploy-checklist.md) | Pre-production deploy, smoke, load-test, rollback |
| [load-test.md](load-test.md) | k6 register spike scripts, thresholds, integrity verify |
| [deploy-hestia.md](deploy-hestia.md) | HestiaCP-specific deploy guide |
| [../design-system/club-registration/MASTER.md](../design-system/club-registration/MASTER.md) | Mobile-first UI design system |

## How to read

1. Start with **domain-model** for business rules.
2. Use **schema.sql** + **erd** for persistence.
3. Use **concurrency** before changing any write path.
4. Authorize Livewire actions with **rbac** (staff); guest mutations use StudentDirectory + identity form, not student login.
5. Wire live seat counts with **websocket-events** (authenticated Echo); Wall TV uses polling — see wall spec.
6. Feature intent → spec before changing guest registration, staff SSO, Wall TV, or Student Directory resilience.

## Domain error codes (common)

| Code | Typical HTTP (form/action) | Meaning |
|------|----------------------------|---------|
| `CLUB_FULL` | 409 | No seats; waitlist may be available |
| `ALREADY_REGISTERED` | 409 | Active seat right already exists this round |
| `ROUND_NOT_OPEN` | 403 | Outside registration window / wrong status |
| `NOT_ELIGIBLE` | 403 | Student profile not eligible |
| `STUDENT_NOT_FOUND` | 404 | StudentDirectory miss |
| `STUDENT_DIRECTORY_UNAVAILABLE` | 503 | SIS down and cache/stale/JSON fallback exhausted |
| `IDEMPOTENCY_KEY_REUSE` | 409 | Same key, different body hash |
| `QUEUE_REQUIRED` / `QUEUE_TICKET_INVALID` | 403 | Virtual queue gate |
| `CANCEL_NOT_ALLOWED` | 403 | Policy or window blocks cancel |
| `RATE_LIMITED` / `LOCK_BUSY` | 429 | Throttle or Redis lock |

## Ops remaining (pre-production)

Follow **[deploy-checklist.md](deploy-checklist.md)** end-to-end. Highlights:

1. Point `.env` at MySQL + Redis; configure `OIDC_*`, `STUDENT_DIRECTORY_*`, `AUTH_LOCAL_LOGIN_ENABLED=false`.
2. Run Horizon + Reverb + scheduler.
3. Load-test register spike on staging ([load-test.md](load-test.md)) with capacity ≪ demand; run `loadtest:verify`.
4. Verify no oversell, idempotent double-submit, cancel+promote under contention; SSO + role assign smoke.

## CSRF note

Livewire same-origin form posts use the session CSRF token. For any non-Livewire SPA-style fetches, obtain the cookie first:

```
GET /sanctum/csrf-cookie
```

Then send session cookie + `X-XSRF-TOKEN` on mutating requests.
