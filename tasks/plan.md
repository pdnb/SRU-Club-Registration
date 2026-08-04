# Plan: Staff University SSO (OIDC)

## Goal

OIDC SSO as primary staff/officer/admin login; JIT + pending page; admin role assignment UI; local password emergency/dev.

## Slices

1. Docs (intent + spec + README lock) — done
2. OIDC Socialite provider + redirect/callback — done
3. SsoUserProvisioner + PendingAccess + post-login redirect — done
4. Login UI SSO-primary + AUTH_LOCAL_LOGIN_ENABLED — done
5. EnsureStaffConsoleAccess on /staff/* — done
6. Staff/Users Livewire for role assignment — done
7. Feature tests + regression — in progress

## Risks

- IdP claim shapes vary — locked to `sub` / `email` / `name`
- Email unique collisions when linking — provisioner links only when `external_subject` is null
