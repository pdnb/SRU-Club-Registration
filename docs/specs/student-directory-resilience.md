# Spec: Student Directory Resilience

## Objective

Harden guest identity resolve against Student Directory (SIS) failures using layered, **non-silent** fallbacks: Redis positive cache, circuit breaker, stale local profile, and an ops-gated **JSON file fallback** (upload + switch via staff UI) with UX banner and post-recovery resync.

Related intent: [student-directory-json-fallback.md](../intent/student-directory-json-fallback.md).

## Tech Stack

- Laravel 13 + Livewire 4 (existing guest flow + staff console)
- Redis (existing cache / locks — reuse for directory cache + circuit state)
- MySQL `users` + `student_profiles` + `system_settings` (key-value for fallback switch / metadata)
- Private disk file for uploaded JSON
- PHPUnit feature tests; Http fake for directory

## Commands

```
Dev:          composer run dev
Test:         php artisan test
Test focused: php artisan test --filter=StudentDirectory
              php artisan test --filter=StudentIdentity
              php artisan test --filter=JsonFallback
Lint:         vendor/bin/pint --dirty
```

## Project Structure

```
docs/intent/student-directory-resilience.md
docs/intent/student-directory-json-fallback.md
docs/specs/student-directory-resilience.md
app/Contracts/StudentDirectory.php
app/Services/Students/HttpStudentDirectory.php
app/Services/Students/CachingStudentDirectory.php   # decorator (preferred)
app/Services/Students/JsonStudentDirectory.php
app/Services/Students/FallbackJsonStudentDirectory.php
app/Services/Students/StudentDirectoryJsonFallback.php
app/Services/Students/StudentIdentityService.php    # stale resolve path
app/Models/SystemSetting.php
app/Livewire/Staff/StudentDirectorySettings.php
app/Jobs/ResyncStudentProfilesJob.php
config/services.php
resources/views/livewire/staff/student-directory-settings.blade.php
resources/views/...                                 # JSON fallback banners
tests/Feature/HttpStudentDirectoryTest.php
tests/Feature/StudentIdentityServiceTest.php
tests/Feature/*JsonFallback*
tasks/plan.md, tasks/todo.md
```

## Resolve decision tree

```
findByStudentCode / resolve(student_code, name)
  1. If circuit OPEN → skip HTTP
  2. Else HTTP SIS (timeout from config)
     - 200 → cache record; return live; reset circuit failures
     - 404 → return null → STUDENT_NOT_FOUND (optional short negative cache)
     - connection/5xx/bad payload → record circuit failure → go to (3)
  3. Positive cache hit (not expired) → return record (source=cache)
  4. Local User + eligible StudentProfile with synced_at within stale TTL
     → build StudentRecord from profile (source=stale)  [identity layer]
  5. If JSON fallback enabled AND uploaded file present
     → lookup code in JSON (source=json); miss → STUDENT_NOT_FOUND
  6. Else throw STUDENT_DIRECTORY_UNAVAILABLE (503)
```

Steps 5–6 are implemented in `FallbackJsonStudentDirectory` around the HTTP (or caching) directory: on `STUDENT_DIRECTORY_UNAVAILABLE` only. Identity stale path may sit outside or wrap the same UNAVAILABLE boundary.

`MyRegistration` lookup via `findByStudentCode` on **local DB only** remains unchanged (no directory call).

## Config (proposed)

| Env / config key | Default | Purpose |
|------------------|---------|---------|
| `STUDENT_DIRECTORY_CACHE_TTL` | `1800` (30m) | Positive cache TTL seconds |
| `STUDENT_DIRECTORY_NEGATIVE_CACHE_TTL` | `60` | Optional 404 cache |
| `STUDENT_DIRECTORY_CIRCUIT_FAILURES` | `5` | Failures to open circuit |
| `STUDENT_DIRECTORY_CIRCUIT_SECONDS` | `60` | Open duration |
| `STUDENT_DIRECTORY_STALE_DAYS` | `30` | Max age of `synced_at` for stale path |

JSON fallback is **not** an env flag: runtime `system_settings` + uploaded file under `storage/app/private/student-directory/students.json`.

Document in `.env.example`, `docs/deploy-checklist.md`, `docs/deploy-hestia.md`.

## JSON schema

Array of objects (aligned with `fake_students`):

```json
[
  {
    "student_code": "65010001",
    "eligible": true,
    "name": "Demo Student",
    "faculty_code": "ENG",
    "major_code": "CPE",
    "study_year": 2
  }
]
```

Invalid upload is rejected with Thai validation errors; must not leave fallback enabled against a corrupt file.

## Code Style

- Domain errors via `DomainException`; Thai user-facing messages
- Prefer decorators implementing `StudentDirectory` over bloating Http class
- Log `directory_source` (`live` \| `cache` \| `stale` \| `json`) on successful non-obvious resolve
- Do **not** auto-enable JSON fallback from circuit open alone
- Gate staff UI with `system.manage`

## Error / UX semantics

| Code | When | User message (Thai, approximate) |
|------|------|----------------------------------|
| `STUDENT_NOT_FOUND` | Live (or negative-cache) 404, or JSON miss while fallback on | ไม่พบรหัสนักศึกษา |
| `STUDENT_NOT_ELIGIBLE` | Record/profile not eligible | สถานะนักศึกษาไม่สามารถสมัครได้ |
| `STUDENT_DIRECTORY_UNAVAILABLE` | All resilience layers exhausted, JSON fallback off or file missing | ไม่สามารถติดต่อบริการตรวจสอบรหัสนักศึกษาได้ / ลองใหม่ภายหลัง |

JSON fallback on: show persistent banner on club detail + my-registration.

## Testing Strategy

- Unit/feature: cache hit skips HTTP; circuit opens after N failures and skips HTTP
- Stale path: directory throws UNAVAILABLE + fresh eligible profile → resolve succeeds
- Stale rejected: missing profile, ineligible, or `synced_at` too old → UNAVAILABLE (if JSON fallback off)
- JSON fallback on: HTTP unavailable + code in file → resolve; miss → NOT_FOUND
- JSON fallback off + unknown: UNAVAILABLE
- Staff: `system.manage` required; invalid JSON rejected; enable without file rejected
- Regression: happy-path Http mapping; guest register/cancel; Fake + loadtest drivers unchanged
- Never assert silent success without cache/stale/json fallback

## Boundaries

- Always: fail closed for unknown codes when JSON fallback off; keep guest spoofing policy unchanged; run focused tests per slice; Pint dirty files
- Ask first: schema columns for `directory_source` on profiles; shipping metrics/alerts to external system
- Never: silent fallback on directory failure; use `DRIVER=fake` in production as recovery; long-lived 404 negative cache; Auth::login students; accept arbitrary codes without JSON/local verification

## Success Criteria

1. SIS timeout/5xx with warm positive cache → guest can still `resolve` and register
2. Circuit open under repeated failures → no stampeding HTTP timeouts on every request
3. SIS down + local eligible profile within stale window → register works with `source=stale`
4. SIS down + never-seen code + JSON fallback off → `STUDENT_DIRECTORY_UNAVAILABLE` and clear UI message
5. JSON fallback on → code in file registers; banner visible; code outside file → `STUDENT_NOT_FOUND`
6. Spec boundary “no silent fallback” preserved (every non-live path is cache, stale, or explicit JSON)
7. `php artisan test` passes; deploy docs list open-day JSON runbook steps

## Open Questions

| # | Question | Default if unanswered |
|---|----------|----------------------|
| 1 | Persist `directory_source` on profile? | Yes, nullable string column (ask before migration if contested) |
| 2 | Metrics sink? | Laravel log + optional cache counters; no external APM required for v1 |

**Status:** specified — implement JSON fallback now; cache/circuit/stale per `tasks/plan.md` / `tasks/todo.md`.
