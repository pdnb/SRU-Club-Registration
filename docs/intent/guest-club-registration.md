# Intent: Guest Club Registration

Confirmed 2026-08-03 via grilling session.

## Outcome

Students register for clubs without an account/password — identity via student code verified through StudentDirectory API.

## User

Students who cannot log in or forget passwords. Staff/officers use university SSO (local password emergency/dev only).

## Why now

The real blocker is failed login, not merely an extra step.

## Success

- Register with: student code + full name + phone
- Look up status later with: student code + phone
- When virtual queue is on: click register → “in queue” → auto-register after admit (no waiting-room UI)

## Constraint

No student waiting room; queue runs in the background. Spoofing risk (anyone who knows a student code can register) is accepted.

## Out of scope

OTP / email verification; keeping student password login as an alternative path; requiring name/phone to match the API.
