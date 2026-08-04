# Club Registration

Laravel Livewire app for high-concurrency university club registration.

## Stack

- Laravel 13 + Livewire 4 + Tailwind CSS 4
- Sanctum (session auth)
- SQLite locally · MySQL 8 + Redis + Horizon + Reverb for production
- Design system: [`design-system/club-registration/MASTER.md`](design-system/club-registration/MASTER.md)
- Domain contract: [`docs/`](docs/)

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

| Account | Code | Password |
|---------|------|----------|
| Student | `65010001` | `password` |
| Staff | `staff001` | `password` |
| Officer | `officer01` | `password` |
| Admin | `admin001` | `password` |

## Routes

| Path | Purpose |
|------|---------|
| `/login` | Student-code login |
| `/clubs` | Browse clubs |
| `/clubs/{slug}` | Public club detail + register/waitlist |
| `/clubs/{slug}/print-qr` | QR print sheet |
| `/waiting-room` | Countdown + virtual queue |
| `/my-registration` | Status + cancel |
| `/staff` | Rounds, clubs, quotas |
| `/staff/years` | Academic years |
| `/staff/roster` | Club roster index |
| `/staff/clubs/{slug}/members` | Members, waitlist, officers, CSV |
| `/staff/students` | Eligibility profiles |
| `/staff/metrics` | Live registration metrics |
| `/staff/audit` | Audit log |
| `/horizon` | Queue dashboard (when Redis + Horizon running) |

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

php artisan horizon
php artisan reverb:start
php artisan schedule:work   # AdmitVirtualQueueTicketsJob every minute
```

Core write path: `RegistrationService` (locks, quota `FOR UPDATE`, idempotency, waitlist promote). Realtime: `SeatsUpdated` / `RegistrationConfirmed` via Reverb + Echo.
