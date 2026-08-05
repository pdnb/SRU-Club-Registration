# ERD — Club Registration

Logical ERD and index strategy for MySQL 8. DDL: [`schema.sql`](schema.sql).

## Entity Relationship Diagram

```mermaid
erDiagram
  AcademicYear ||--o{ RegistrationRound : has
  RegistrationRound ||--o{ Club : offers
  RegistrationRound ||--o{ Registration : scopes
  RegistrationRound ||--o{ VirtualQueueTicket : admits
  RegistrationRound ||--o{ RegistrationIntent : defers

  Club ||--|| ClubQuota : capacity
  Club ||--o{ ClubMedia : media
  Club ||--o{ ClubSchedule : schedule
  Club ||--o{ Registration : receives
  Club ||--o{ WaitlistEntry : queues
  Club ||--o{ RegistrationIntent : targets

  User ||--o| StudentProfile : is
  User ||--o{ Registration : places
  User ||--o{ WaitlistEntry : queues
  User ||--o{ RegistrationIntent : requests
  User ||--o{ IdempotencyKey : owns
  User ||--o{ VirtualQueueTicket : holds
  User ||--o{ AuditLog : acts
  User ||--o{ ActivityLog : generates
  User ||--o{ NotificationOutbox : receives
  User ||--o{ ExportJob : requests

  Registration ||--o| WaitlistEntry : may_link

  Role ||--o{ RolePermission : grants
  Permission ||--o{ RolePermission : granted_by
  User ||--o{ RoleUser : assigned
  Role ||--o{ RoleUser : assigned_to
  Club ||--o{ ClubUser : staffed_by
  User ||--o{ ClubUser : staffs
```

## Index Strategy

### Hot path (registration open)

| Table | Index | Why |
|-------|-------|-----|
| `club_quotas` | PK `club_id` | `SELECT ... FOR UPDATE` by club |
| `registrations` | `UNIQUE (user_id, registration_round_id, active_slot)` | One active seat right per round |
| `registrations` | `(club_id, status)` | Member lists / counts |
| `registrations` | `UNIQUE (receipt_number)` | Proof download |
| `waitlist_entries` | `(club_id, status, position)` | FIFO promote |
| `waitlist_entries` | `UNIQUE (club_id, user_id, active_slot)` | One active waitlist row |
| `idempotency_keys` | `UNIQUE (user_id, `key`)` | Replay |
| `virtual_queue_tickets` | `(user_id, round_id, status)` | Admission check |
| `registration_intents` | `(user_id, registration_round_id, status)` | Background fulfill after admit |
| `registration_intents` | `(registration_round_id, status)` | Admit worker scan |
| `users` | `(student_code)` | Guest status lookup |
| `clubs` | `(registration_round_id, name)` | Browse / sort |

### Admin / reporting

| Table | Index | Why |
|-------|-------|-----|
| `registrations` | `(registration_round_id, status, confirmed_at)` | Stats / export |
| `audit_logs` | `(created_at)`, `(actor_id, created_at)` | Audit browse |
| `notification_outbox` | `(status, available_at)` | Worker poll |
| `export_jobs` | `(user_id, created_at)` | Job status |

### Partial uniqueness (MySQL 8 pattern)

MySQL lacks partial unique indexes. Use a generated column `active_slot`:

- `active_slot = 1` when status is active (`confirmed`/`waitlisted` or waitlist `active`)
- `active_slot = NULL` when cancelled/withdrawn/expired

`UNIQUE (user_id, registration_round_id, active_slot)` allows many cancelled rows (`NULL`s do not collide in MySQL unique indexes) while enforcing a single active row.

## Cardinality Notes

- One `ClubQuota` per `Club` (1:1).
- `Registration` always belongs to the same `registration_round_id` as its `Club`.
- `WaitlistEntry.registration_id` points at the waitlisted (or later confirmed) registration row.
- `ClubUser` assigns club officers to clubs for scoped RBAC.
- `RegistrationIntent` holds deferred guest register/waitlist until virtual-queue admit.

## Storage Notes

- Prefer `BIGINT UNSIGNED` PKs or ULIDs stored as `CHAR(26)`; this DDL uses `BIGINT UNSIGNED AUTO_INCREMENT` for simplicity.
- JSON columns: `eligibility_rules`, audit `properties`, outbox `payload`.
- Soft deletes only where product needs history reuse (`clubs.deleted_at`); registrations use status, not soft delete.
