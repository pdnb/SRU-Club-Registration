# WebSocket Events — Club Registration

Real-time contracts for Laravel Reverb / Soketi / Pusher-compatible servers.
Channel authorization uses Sanctum session (same-domain) via Laravel broadcasting auth endpoint `POST /broadcasting/auth`.

Related: [`concurrency.md`](concurrency.md).

## Connection

| Item | Value |
|------|-------|
| Protocol | Pusher protocol (Reverb default) |
| Auth | Private / presence channels require logged-in Sanctum session |
| Client libs | `laravel-echo` + `pusher-js` |

Presence channels may be used for approximate concurrent-user metrics on admin dashboards.

## Channels

| Channel | Type | Who may subscribe | Purpose |
|---------|------|-------------------|---------|
| `private-club.{clubId}.seats` | private | Any authenticated user with `clubs.view` | Live remaining seats |
| `private-user.{userId}` | private | Only that user | Personal registration/waitlist events |
| `private-admin.metrics` | private | `metrics.view` | Staff live counters |
| `presence-round.{roundId}` | presence | Authenticated students in waiting room / open round | Concurrent presence sample |

Channel name prefix `private-` / `presence-` follows Echo conventions; server defines `club.{id}.seats` etc.

## Events

### `SeatsUpdated`

**Channel:** `private-club.{clubId}.seats`  
**Emitted after:** successful register, cancel, or waitlist promotion (post-commit)

```json
{
  "club_id": 42,
  "capacity": 50,
  "registered_count": 39,
  "remaining": 11,
  "version": 128,
  "updated_at": "2026-08-10T09:00:02+07:00"
}
```

| Field | Notes |
|-------|-------|
| `version` | Mirrors `club_quotas.version`; clients ignore stale events if `version` ≤ last seen |
| `remaining` | `capacity - registered_count` |

Clients treat this as a hint; reconcile by reloading club/quota state on anomaly.

### `RegistrationConfirmed`

**Channel:** `private-user.{userId}`  
**Emitted after:** direct register success or waitlist promotion

```json
{
  "registration_id": 9001,
  "club_id": 42,
  "club_name": "Robotics Club",
  "status": "confirmed",
  "receipt_number": "R2568-0009001",
  "confirmed_at": "2026-08-10T09:00:01+07:00",
  "source": "register"
}
```

`source`: `register` | `waitlist_promotion`

### `WaitlistPromoted`

**Channel:** `private-user.{userId}`  
**Emitted after:** waitlist promotion job succeeds (in addition to `RegistrationConfirmed`)

```json
{
  "waitlist_id": 501,
  "registration_id": 9002,
  "club_id": 42,
  "club_name": "Robotics Club",
  "previous_position": 1,
  "promoted_at": "2026-08-10T10:15:00+07:00"
}
```

UI should toast and refresh dashboard; email/LINE also sent via outbox.

### `WaitlistPositionUpdated`

**Channel:** `private-user.{userId}`  
**Emitted when:** positions compacted after someone ahead withdraws (optional; may be polled instead)

```json
{
  "waitlist_id": 501,
  "club_id": 42,
  "position": 6,
  "updated_at": "2026-08-10T10:16:00+07:00"
}
```

### `RegistrationCancelled`

**Channel:** `private-user.{userId}`

```json
{
  "registration_id": 9001,
  "club_id": 42,
  "cancelled_at": "2026-08-10T11:00:00+07:00"
}
```

### `RoundStatusChanged`

**Channel:** `private-club.{clubId}.seats` and/or a round-level private channel `private-round.{roundId}`

```json
{
  "registration_round_id": 3,
  "status": "open",
  "opens_at": "2026-08-10T09:00:00+07:00",
  "server_now": "2026-08-10T09:00:00+07:00"
}
```

Waiting room clients may listen to auto-redirect when `status` becomes `open`.

### `QueueTicketUpdated`

**Channel:** `private-user.{userId}`  
**Emitted when:** virtual queue admits or expires a ticket

```json
{
  "ticket_id": 88,
  "ticket_code": "01JABCDEFGHJKMNPQRSTVWXYZ",
  "status": "admitted",
  "position": 120,
  "ahead_count": 0,
  "expires_at": "2026-08-10T09:02:00+07:00"
}
```

### `AdminMetricsSample`

**Channel:** `private-admin.metrics`  
**Emitted:** every 1–5 seconds from metrics sampler

```json
{
  "concurrent_users": 12450,
  "registrations_per_minute": 820,
  "error_rate": 0.012,
  "total_registrations": 5032,
  "sampled_at": "2026-08-10T09:01:05+07:00"
}
```

## Authorization Rules (broadcasting)

| Channel pattern | Gate |
|-----------------|------|
| `club.{id}.seats` | `auth:sanctum` + `clubs.view` |
| `user.{id}` | `auth:sanctum` && `user.id === id` |
| `admin.metrics` | `metrics.view` |
| `round.{id}` (presence) | `auth:sanctum` + round is `waiting_room` or `open` |

## Client Guidance

1. Subscribe to `club.{id}.seats` on club detail pages.
2. Subscribe to `user.{id}` on student dashboard.
3. On `SeatsUpdated`, update remaining label; do not enable Register solely from WS — gate on server action / form errors.
4. Waiting room: poll waiting-room page/action as backup; use `RoundStatusChanged` for snappy redirect.
5. During virtual queue, listen for `QueueTicketUpdated` instead of aggressive polling (poll every 5–10s as fallback).

## Non-goals

- Guaranteed delivery: clients must tolerate missed events.
- Exact global concurrent count: presence is approximate.
- Replacing mutations: all writes remain server-side Livewire/Inertia actions with idempotency.
