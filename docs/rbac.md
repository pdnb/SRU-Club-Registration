# RBAC — Club Registration

Roles, permissions, and enforcement notes for Sanctum SPA session auth.

Related: [`domain-model.md`](domain-model.md), [`schema.sql`](schema.sql) (`roles`, `permissions`, `role_user`, `role_permission`, `club_user`).

## Roles

| Role | `roles.name` | Who |
|------|--------------|-----|
| Student | `student` | Default for authenticated student accounts |
| Club Officer | `club_officer` | Club staff; scoped via `club_user` |
| Staff | `staff` | Student affairs operators |
| Admin | `admin` | Full system access |

A user may hold multiple roles. Effective permissions = union of role permissions. Club-scoped actions additionally require `club_user` membership (or `admin`/`staff` override).

## Permission Catalog

Naming: `{resource}.{action}`

### Student / public authenticated

| Permission | Description |
|------------|-------------|
| `clubs.view` | List and view club details |
| `registrations.create` | Register for a club |
| `registrations.view_own` | View own registration / history |
| `registrations.cancel_own` | Cancel own registration when policy allows |
| `registrations.receipt` | Download own receipt |
| `waitlist.join` | Join waitlist |
| `waitlist.leave_own` | Leave own waitlist entry |
| `queue.ticket` | Create / view virtual queue ticket |
| `rounds.waiting_room` | View waiting room countdown |

### Club officer (scoped to assigned clubs)

| Permission | Description |
|------------|-------------|
| `clubs.view_members` | View member list for assigned clubs |
| `clubs.update_own` | Update profile fields for assigned clubs (not capacity without staff) |
| `clubs.print_qr` | Open print sheet for assigned clubs |
| `waitlist.view_own_club` | View waitlist for assigned clubs |
| `reports.export_own_club` | Export members for assigned clubs |

### Staff

| Permission | Description |
|------------|-------------|
| `clubs.manage` | CRUD clubs in any round |
| `clubs.import_members` | Import prior members |
| `quotas.manage` | Set capacity / open-close registration |
| `waitlist.manage` | Reorder / remove waitlist entries |
| `rounds.manage` | Manage registration rounds |
| `academic_years.manage` | Manage academic years |
| `reports.view` | View all reports |
| `reports.export` | Export Excel/PDF |
| `metrics.view` | Staff dashboard metrics |
| `students.view` | View student eligibility |
| `audit.view` | View audit logs (read-only) |

### Admin

| Permission | Description |
|------------|-------------|
| `users.manage` | Create/update users, assign roles |
| `roles.manage` | Manage roles and permissions |
| `system.manage` | System settings / force round transitions |
| `audit.view` | Full audit access |
| `*` | Admin implies all permissions |

## Role → Permission Matrix

| Permission | student | club_officer | staff | admin |
|------------|:-------:|:------------:|:-----:|:-----:|
| `clubs.view` | Y | Y | Y | Y |
| `registrations.create` | Y | — | — | Y |
| `registrations.view_own` | Y | Y | Y | Y |
| `registrations.cancel_own` | Y | — | — | Y |
| `registrations.receipt` | Y | — | — | Y |
| `waitlist.join` | Y | — | — | Y |
| `waitlist.leave_own` | Y | — | — | Y |
| `queue.ticket` | Y | — | — | Y |
| `rounds.waiting_room` | Y | Y | Y | Y |
| `clubs.view_members` | — | Y* | Y | Y |
| `clubs.update_own` | — | Y* | Y | Y |
| `clubs.print_qr` | — | Y* | Y | Y |
| `waitlist.view_own_club` | — | Y* | Y | Y |
| `reports.export_own_club` | — | Y* | Y | Y |
| `clubs.manage` | — | — | Y | Y |
| `clubs.import_members` | — | — | Y | Y |
| `quotas.manage` | — | — | Y | Y |
| `waitlist.manage` | — | — | Y | Y |
| `rounds.manage` | — | — | Y | Y |
| `academic_years.manage` | — | — | Y | Y |
| `reports.view` | — | — | Y | Y |
| `reports.export` | — | — | Y | Y |
| `metrics.view` | — | — | Y | Y |
| `students.view` | — | — | Y | Y |
| `audit.view` | — | — | Y | Y |
| `users.manage` | — | — | — | Y |
| `roles.manage` | — | — | — | Y |
| `system.manage` | — | — | — | Y |

\* Club officer: only for clubs linked in `club_user`.

## UI Action Enforcement Map

Authorize Livewire/Inertia actions (and any same-domain form posts) with these permissions:

| UI action | Required permission |
|-----------|---------------------|
| Browse / view clubs (student) | `clubs.view` |
| Register for a club | `registrations.create` |
| Join waitlist | `waitlist.join` |
| View own registration / history | `registrations.view_own` |
| Cancel own registration | `registrations.cancel_own` |
| Download own receipt | `registrations.receipt` |
| Waiting room countdown | `rounds.waiting_room` |
| Create / view virtual queue ticket | `queue.ticket` |
| Staff metrics dashboard | `metrics.view` |
| Manage clubs (admin UI) | `clubs.manage` (officer paths may use scoped perms) |
| Manage rounds / academic years | `rounds.manage` / `academic_years.manage` |
| Reports view / export | `reports.view` / `reports.export` |
| Users / roles admin | `users.manage` / `roles.manage` |
| Audit log viewer | `audit.view` |
| Print club QR sheet | `clubs.print_qr` |

Unauthenticated: CSRF cookie, SSO redirect start (`/auth/sso/redirect`), SSO callback, login, and public club detail deep link only.
Authenticated with no roles (SSO JIT pending): `/auth/pending` only — staff routes redirect here.
Authenticated with roles but no console permissions: 403 on staff routes.

## Auth Model (Sanctum SPA)

- Same-site session cookie after `GET /sanctum/csrf-cookie` + login.
- Every state-changing request sends `X-XSRF-TOKEN`.
- Authorization checks run after authentication middleware: `auth:sanctum` → permission middleware → optional club scope gate.
- Students without role row: treat as implicit `student` when `student_profiles` exists.

## Audit Requirements

Always write `audit_logs` for:

- Role assignment changes
- Quota / capacity changes
- Force open/close round or club
- Waitlist reorder / manual promote
- Member import
- Cancel by staff (on behalf of student)

## Seed Recommendation

On first deploy, seed the four roles and permission rows above; attach all student permissions to `student`, officer set to `club_officer`, staff set to `staff`, and all to `admin`.
