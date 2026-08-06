# Deploy Checklist — Club Registration

Pre-production and release checklist for the Laravel Livewire club registration system (target ~15k concurrent at open).

Related: [`concurrency.md`](concurrency.md), [`README.md`](README.md), root [`README.md`](../README.md).

---

## 0. Before you start

- [ ] Release owner named; on-call for first hour after deploy
- [ ] Rollback plan written (previous release tag / deploy artifact known)
- [ ] Maintenance window communicated (if round open or public traffic expected)
- [ ] Staging environment mirrors production stack (MySQL 8 + Redis + Horizon + Reverb)

---

## 1. Code quality

- [ ] `php artisan test` passes
- [ ] `npm run build` succeeds
- [ ] `vendor/bin/pint --test` clean (or team equivalent)
- [ ] PR reviewed and merged to release branch
- [ ] No debug leftovers (`APP_DEBUG`, `dd()`, `dump()`, temporary routes)
- [ ] Migrations reviewed: forward-only safe; no destructive drops without backup plan

---

## 2. Environment & secrets

Production `.env` must **not** use local defaults.

| Key | Production expectation |
|-----|------------------------|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | set, unique, backed up |
| `APP_URL` | public HTTPS URL |
| `DB_CONNECTION` | `mysql` |
| `CACHE_STORE` | `redis` |
| `QUEUE_CONNECTION` | `redis` |
| `SESSION_DRIVER` | `redis` |
| `BROADCAST_CONNECTION` | `reverb` |
| `LOG_LEVEL` | `info` or `warning` (not `debug`) |
| `STUDENT_DIRECTORY_DRIVER` | `http` (never `fake` in prod) |
| `STUDENT_DIRECTORY_BASE_URL` | real SIS API |
| `STUDENT_DIRECTORY_TOKEN` | set |
| `AUTH_LOCAL_LOGIN_ENABLED` | `false` |
| `OIDC_CLIENT_ID` / `OIDC_CLIENT_SECRET` | set |
| `OIDC_AUTHORIZE_URL` / `OIDC_TOKEN_URL` / `OIDC_USERINFO_URL` | production IdP |
| `OIDC_REDIRECT_URI` | `${APP_URL}/auth/sso/callback` (must match IdP) |
| `OIDC_EMAIL_DOMAIN` | university domain (e.g. `sru.ac.th`) |
| `REVERB_*` / `VITE_REVERB_*` | production host, TLS scheme, strong secrets |

JSON fallback (open-day backup list) is **not** an env driver. Configure via staff UI `/staff/system/student-directory` (`system.manage`): upload JSON, then enable the switch.

- [ ] All keys above verified on the server
- [ ] No secrets in git / CI logs
- [ ] `.env` permissions restricted (e.g. `640`, owner deploy user)
- [ ] Redis password set if Redis is network-reachable
- [ ] DB user least-privilege (no DROP if not required)

---

## 3. Infrastructure

### MySQL 8

- [ ] InnoDB, utf8mb4
- [ ] Connection limits sized for PHP-FPM + workers under open spike
- [ ] Backup / point-in-time recovery tested
- [ ] Disk headroom for registrations + audit logs

### Redis

- [ ] Dedicated instance (or clear key-prefix isolation)
- [ ] Used for cache, queue, session, and registration locks
- [ ] Persistence / eviction policy understood (do not evict lock/session keys unexpectedly)
- [ ] Memory sized for queue depth + session + lock keys at peak

### App server / PHP

- [ ] PHP ≥ 8.3, extensions: `redis`, `pcntl`, `posix` (Horizon), `pdo_mysql`
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] `npm ci && npm run build` (assets in `public/build`)
- [ ] Web server document root = `public/`
- [ ] HTTPS + HSTS; cookies `Secure` / `SameSite` appropriate
- [ ] Horizon UI (`/horizon`) restricted to admins only

### Long-running processes (Supervisor / systemd)

Must run continuously in production:

| Process | Command | Purpose |
|---------|---------|---------|
| Web | php-fpm / Octane (if used) | HTTP |
| Horizon | `php artisan horizon` | Queues (promote waitlist, intents, jobs) |
| Reverb | `php artisan reverb:start` | WebSocket seat updates |
| Scheduler | `* * * * * php artisan schedule:run` | `AdmitVirtualQueueTicketsJob` every minute |

- [ ] All four process types supervised with auto-restart
- [ ] Horizon / Reverb restart on deploy (`horizon:terminate`, then supervisor brings up new workers)
- [ ] Log rotation configured for app + Horizon + Reverb

---

## 4. Deploy steps (order)

```bash
# 1. Maintenance (optional but recommended during migrate)
php artisan down

# 2. Code + deps
git pull   # or rsync / artifact
composer install --no-dev --optimize-autoloader
npm ci && npm run build

# 3. Config / routes / views
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache   # if used

# 4. Restart workers
php artisan horizon:terminate
# supervisor/systemd restarts horizon + reverb
# reload php-fpm

php artisan up
```

- [ ] Deploy executed in the order above
- [ ] `php artisan about` shows expected env / drivers
- [ ] `php artisan horizon:status` = running
- [ ] Reverb listening on configured host/port (proxy / TLS if needed)
- [ ] Scheduler tick observed (`AdmitVirtualQueueTicketsJob` within ~1 min when queue enabled)

---

## 5. Data & domain readiness

- [ ] Academic year + registration round seeded / created
- [ ] Clubs, quotas, capacities correct for the open
- [ ] Round `opens_at` / `closes_at` and status verified
- [ ] Virtual queue: `virtual_queue_enabled` + `virtual_queue_admit_rate` set intentionally
- [ ] Staff / officer / admin can sign in via SSO; at least one admin can open `/staff/users`
- [ ] `AUTH_LOCAL_LOGIN_ENABLED=false` (or emergency accounts rotated if temporarily true)
- [ ] StudentDirectory `http` driver returns real students (smoke one known code)
- [ ] RBAC: pending SSO users stay on `/auth/pending`; officers scoped to their clubs

---

## 6. Smoke tests (immediately after deploy)

### Public / guest

- [ ] `GET /clubs` loads
- [ ] Club detail `GET /clubs/{slug}` loads without login
- [ ] Guest register with valid student code + name
- [ ] Duplicate register → `ALREADY_REGISTERED` (no double seat)
- [ ] Waitlist when full (if applicable)
- [ ] Cancel own registration (if window allows)
- [ ] Wall TV `GET /wall` shows seats (Livewire poll refresh)
- [ ] QR print sheet loads for authorized role

### Staff

- [ ] SSO login → console (or pending if no role)
- [ ] Admin assigns role at `/staff/users`; user can then open `/staff`
- [ ] Local password path disabled or emergency-only
- [ ] Dashboard / rounds / years
- [ ] Club members + waitlist + CSV/Excel export
- [ ] Officer assign
- [ ] Audit log entries for mutations
- [ ] `/horizon` reachable only for authorized users
- [ ] `/staff/system/student-directory` reachable for `system.manage` (upload + toggle smoke)

### Concurrency invariants (staging or controlled prod)

- [ ] No oversell: `registered_count <= capacity` after contended register
- [ ] Idempotent double-submit does not create two seats
- [ ] Cancel + waitlist promote under load
- [ ] With virtual queue on: admit job runs; intents process after admit

---

## 6b. Open-day Student Directory JSON fallback

Use when SIS is unstable. **Never** set `STUDENT_DIRECTORY_DRIVER=fake` in production.

1. Before open (or as soon as SIS flaps): prepare a JSON array of students (`student_code`, `eligible`, `name`, …).
2. Admin opens `/staff/system/student-directory`, uploads the file, confirms record count.
3. Click **เปิด JSON fallback**. Guest pages show a warning banner while the switch is on.
4. Resolve order: HTTP SIS first → on `STUDENT_DIRECTORY_UNAVAILABLE` only, look up the uploaded file. Codes missing from the file → `STUDENT_NOT_FOUND`.
5. After SIS recovers: **ปิด fallback**, keep or replace the file for next incident.
6. Optional later: resync profiles that registered via JSON/stale paths.

- [ ] JSON prepared and validated offline
- [ ] Upload + enable drill on staging (kill SIS URL / bad token)
- [ ] Disable switch after recovery

---

## 7. Load-test gate (before public open)

Follow **[`load-test.md`](load-test.md)** for runnable k6 scripts + integrity verify. From [`concurrency.md`](concurrency.md) — do not skip for a real open day:

- [ ] Staging prep: `STUDENT_DIRECTORY_DRIVER=loadtest`, `php artisan db:seed --class=LoadTestSeeder`
- [ ] Register spike ladder (200 → 500 → 1000 → 2000 VUs) against `/clubs/load-test-club` — k6 thresholds green
- [ ] `php artisan loadtest:verify --club=load-test-club` → **zero oversell**, quota matches confirmed, no double seat-rights
- [ ] Idempotent double-submit storm (`loadtest/k6/idempotent_storm.js`)
- [ ] p95 register latency and error mix recorded (`CLUB_FULL` / `RATE_LIMITED` / `LOCK_BUSY` vs 5xx)
- [ ] Redis / MySQL / Horizon metrics within budget at peak
- [ ] (Later) ~15k concurrent browse / club-detail / Wall TV — out of scope for round-1 scripts

---

## 8. Observability

- [ ] App logs shipping (and searchable)
- [ ] Horizon failed jobs alerting
- [ ] MySQL slow query log or APM on register path
- [ ] Redis memory / connected clients alert
- [ ] Reverb connection count / disconnect spikes visible
- [ ] Business counters: regs/min, waitlist depth, queue ticket backlog

### First hour after deploy / open

- [ ] Error rate vs baseline
- [ ] No new 5xx classes on register / waitlist / cancel
- [ ] Horizon queue depth not climbing unbounded
- [ ] Seat counts on `/wall` and club pages match DB
- [ ] One manual end-to-end guest registration

---

## 9. Rollback

Trigger immediately if: oversell detected, error rate >2× baseline, data integrity issue, or security incident.

| Layer | Action |
|-------|--------|
| App | Redeploy previous release; `php artisan up` if stuck in maintenance |
| Workers | `horizon:terminate` + restart previous build; stop bad Reverb if needed |
| Feature | Close round / disable virtual queue via staff UI if safer than code rollback |
| DB | Prefer forward fix; only roll back migration if explicitly reversible and tested |
| Cache | `php artisan cache:clear` if stale config/keys after rollback |

- [ ] Rollback steps dry-run documented for this release
- [ ] DB backup taken before migrate when schema changes

---

## 10. Post-open / post-release

- [ ] Round closed intentionally; no accidental re-open
- [ ] Export rosters for clubs that need them
- [ ] Failed Horizon jobs triaged
- [ ] Incident notes (if any) written
- [ ] Remove temporary staff accounts / rotate credentials used for open day

---

## Quick reference — production drivers

```env
APP_ENV=production
APP_DEBUG=false
DB_CONNECTION=mysql
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
BROADCAST_CONNECTION=reverb
STUDENT_DIRECTORY_DRIVER=http
AUTH_LOCAL_LOGIN_ENABLED=false
# OIDC_* required for staff SSO
```

```bash
php artisan horizon
php artisan reverb:start
# cron: * * * * * cd /path/to/app && php artisan schedule:run
```
