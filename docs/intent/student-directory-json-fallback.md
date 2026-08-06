# Intent: Student Directory JSON Fallback

Confirmed 2026-08-06 via grilling session.

## Outcome

When SIS is down, guest resolve still works from an admin-uploaded JSON student list (after an explicit fallback switch is enabled). Codes not in the file are rejected as not found — not open registration.

## User

- System admin / ops (`system.manage`) uploading the list and enabling the switch on open day
- Students registering with student code + name (benefit indirectly)

## Why now

Resilience intent forbids using `STUDENT_DIRECTORY_DRIVER=fake` as production recovery. Degraded mode that accepts any code is too loose. Ops need a trusted backup list controllable through the staff UI without redeploy.

## Success

- Upload JSON + enable switch → SIS unavailable → codes in file can still register
- Codes missing from the file → `STUDENT_NOT_FOUND`
- Switch off → no silent JSON use; fail closed per other resilience layers
- Guest surfaces show a clear banner while the switch is on
- Switch and upload are auditable (who / when / count)

## Constraint

- Ops-gated: file upload **and** enable switch (never auto-on from errors alone)
- HTTP is always tried first; JSON only on `STUDENT_DIRECTORY_UNAVAILABLE`
- Permission: `system.manage` only (admin), not club officers
- Do not use `DRIVER=fake` in production as the recovery path

## Out of scope

- Degraded mode that accepts arbitrary codes
- Club officer managing the directory
- Changing guest identity (still code + name)
- JSON as permanent source of truth while SIS is healthy
- Auto-enable from circuit open alone

## Locked choices

| Topic | Choice |
|-------|--------|
| Activation | Upload + explicit “allow JSON fallback” switch |
| Lookup order | HTTP first → JSON only when SIS unavailable |
| Miss in JSON | `STUDENT_NOT_FOUND` |
| Replaces | Degraded “any code” mode in resilience Layer 4 |
| Keeps | Cache / circuit / stale (separate layers) |
| Storage | `storage/app/private/student-directory/students.json` + `system_settings` |
| UI | `/staff/system/student-directory`, Livewire, `system.manage` |
