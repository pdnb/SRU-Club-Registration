# RBAC — Club Registration

Roles, permissions, and enforcement notes for staff console (Sanctum session + OIDC SSO). Guest student registration does **not** use these permissions — identity is student code via StudentDirectory.

Related: [`domain-model.md`](domain-model.md), [`schema.sql`](schema.sql) (`roles`, `permissions`, `role_user`, `role_permission`, `club_user`), [`specs/staff-sso-login.md`](specs/staff-sso-login.md).

## Roles

| Role | `roles.name` | Who |
|------|--------------|-----|
| Student | `student` | Optional row on guest-upserted users; not used for staff console |
| Club Officer | `club_officer` | Club staff; scoped via `club_user`; SSO |
| Staff | `staff` | Student affairs operators; SSO |
| Admin | `admin` | Full system access; SSO; assigns roles |

A user may hold multiple roles. Effective permissions = union of role permissions. Club-scoped actions additionally require `club_user` membership (or `admin`/`staff` override).

SSO JIT users start with **no roles** → `/auth/pending` until an admin assigns a role.

## Permission Catalog

Naming: `{resource}.{action}`

### Student / guest capabilities (domain, not staff RBAC)

Guest flows enforce eligibility + round/club rules in services, not permission middleware. Historical permission names may still exist in the seed for seeded `student` role rows:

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
| `rounds.waiting_room` | Legacy; no student waiting-room UI |

### Club officer (scoped to assigned clubs)

| Permission | Description |
|------------|-------------|
| `clubs.view_members` | View member list for assigned clubs |
| `clubs.update_own` | Update profile fields for assigned clubs (not capacity without staff) |
| `clubs.print_qr` | Open print sheet for assigned clubs |
| `clubs.manage_invite_codes` | Manage / print invite codes for assigned clubs |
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
| `registrations.cancel` | Cancel a student's registration (override cancel policy; no student notify) |

### Admin

| Permission | Description |
|------------|-------------|
| `users.manage` | Assign/remove roles (`/staff/users`) |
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
| `registrations.cancel` | — | — | Y | Y |
| `registrations.receipt` | Y | — | — | Y |
| `waitlist.join` | Y | — | — | Y |
| `waitlist.leave_own` | Y | — | — | Y |
| `queue.ticket` | Y | — | — | Y |
| `rounds.waiting_room` | Y | Y | Y | Y |
| `clubs.view_members` | — | Y* | Y | Y |
| `clubs.update_own` | — | Y* | Y | Y |
| `clubs.print_qr` | — | Y* | Y | Y |
| `clubs.manage_invite_codes` | — | Y* | Y | Y |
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

Authorize staff Livewire actions with these permissions:

| UI action | Required permission |
|-----------|---------------------|
| Staff metrics dashboard | `metrics.view` |
| Manage clubs (admin UI) | `clubs.manage` (officer paths may use scoped perms) |
| Manage rounds / academic years | `rounds.manage` / `academic_years.manage` |
| Reports view / export | `reports.view` / `reports.export` |
| Users / roles admin (`/staff/users`) | `users.manage` / `roles.manage` |
| Audit log viewer | `audit.view` |
| Print club QR sheet | `clubs.print_qr` |
| Manage / print club invite codes | `clubs.manage_invite_codes` |
| Club members / waitlist / officer assign | Scoped officer perms or staff |
| Cancel member registration (staff) | `registrations.cancel` |

### Public / guest (no staff role required)

| Surface | Access |
|---------|--------|
| `/clubs`, `/clubs/{slug}` | Public |
| Guest register / waitlist on club detail | Public form + StudentDirectory + domain rules |
| `/my-registration` lookup + cancel | Public form (student code) |
| `/wall` | Public (read-only) |
| `/login`, `/auth/sso/*` | Guest middleware |
| `/auth/pending` | Authenticated, no console role |
| `/staff/*` | `auth` + `EnsureStaffConsoleAccess` (has console-capable role) |

Authenticated with no roles (SSO JIT pending): `/auth/pending` only — staff routes redirect here.
Authenticated with roles but no console permissions: 403 on staff routes.

## Auth Model

- **Students:** no staff login. Guest upsert on register; status via student code.
- **Staff / officer / admin:** OIDC SSO primary (`/auth/sso/redirect` → callback). Session cookie after login.
- **Local password:** only when `AUTH_LOCAL_LOGIN_ENABLED=true` (emergency/dev). Student-only password attempts are rejected with guidance to guest flow.
- **Console gate:** `User::canAccessStaffConsole()` (has `admin` / `staff` / `club_officer`).
- Private Echo channels still require an authenticated session (staff or any logged-in user). Guest club pages may poll or use public data; Wall TV uses Livewire poll only.

## Audit Requirements

Always write `audit_logs` for:

- Role assignment changes
- Quota / capacity changes
- Force open/close round or club
- Waitlist reorder / manual promote
- Member import
- Cancel by staff (on behalf of student)

## Seed Recommendation

On first deploy, seed the four roles and permission rows above; attach all student permissions to `student`, officer set to `club_officer`, staff set to `staff`, and all to `admin`. Production staff should arrive via SSO + admin role assign, not seed passwords.
