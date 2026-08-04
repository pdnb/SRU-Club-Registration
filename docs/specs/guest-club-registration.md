# Spec: Guest Club Registration

## Objective

Replace authenticated student registration with a guest flow: verify `student_code` via `StudentDirectory`, collect name + phone, register without login. Status lookup and cancel use student code + phone. Virtual queue (when enabled) runs in the background and auto-registers after admit.

## Tech Stack

- Laravel 13 + Livewire 4
- MySQL 8 + Redis (existing locks / queue)
- PHPUnit feature tests
- `StudentDirectory` contract: Fake (local/testing) + Http (production config)

## Commands

```
Build assets: npm run build
Dev:          composer run dev   # or php artisan serve + npm run dev
Test:         php artisan test
Test focused: php artisan test --filter=GuestRegistration
Lint:         vendor/bin/pint --dirty
```

## Project Structure

```
app/Contracts/StudentDirectory.php
app/Services/Students/          # StudentRecord, Fake/Http directory, StudentIdentityService
app/Models/RegistrationIntent.php
app/Jobs/ProcessRegistrationIntentsJob.php
app/Livewire/Clubs/ClubShow.php
app/Livewire/Registrations/MyRegistration.php
database/migrations/            # users.phone + registration_intents
tests/Feature/                  # guest flow + directory + intent tests
docs/specs/guest-club-registration.md
tasks/plan.md, tasks/todo.md
```

## Code Style

Follow existing Livewire + service patterns: domain errors via `DomainException`, mutations through `RegistrationService`, Thai user-facing messages.

```php
$record = $directory->findByStudentCode($code);
if ($record === null) {
    throw new DomainException('STUDENT_NOT_FOUND', 'ไม่พบรหัสนักศึกษา', 404);
}
```

## Testing Strategy

- Feature tests for guest register, lookup, cancel, background queue auto-register
- Bind `FakeStudentDirectory` in tests
- Service-level tests may still construct `User` directly
- Update existing auth-bound student flow tests to guest flow where UX changed

## Boundaries

- Always: run focused tests per slice; keep staff auth working; use idempotency keys on mutations
- Ask first: real external API response shape beyond config stub; removing WaitingRoom class entirely
- Never: commit secrets; Auth::login students in guest register path; silent fallback when directory fails

## Success Criteria

1. Guest can register with valid directory code + name + phone without login
2. Guest can view and cancel with code + phone
3. With `virtual_queue_enabled`: register → pending intent/in-queue → after admit job → confirmed or waitlisted
4. Student-only password login is rejected with guidance to guest flow; staff login still works
5. `php artisan test` passes

## Open Questions

None — locked in plan (StudentDirectory 1A, background queue 2A). **Status: implemented.**
