# Spec: Staff University SSO (OIDC)

## Objective

Staff, officers, and admins sign into the console via the university OIDC IdP. New users are JIT-created from claims (`sub` → `external_subject`, sync `email` + `name`) with no roles, land on a pending page, and gain console access only after an admin assigns a role. Local password login remains for emergency/dev.

## Tech Stack

- Laravel 13 + Livewire 4 + Sanctum session (existing)
- OIDC/OAuth Authorization Code via explicit SRU uapp endpoints (`OIDC_AUTHORIZE_URL` / `OIDC_TOKEN_URL` / `OIDC_USERINFO_URL`)
- Package: `laravel/socialite` + custom provider (no discovery document required)
- PHPUnit feature tests; Http fake / mock IdP in tests

## Commands

```
Dev:          composer run dev
Test:         php artisan test
Test focused: php artisan test --filter=StaffSso
Lint:         vendor/bin/pint --dirty
Build assets: npm run build
```

## Project Structure

```
docs/intent/staff-sso-login.md
docs/specs/staff-sso-login.md
config/services.php                 # oidc.* from env
app/Auth/OidcSocialiteProvider.php
app/Services/Auth/SsoUserProvisioner.php
app/Http/Controllers/Auth/SsoController.php
app/Http/Middleware/EnsureStaffConsoleAccess.php
app/Livewire/Auth/Login.php         # SSO CTA + conditional local form
app/Livewire/Auth/PendingAccess.php # no-role landing
app/Livewire/Staff/Users.php        # pending list + assign roles
routes/web.php
tests/Feature/StaffSso*.php
tasks/plan.md, tasks/todo.md
```

## Code Style

Follow existing Livewire + service style; Thai user-facing errors; provision through a dedicated service (not fat controller).

```php
$user = $provisioner->findOrCreateFromOidc(
    subject: $claims['sub'],
    email: $claims['email'] ?? null,
    name: $claims['name'] ?? $claims['email'] ?? 'SSO User',
);
Auth::login($user, remember: true);
```

## Testing Strategy

- Feature: redirect starts with state; callback JIT creates user; second login finds by `external_subject`; no-role → pending; with role → staff console; inactive rejected; local login still works when enabled
- Feature: admin with `users.manage` assigns/removes roles; without permission → 403
- Bind/mock OIDC token exchange in tests (no real IdP)
- Staff route guard: authenticated without console access → pending (not blank dashboard)

## Boundaries

- Always: store secrets only in `.env`; validate `state`; regenerate session after login; check `is_active`; never auto-assign roles on JIT; keep club assignment on existing ClubMembers officers tab
- Ask first: changing IdP claim mapping beyond `sub`/`email`/`name`; enabling SSO logout (RP-initiated); schema changes beyond existing `auth_provider` / `external_subject`
- Never: commit client secrets; Auth::login students into staff console via password path without role check; Fake SSO as production path

## Success Criteria

1. Login page: primary CTA “เข้าสู่ระบบด้วย SSO มหาวิทยาลัย”; local form only when `AUTH_LOCAL_LOGIN_ENABLED=true`
2. OIDC callback: find by `external_subject`, else link existing user with same email and empty `external_subject`, else JIT create (`auth_provider=sso`)
3. No console-capable roles → `/auth/pending` only
4. With roles → same post-login redirect rules as today’s Login.php
5. Admin Users UI at `/staff/users`: list pending (no roles) + assign `staff` / `club_officer` / `admin`
6. Officer club binding remains on ClubMembers officers tab
7. `php artisan test` passes; docs/README locked decision updated

## Open Questions

None for product intent. Ops: put real `OIDC_*` values in `.env` (not committed). **Status: implemented.**
