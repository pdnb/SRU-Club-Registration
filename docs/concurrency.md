# Concurrency Design — Club Registration

Algorithms and contracts for safe registration under high load (~15,000 concurrent users). Implementation target: Laravel 13 + Redis + MySQL 8 InnoDB.

Related: [`domain-model.md`](domain-model.md), [`schema.sql`](schema.sql).

## Goals

1. Never oversell seats (`registered_count <= capacity`).
2. Never grant two active seat-rights to one student in one round.
3. Survive double-clicks and retries (idempotency).
4. Shed load before the registration write path (background virtual queue + rate limits).
5. Keep the request path short; push notifications and exports to queues.

## Layers

```
Client
  → Guest identity (StudentDirectory + name)
    → Optional background virtual queue (ticket + registration_intent)
      → Admit job → ProcessRegistrationIntentsJob
    → Rate limit + Idempotency
    → Redis user lock
    → MySQL transaction (row lock on club_quotas)
    → Outbox + WebSocket broadcast (after commit)
```

## Cache Keys (Redis)

| Key | Value | TTL / invalidation |
|-----|-------|-------------------|
| `clubs:round:{roundId}:list` | Serialized club cards | 5–15s or invalidate on admin mutate |
| `club:{id}:remaining` | Integer remaining | Update on register/cancel/promote; also WS |
| `student:{userId}:profile` | Eligibility snapshot | Invalidate on SIS sync |
| `round:{id}:status` | Round status | Invalidate on transition |
| `metrics:regs_per_min` | Counter window | Sliding 60s |
| `metrics:concurrent` | Approximate active sessions | Heartbeat / WS presence |

## Rate Limits

| Scope | Limit | Response |
|-------|-------|----------|
| Per user register / waitlist / cancel | 1 request / 10 seconds | `429` `RATE_LIMITED` |
| Per user (authenticated UI actions) | 100 requests / minute | `429` |
| Per IP (unauthenticated) | 60 requests / minute | `429` |
| Virtual queue ticket create | 1 active ticket / user / round | `409` `QUEUE_TICKET_EXISTS` |

## Idempotency

Required on mutating actions:

- Register for a club
- Join waitlist
- Cancel own registration

Rules:

1. Key is scoped to `user_id` + `Idempotency-Key` (UUID recommended); UI may generate and reuse across retries.
2. Store `action`, `request_hash` (hash of normalized payload), `response_code`, `response_body` (or equivalent outcome).
3. Same key + same hash → replay stored outcome.
4. Same key + different hash → `409` `IDEMPOTENCY_KEY_REUSE`.
5. Retention: ≥ 24 hours (purge job).

## Distributed Lock (Redis)

Before opening the DB transaction for register / cancel / waitlist join:

```
lock_key = register:user:{userId}
TTL = 5 seconds
acquire via SET NX EX (or Redlock if multi-Redis; single Redis primary is enough for MVP)
```

Purpose: serialize one student’s mutations so double-submit does not race the unique index into confusing errors. Club-level fairness still comes from `SELECT ... FOR UPDATE` on `club_quotas`.

If lock not acquired → `429` `LOCK_BUSY` (client may retry with backoff; idempotency key preserves outcome).

## Atomic Registration (canonical)

Pseudo-transaction (must run inside one DB transaction after Redis lock):

```
BEGIN;

-- 1. Preconditions (read)
ASSERT student eligible
ASSERT round status = open AND now within [opens_at, closes_at]
ASSERT club.is_open
ASSERT no active registration for (user_id, round_id)
ASSERT virtual queue admitted if round.virtual_queue_enabled

-- 2. Lock quota row
SELECT capacity, registered_count, version
  FROM club_quotas
 WHERE club_id = :clubId
 FOR UPDATE;

-- 3. Capacity check
IF registered_count >= capacity THEN
  ROLLBACK; -- or enter waitlist path in same request if client opted in
  return 409 CLUB_FULL;
END IF;

-- 4. Conditional increment (belt-and-suspenders with FOR UPDATE)
UPDATE club_quotas
   SET registered_count = registered_count + 1,
       version = version + 1
 WHERE club_id = :clubId
   AND registered_count < capacity;

IF row_count = 0 THEN
  ROLLBACK;
  return 409 CLUB_FULL;
END IF;

-- 5. Insert registration
INSERT INTO registrations (... status = 'confirmed', receipt_number = ..., confirmed_at = NOW());

-- 6. Persist idempotency record
INSERT INTO idempotency_keys (...);

COMMIT;

-- After commit (async / sync-safe):
BROADCAST SeatsUpdated on club.{id}.seats
ENQUEUE notification_outbox (registration_success)
INCR metrics:regs_per_min
DEL / SET club:{id}:remaining
```

**Oversell prevention:** both `FOR UPDATE` and conditional `UPDATE` are required. The `CHECK (registered_count <= capacity)` constraint is a final safety net.

## Waitlist Join

When club is full and `allow_waitlist = true` and the client opts into waitlist:

```
BEGIN;
ASSERT same preconditions as register, except capacity full
ASSERT no active registration for user/round
ASSERT no active waitlist for user/club

INSERT registrations status = 'waitlisted';
INSERT waitlist_entries
  position = (SELECT COALESCE(MAX(position),0)+1 FROM waitlist_entries
              WHERE club_id = :clubId AND status = 'active' FOR UPDATE);
-- Prefer locking a club waitlist sentinel or the club_quotas row to serialize position assignment

INSERT idempotency_keys (...);
COMMIT;
```

`registered_count` is **not** incremented for waitlisted rows.

## Cancel + Automatic Promotion

Client cancel (sync action returns quickly):

```
BEGIN;
Redis lock user
SELECT registration FOR UPDATE (user active confirmed)
ASSERT cancel allowed (round + club flags, status open)
UPDATE registration SET status = 'cancelled', cancelled_at = NOW()
UPDATE club_quotas
   SET registered_count = registered_count - 1,
       version = version + 1
 WHERE club_id = :clubId AND registered_count > 0
COMMIT;

ENQUEUE PromoteWaitlistJob(club_id)
BROADCAST SeatsUpdated
ENQUEUE notification (cancelled)
```

### PromoteWaitlistJob (queue worker)

```
BEGIN;
SELECT quota FOR UPDATE;
IF registered_count >= capacity THEN COMMIT; return; END IF;

SELECT * FROM waitlist_entries
 WHERE club_id = :clubId AND status = 'active'
 ORDER BY position ASC
 LIMIT 1
 FOR UPDATE;

IF none THEN COMMIT; return; END IF;

-- Ensure promotee has no other active registration in round
UPDATE club_quotas SET registered_count = registered_count + 1
 WHERE club_id = :clubId AND registered_count < capacity;

UPDATE waitlist_entries SET status = 'promoted', promoted_at = NOW();
UPDATE registrations SET status = 'confirmed', confirmed_at = NOW(), receipt_number = ...
  WHERE id = :registrationId;

-- Compact positions (optional deferred job)
COMMIT;

ENQUEUE notification_outbox (waitlist_promoted)
BROADCAST SeatsUpdated + user.{id} WaitlistPromoted
```

If promotee became ineligible or holds another seat → mark entry `expired`/`withdrawn` and try next.

## Pre-open window

Before `opens_at` (round `scheduled` / `waiting_room`):

- Registration mutations return `403` `ROUND_NOT_OPEN` until round is `open`.
- There is **no** student waiting-room page. Public surfaces (`/clubs`, `/wall`) may show round timing; guests cannot register yet.

## Virtual Queue

When `registration_rounds.virtual_queue_enabled = true` during surge:

1. Guest submit creates a `waiting` ticket **and** a `registration_intents` row (`pending`) for the chosen club — no waiting-room UI.
2. Admitting worker releases N tickets/minute (`virtual_queue_admit_rate`) → status `admitted`, set `expires_at` (e.g. +2 minutes).
3. `ProcessRegistrationIntentsJob` runs after admit and calls `RegistrationService` for admitted users with pending intents (falls back to waitlist if club full).
4. Registration mutations still require a valid admitted ticket when queue is enabled.
5. Expired admitted tickets must re-queue (new intent + ticket).

This protects MySQL and app workers from thundering herds without replacing seat locking.

## Real-time Seat Updates

After any successful change to `registered_count`:

1. Update Redis `club:{id}:remaining`.
2. Broadcast `SeatsUpdated` (see [`websocket-events.md`](websocket-events.md)).
3. Clients must not trust client-side decrement; treat WS as hint and reconcile by reloading club/quota state on conflict.

## Failure Modes

| Failure | Handling |
|---------|----------|
| Unique `(user_id, round, active_slot)` violation | Map to `409` `ALREADY_REGISTERED` |
| Redis lock timeout | `429` `LOCK_BUSY` |
| Deadlock | Retry once inside app; then `503` |
| Outbox send failure | Retry with backoff → `dead` |
| WS fan-out lag | Acceptable; remaining also on club page reload |

## Load-Test Checklist (pre-production)

See **[`load-test.md`](load-test.md)** for k6 commands and integrity verify.

1. Staging register spike ladder (start well below 15k; capacity ≪ demand) → **zero oversell** (`loadtest:verify`).
2. Idempotent double-submit storm per student code.
3. Measure p95 register latency and error budget (`CLUB_FULL` vs 5xx).
4. (Later) ~15k concurrent browse / club-detail / Wall TV connections.
5. (Later) Cancel + promote under contention; virtual queue admit + intent backlog.
