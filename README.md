# Club Registration

Laravel Livewire app for high-concurrency university club registration (target ~15,000 concurrent users at open).

Students register as guests (student code + name — no password). Staff, officers, and admins sign in with university OIDC SSO; local password login is emergency/dev only.

## Stack

- Laravel 13 + Livewire 4 + Tailwind CSS 4
- Sanctum (session auth) + Socialite (staff OIDC)
- SQLite locally · MySQL 8 + Redis + Horizon + Reverb for production
- Design system: [`design-system/club-registration/MASTER.md`](design-system/club-registration/MASTER.md)
- Domain contract: [`docs/`](docs/)
- Architecture overview: [`docs/assets/system-architecture-infographic.png`](docs/assets/system-architecture-infographic.png)

## Quick start

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm install
npm run build
composer run dev
```

Open `/clubs`. Students register from a club detail page without signing in.

### Demo staff accounts (local password)

Requires `AUTH_LOCAL_LOGIN_ENABLED=true` (default in `.env.example`). Sign in at `/login` with student code + password:

| Role | Code | Password |
|------|------|----------|
| Staff | `staff001` | `password` |
| Officer | `officer01` | `password` |
| Admin | `admin001` | `password` |

Seeded student `65010001` has no password — use guest registration on a club page (code + name). Fake StudentDirectory accepts seeded codes in local/testing.

## Auth model

| Who | How |
|-----|-----|
| Students | Guest: student code (via StudentDirectory) + full name on club detail / my-registration |
| Staff / officer / admin | OIDC SSO primary (`/auth/sso/redirect` → callback) |
| New SSO user without role | `/auth/pending` until an admin assigns a role at `/staff/users` |
| Emergency / local | Password form on `/login` when `AUTH_LOCAL_LOGIN_ENABLED=true` |

Virtual queue runs in the background — after admit, intents auto-register. There is no student waiting-room UX.

## Routes

| Path | Purpose |
|------|---------|
| `/clubs` | Browse clubs |
| `/clubs/{slug}` | Public club detail + guest register / waitlist |
| `/clubs/{slug}/print-qr` | QR print sheet (staff session) |
| `/my-registration` | Guest status lookup + cancel (student code) |
| `/wall` | Public Wall TV seat dashboard |
| `/login` | Staff login (SSO + optional local password) |
| `/auth/sso/redirect` | Start OIDC SSO |
| `/auth/sso/callback` | OIDC callback |
| `/auth/pending` | Signed-in user awaiting role assignment |
| `/staff` | Console dashboard / metrics |
| `/staff/rounds` | Rounds & club quotas |
| `/staff/years` | Academic years |
| `/staff/roster` | Club roster index |
| `/staff/clubs/{slug}/members` | Members, waitlist, officers, Excel export |
| `/staff/students` | Eligibility profiles |
| `/staff/users` | Assign / remove admin · staff · club_officer |
| `/staff/audit` | Audit log |
| `/horizon` | Queue dashboard (when Redis + Horizon running) |

## Environment

Copy from `.env.example`. Notable keys:

| Key | Local default | Notes |
|-----|---------------|-------|
| `STUDENT_DIRECTORY_DRIVER` | `fake` | Use `http` + base URL / token in production |
| `AUTH_LOCAL_LOGIN_ENABLED` | `true` | Set `false` in production |
| `OIDC_CLIENT_ID` / `OIDC_CLIENT_SECRET` | empty | Required for SSO CTA |
| `OIDC_AUTHORIZE_URL` / `OIDC_TOKEN_URL` / `OIDC_USERINFO_URL` | SRU uapp URLs | Discovery-style endpoints |
| `OIDC_REDIRECT_URI` | `${APP_URL}/auth/sso/callback` | Must match IdP app config |
| `OIDC_EMAIL_DOMAIN` | `sru.ac.th` | Used when synthesizing email from username |

## Commands

| Command | Description |
|---------|-------------|
| `composer run dev` | Serve + queue + logs + Reverb + Vite |
| `php artisan test` | Feature / unit tests |
| `npm run build` | Production frontend assets |
| `vendor/bin/pint` | PHP style |

## Tests

```bash
php artisan test
```

## Production notes

Full checklist: [`docs/deploy-checklist.md`](docs/deploy-checklist.md).

```bash
# .env (typical)
DB_CONNECTION=mysql
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
BROADCAST_CONNECTION=reverb
STUDENT_DIRECTORY_DRIVER=http
AUTH_LOCAL_LOGIN_ENABLED=false
# + OIDC_* and STUDENT_DIRECTORY_* secrets

php artisan horizon
php artisan reverb:start
php artisan schedule:work   # AdmitVirtualQueueTicketsJob every minute
```

Core write path: `RegistrationService` (locks, quota `FOR UPDATE`, idempotency, waitlist promote). Realtime: `SeatsUpdated` / `RegistrationConfirmed` via Reverb + Echo. Domain rules and concurrency: [`docs/`](docs/).
