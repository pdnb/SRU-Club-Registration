# Intent: Student Directory Resilience

Confirmed 2026-08-06 via design discussion (cache + circuit + stale DB + JSON fallback). Updated same day: Layer 4 is JSON fallback (not degraded any-code).

## Outcome

Guest registration keeps working through SIS / Student Directory outages without silent bypass. Ops can enable an explicit JSON backup directory on open day if needed.

## User

- Students registering with student code + name during high load / SIS instability
- Ops / admin uploading a trusted student JSON and enabling JSON fallback

## Why now

Today `HttpStudentDirectory` fails closed with `STUDENT_DIRECTORY_UNAVAILABLE` (503). Any SIS outage stops **new** guest resolves. Status lookup/cancel for already-synced users still works via local DB. Open-day risk is high.

## Success

- Brief SIS blips: most resolves succeed via positive Redis cache or fast circuit → stale path
- Full SIS outage, student already in local DB (recent sync): can still register
- Full SIS outage, never-seen code: fail with clear Thai message **unless** ops enabled JSON fallback and the code is in the uploaded file
- JSON fallback is visible (banner), auditable, and reversible; codes outside the file stay `STUDENT_NOT_FOUND`
- No silent fallback when directory fails (aligned with guest-registration boundary)

## Constraint

- Spoofing risk (anyone who knows a student code) remains accepted — same as guest registration intent
- Name still need not match SIS
- Do not switch production to `STUDENT_DIRECTORY_DRIVER=fake` as the recovery path
- JSON fallback is ops-gated only (upload + switch) — never auto-on from errors alone

## Out of scope

- Changing guest identity model (still code + name, no OTP)
- Full offline SIS replica / nightly bulk import as primary source of truth
- Changing staff OIDC auth
- Negative cache of 404 longer than a short TTL (would block newly enrolled codes)
- Degraded mode that accepts arbitrary codes not in JSON / local DB

## Locked choices

| Topic | Choice |
|-------|--------|
| Layer 1 | Positive Redis cache of successful `StudentRecord` |
| Layer 2 | Circuit breaker around HTTP directory calls |
| Layer 3 | Stale-from-local `User` + eligible `StudentProfile` when directory unavailable |
| Layer 4 | Ops-gated JSON fallback (upload + switch; HTTP then JSON on UNAVAILABLE) |
| After recover | Resync job for profiles missing/stale `synced_at` |
| Fail closed default | Unknown codes still unavailable / not found when JSON fallback off or code absent from file |
