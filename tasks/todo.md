# Tasks: Staff University SSO (OIDC)

- [x] Task: Write intent + spec docs; update README locked decision
  - Acceptance: docs/intent/staff-sso-login.md and docs/specs/staff-sso-login.md exist; README Staff auth row updated
  - Verify: files present
  - Files: docs/intent/staff-sso-login.md, docs/specs/staff-sso-login.md, docs/README.md, docs/intent/guest-club-registration.md

- [x] Task: OIDC Socialite provider + routes
  - Acceptance: `/auth/sso/redirect` and `/auth/sso/callback` registered; discovery-driven provider
  - Verify: php artisan route:list --name=auth.sso
  - Files: app/Auth/OidcSocialiteProvider.php, app/Http/Controllers/Auth/SsoController.php, config/services.php, AppServiceProvider

- [x] Task: Provisioner + pending page + redirect helper
  - Acceptance: JIT / link-by-email / find-by-sub; no-role → pending
  - Verify: StaffSsoTest provisioner + callback cases
  - Files: app/Services/Auth/SsoUserProvisioner.php, app/Livewire/Auth/PendingAccess.php, app/Support/StaffPostLoginRedirect.php

- [x] Task: Login UI SSO-first
  - Acceptance: SSO CTA primary; local form gated by AUTH_LOCAL_LOGIN_ENABLED
  - Verify: StaffSsoTest login page assertions
  - Files: resources/views/livewire/auth/login.blade.php, app/Livewire/Auth/Login.php, design-system/.../login.md

- [x] Task: Staff console guard middleware
  - Acceptance: auth without canAccessStaffConsole redirected to pending
  - Verify: StaffSsoTest pending_user_cannot_access_staff_routes
  - Files: app/Http/Middleware/EnsureStaffConsoleAccess.php, routes/web.php

- [x] Task: Admin Users page
  - Acceptance: `/staff/users` assign/remove admin|staff|club_officer; requires users.manage
  - Verify: StaffSsoTest admin_can_assign_and_remove_roles
  - Files: app/Livewire/Staff/Users.php, resources/views/livewire/staff/users.blade.php, nav.blade.php

- [x] Task: Feature tests + pint + full suite
  - Acceptance: php artisan test --filter=StaffSso passes; full suite green
  - Verify: php artisan test (81 passed)
  - Files: tests/Feature/StaffSsoTest.php
