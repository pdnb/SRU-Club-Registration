# Domain Model — Club Registration

Source of truth for entities, state machines, and hard invariants.
Maps to [`schema.sql`](schema.sql).

## Objective

High-concurrency student club registration for one university, targeting **15,000 concurrent users** at open. One student may hold **one active registration per registration round** (confirmed or waitlisted).

## Actors

| Actor | Description |
|-------|-------------|
| Student | Guest identity via student code (StudentDirectory) + name; no password login. May browse and register without a staff session. |
| Club Officer | Club staff; university SSO (local password emergency/dev); limited admin on assigned clubs (including QR print) |
| Staff | Student affairs operators; SSO; manage rounds, clubs, reports; may print QR for any club |
| Admin | Full RBAC and system configuration; SSO; assigns roles at `/staff/users` |
| Anonymous visitor | Same guest path as student for public browse + register / status lookup |

## Core Entities

### User

Identity for students (guest upsert) and authenticated staff/officers.

| Field | Notes |
|-------|-------|
| `id` | ULID / bigint PK |
| `email` | Unique when present |
| `student_code` | Unique; directory key for students; local-login key for staff/officers when enabled |
| `phone` | Optional legacy field; no longer collected or required for guest lookup / cancel |
| `auth_provider` | `sso` \| `student_code` \| `local` |
| `external_subject` | IdP subject when `auth_provider = sso` |
| `name` | Display name (from guest form for students; from IdP for SSO) |
| `password` | Nullable; staff/officer emergency local accounts only — guest students have none |

A user may have zero or one `StudentProfile`. Staff/admin users typically have none.

### StudentProfile

Eligibility and academic attributes.

| Field | Notes |
|-------|-------|
| `user_id` | 1:1 with User |
| `status` | `eligible` \| `ineligible` \| `graduated` \| `suspended` |
| `faculty_code`, `major_code`, `study_year` | Filters / eligibility rules |
| `synced_at` | Last student-status sync from SIS |

**Rule:** Only `status = eligible` may create a registration or join a waitlist.

### AcademicYear

| Field | Notes |
|-------|-------|
| `code` | e.g. `2568` |
| `name` | Display label |
| `is_active` | At most one active year recommended |

### RegistrationRound

A registration window under an academic year.

| Field | Notes |
|-------|-------|
| `academic_year_id` | FK |
| `name` | e.g. "รอบที่ 1" |
| `opens_at`, `closes_at` | Inclusive window |
| `status` | See state machine below |
| `allow_cancel` | Global cancel policy for the round |
| `waiting_room_opens_at` | When round may enter `waiting_room` status (backend); no student waiting-room page |

### Club

Offered within a single round.

| Field | Notes |
|-------|-------|
| `registration_round_id` | FK |
| `slug`, `name` | Discovery |
| `eligibility_rules` | Detail page / eligibility checks |
| `is_open` | Staff toggle; both round open + club open required to register |
| `allow_cancel` | Overrides round policy when false |
| `allow_waitlist` | If false, full club returns `CLUB_FULL` without waitlist option |

Related: `ClubMedia`, `ClubSchedule`, `ClubQuota`.

### Club QR print & public deep link

Booth / poster flow: staff or club officer prints one sheet per club; students scan and land on that club’s detail page.

| Concern | Rule |
|---------|------|
| QR payload | Absolute club detail URL (same origin Livewire), e.g. `https://clubs.example.ac.th/clubs/{slug}` |
| Print sheet (v1) | One club per page: large QR, club `name`, optional logo (first `club_media` image by `sort_order`, else omit) |
| Who prints | `staff` / `admin` (any club); `club_officer` only for clubs in `club_user` — permission `clubs.print_qr` |
| Delivery | Server-rendered print view / browser print (`@media print`) |
| Public deep link | Club detail reachable without staff login; guest register / waitlist via identity form (code + name) subject to eligibility + round/club open rules |
| Public visibility | Soft-deleted clubs hidden. Rounds in `draft` or `cancelled` not shown to anonymous visitors |

**Out of scope (v1):** attendance / check-in QR, custom QR payloads, print-all-clubs-in-round, server PDF/PNG batch export.

### ClubQuota

Capacity counter updated atomically on register/cancel/promote.

| Field | Notes |
|-------|-------|
| `club_id` | 1:1 |
| `capacity` | Max confirmed seats |
| `registered_count` | Denormalized confirmed count |
| `version` | Optimistic concurrency token (optional second line of defense) |

`remaining = capacity - registered_count` (never negative).

### Registration

A student's attempt/result for a club in a round.

| Field | Notes |
|-------|-------|
| `user_id`, `club_id`, `registration_round_id` | FKs |
| `status` | `confirmed` \| `waitlisted` \| `cancelled` |
| `confirmed_at`, `cancelled_at` | Timestamps |
| `receipt_number` | Unique public proof id when confirmed |
| `idempotency_key` | Optional denormalized ref |

### WaitlistEntry

Ordered queue for a full club.

| Field | Notes |
|-------|-------|
| `club_id`, `user_id`, `registration_id` | Links |
| `position` | Dense rank starting at 1 for active entries |
| `status` | `active` \| `promoted` \| `withdrawn` \| `expired` |
| `promoted_at`, `notified_at` | Promotion lifecycle |

### RegistrationIntent

Deferred registration when virtual queue is enabled (background admit → auto-register).

| Field | Notes |
|-------|-------|
| `user_id`, `club_id`, `registration_round_id` | FKs |
| `status` | `pending` \| `processing` \| `fulfilled` \| `cancelled` \| `failed` |
| `desired_action` | `register` \| `waitlist` |
| `idempotency_key` | UUID carried into `RegistrationService` after admit |
| `failure_reason` | Set when `failed` |

Created with a `VirtualQueueTicket` on guest submit; `ProcessRegistrationIntentsJob` fulfills after admit. No student waiting-room UI.

### Supporting Entities

| Entity | Purpose |
|--------|---------|
| `IdempotencyKey` | Deduplicate mutating register / waitlist / cancel actions |
| `VirtualQueueTicket` | Admission control before registration mutations |
| `Role` / `Permission` / pivots | RBAC |
| `AuditLog` | Security-sensitive mutations |
| `ActivityLog` | Product/user activity |
| `SystemLog` | Operational / infra events (optional table or external sink) |
| `NotificationOutbox` | Async email / LINE / push |
| `ExportJob` | Async report generation |

## State Machines

### RegistrationRound.status

```
draft → scheduled → waiting_room → open → closed
                ↘        ↓
                 →  cancelled (admin abort)
```

| State | Behavior |
|-------|----------|
| `draft` | Editable; not visible to students |
| `scheduled` | Visible; registration blocked |
| `waiting_room` | Pre-open backend state; Virtual Queue may admit tickets; registration still blocked until `opens_at`. No student waiting-room page |
| `open` | Registration allowed (subject to club `is_open`) |
| `closed` | No new registrations; cancel may be disabled |
| `cancelled` | Round voided |

Transitions to `waiting_room` / `open` / `closed` are time-driven (`waiting_room_opens_at`, `opens_at`, `closes_at`) and/or admin force.

### Registration.status

```
(none) → confirmed
(none) → waitlisted → confirmed   (promotion)
confirmed → cancelled
waitlisted → cancelled            (withdraw)
```

Terminal for capacity: `cancelled` does not occupy a seat. `waitlisted` does not increment `registered_count`.

### WaitlistEntry.status

```
active → promoted
active → withdrawn
active → expired
```

Promotion creates/updates linked `Registration` to `confirmed` and increments quota in the same transaction as documented in [`concurrency.md`](concurrency.md).

### StudentProfile.status

```
eligible ⇄ ineligible
eligible → graduated | suspended
```

Non-`eligible` blocks new register/waitlist; existing confirmed seats are policy-dependent (default: keep until admin action).

### VirtualQueueTicket.status

```
waiting → admitted → expired
waiting → expired
```

Only `admitted` (and not expired) tickets may call registration mutations during surge.

### NotificationOutbox.status

```
pending → processing → sent
processing → failed → pending   (retry)
failed → dead
```

## Hard Invariants

1. **One seat right per round:** A user may have at most one registration with `status IN ('confirmed','waitlisted')` per `registration_round_id`.
2. **One club per active registration:** Unique `(user_id, club_id)` for non-cancelled rows (or enforce via round uniqueness + business rule).
3. **No oversell:** `club_quotas.registered_count <= capacity` always; increments only via conditional `UPDATE ... WHERE registered_count < capacity`.
4. **Eligible only:** Register / waitlist requires `student_profiles.status = 'eligible'`.
5. **Window + toggle:** Register requires round `status = open`, `now ∈ [opens_at, closes_at]`, and `clubs.is_open = true`.
6. **Idempotency:** Register / waitlist / cancel with the same `Idempotency-Key` + user returns the original outcome.
7. **Cancel policy:** Student cancel allowed only if round `allow_cancel` and club `allow_cancel` and round still `open`. Staff cancel (`registrations.cancel`) overrides policy, sets `cancel_reason = staff_override`, frees the seat / promotes waitlist, and does **not** enqueue a student notification.
8. **Waitlist opt-in:** Joining waitlist requires `clubs.allow_waitlist = true` and club at capacity (or race that lost the seat).
9. **Guest register is public form, not staff auth:** Anonymous visitors may open club detail and submit register/waitlist/cancel with student code + name (directory + eligibility + round/club rules). Staff console remains SSO/RBAC-gated.
10. **QR is a deep link only:** Printed QR encodes the club detail URL; it does not encode check-in tokens or registration credentials.

## Derived / Cached Views (not tables)

| Key | Source | TTL guidance |
|-----|--------|--------------|
| Club list cards | clubs + quotas + round | short TTL or invalidate on mutate |
| `remaining` seats | `capacity - registered_count` | Redis; push via WebSocket to Echo clients; Wall/guest poll |
| Guest identity snapshot | session `guest_identity` (code + name) | request/session only |

## Cross-references

- ERD: [`erd.md`](erd.md)
- DDL: [`schema.sql`](schema.sql)
- Concurrency algorithms: [`concurrency.md`](concurrency.md)
- RBAC: [`rbac.md`](rbac.md)
- Real-time events: [`websocket-events.md`](websocket-events.md)
