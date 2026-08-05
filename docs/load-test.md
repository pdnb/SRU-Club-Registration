# Load Test — Register Spike (Staging)

Runnable k6 load tests for the guest register / waitlist spike on club pages. Target environment: **staging Hestia** (not production).

Related: [`concurrency.md`](concurrency.md), [`deploy-checklist.md`](deploy-checklist.md), [`deploy-hestia.md`](deploy-hestia.md).

## What this covers (round 1)

| In scope | Out of scope |
|----------|----------------|
| Spike `register` / `waitlist` via Livewire `ClubShow` | Wall TV polling |
| HTTP thresholds (5xx / p95) | Reverb / WebSocket fan-out |
| Integrity: no oversell, no double seat-right | Staff / SSO |
| Idempotent double-submit storm | Cancel + promote under contention |
| Staged VUs (200 → 500 → 1000 → 2000) | Full ~15k concurrent |

## Prerequisites

1. **k6** on the machine that *fires* the load (laptop or separate runner — not required on the app server).  
   https://grafana.com/docs/k6/latest/set-up/install-k6/
2. Staging app with Redis + Horizon as in [`deploy-hestia.md`](deploy-hestia.md).
3. On staging `.env` (never production):

```env
STUDENT_DIRECTORY_DRIVER=loadtest
APP_ENV=staging
```

`loadtest` accepts student codes `LT######` (e.g. `LT000001`). The driver **throws** if `APP_ENV=production`.

## Seed staging data

```bash
# Optional overrides
# LOADTEST_STUDENTS=2000 LOADTEST_CAPACITY=50

php artisan db:seed --class=LoadTestSeeder
```

Creates:

- Round **Load Test Round** (status `open`)
- Club **`/clubs/load-test-club`** with small capacity (default 50) and waitlist on
- [`loadtest/students.csv`](../loadtest/students.csv) (gitignored; regenerate via seeder)

Copy example if you only need a smoke CSV:

```bash
cp loadtest/students.csv.example loadtest/students.csv
```

## Run k6

From the machine with network access to staging:

```bash
# Smoke
k6 run -e BASE_URL=https://staging.example.ac.th -e VUS=20 loadtest/k6/register_spike.js

# Staged ladder — stop when 5xx rise or verify fails
k6 run -e BASE_URL=https://staging.example.ac.th -e VUS=200 loadtest/k6/register_spike.js
k6 run -e BASE_URL=https://staging.example.ac.th -e VUS=500 loadtest/k6/register_spike.js
k6 run -e BASE_URL=https://staging.example.ac.th -e VUS=1000 loadtest/k6/register_spike.js
k6 run -e BASE_URL=https://staging.example.ac.th -e VUS=2000 loadtest/k6/register_spike.js

# Idempotent double-submit (few VUs, many confirms each)
k6 run -e BASE_URL=https://staging.example.ac.th -e VUS=20 -e STORMS=8 loadtest/k6/idempotent_storm.js
```

Re-seed (or reset quota) between ladder steps if you need a clean capacity window:

```bash
php artisan db:seed --class=LoadTestSeeder
```

### Environment variables

| Var | Default | Meaning |
|-----|---------|---------|
| `BASE_URL` | `http://localhost` | Staging origin (no trailing slash) |
| `CLUB_SLUG` | `load-test-club` | Target club |
| `VUS` | `200` / `20` | Virtual users (one student each) |
| `P95_MS` | `2000` | p95 threshold for confirm (ms) |
| `STUDENTS_CSV` | `../students.csv` | Path relative to the k6 script |
| `STORMS` | `8` | Confirms per VU (`idempotent_storm` only) |

## Pass / fail

### k6 thresholds (`register_spike`)

- `http_req_failed{name:lw_confirm}` **&lt; 1%** (network / non-2xx on confirm)
- `confirm_duration` p95 **&lt; 2000ms** (override with `P95_MS`)
- `server_error` **count == 0**

Expected domain outcomes are **not** failures: `REGISTERED`, `WAITLISTED`, `CLUB_FULL`, `RATE_LIMITED`, `LOCK_BUSY`. Custom counters record the mix.

### Integrity (required)

```bash
php artisan loadtest:verify --club=load-test-club
```

Checks:

1. `registered_count <= capacity`
2. `registered_count` equals confirmed registration rows
3. No user has &gt;1 active (`confirmed` / `waitlisted`) registration in the round

**HTTP green + verify fail = fail the gate.**

### After-run checklist

- [ ] `loadtest:verify` passed
- [ ] Horizon depth not climbing unbounded
- [ ] MySQL / Redis within budget (see deploy checklist observability)
- [ ] Record VU level reached and error mix (`CLUB_FULL` vs 5xx)

## Scripts

| File | Role |
|------|------|
| [`loadtest/k6/register_spike.js`](../loadtest/k6/register_spike.js) | One VU → one student → register; on `CLUB_FULL` → waitlist |
| [`loadtest/k6/idempotent_storm.js`](../loadtest/k6/idempotent_storm.js) | Same idempotency key, repeated confirms |
| [`loadtest/k6/lib/livewire.js`](../loadtest/k6/lib/livewire.js) | CSRF + `wire:snapshot` + `/livewire/update` |

Flow matches production UI: `GET /clubs/{slug}` → Livewire `openConfirm` → `confirm` via `GuestRegistrationService`.

## Safety

- Do **not** set `STUDENT_DIRECTORY_DRIVER=loadtest` in production.
- Do **not** point `BASE_URL` at the public open-day host.
- Prefer a dedicated staging DB; seeder deletes registrations for `load-test-club` only.

## Next rounds (not this package)

1. Browse + Wall TV connection volume  
2. Cancel + waitlist promote under contention  
3. Virtual queue admit + intent backlog  
4. Scale VUs toward ~15k when hardware allows  
