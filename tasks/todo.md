# Tasks: Student Directory Resilience

Spec: `docs/specs/student-directory-resilience.md`  
Intent: `docs/intent/student-directory-resilience.md`  
Plan: `tasks/plan.md`

---

## Task 1: Config keys + env example

**Description:** Add cache TTL, negative TTL, circuit thresholds, stale days, and degraded flag under `config/services.php` → `student_directory`, mirror in `.env.example`.

**Acceptance criteria:**
- [ ] Keys readable via `config('services.student_directory.*')` with safe defaults
- [ ] `.env.example` documents each key (commented where optional)

**Verification:**
- [ ] `php artisan config:clear` then tinker/config dump shows defaults
- [ ] No secrets committed

**Dependencies:** None  

**Files likely touched:**
- `config/services.php`
- `.env.example`

**Estimated scope:** S

---

## Task 2: CachingStudentDirectory + provider bind

**Description:** Implement a `StudentDirectory` decorator that positive-caches successful records, optionally short-caches 404s, and tracks circuit open/closed around the inner HTTP (or any) directory. Bind it when driver is `http` in `AppServiceProvider`.

**Acceptance criteria:**
- [ ] Successful find writes cache; subsequent find within TTL does not call HTTP
- [ ] After N failures within window, circuit opens and skips HTTP until TTL
- [ ] Fake / loadtest bindings unchanged
- [ ] Existing UNAVAILABLE / NOT_FOUND semantics preserved when cache miss

**Verification:**
- [ ] `php artisan test --filter=HttpStudentDirectory`
- [ ] New decorator tests (Task 3) pass

**Dependencies:** Task 1  

**Files likely touched:**
- `app/Services/Students/CachingStudentDirectory.php` (new)
- `app/Providers/AppServiceProvider.php`
- `app/Services/Students/HttpStudentDirectory.php` (minimal / none)

**Estimated scope:** M

---

## Task 3: Cache + circuit feature tests

**Description:** Cover cache hit (Http::assertSentCount), circuit open after failures, and recovery after circuit TTL.

**Acceptance criteria:**
- [ ] Tests fail if HTTP is called on warm cache
- [ ] Tests fail if HTTP is called while circuit open
- [ ] Connection/5xx still surface as UNAVAILABLE when no cache

**Verification:**
- [ ] `php artisan test --filter=CachingStudentDirectory` (or DirectoryResilience)

**Dependencies:** Task 2  

**Files likely touched:**
- `tests/Feature/CachingStudentDirectoryTest.php` (new)

**Estimated scope:** S

---

### Checkpoint: Foundation

- [ ] Http + caching tests green
- [ ] Fake/loadtest drivers unaffected
- [ ] Review before stale path

---

## Task 4: Stale-from-DB in StudentIdentityService

**Description:** When `directory->findByStudentCode` throws `STUDENT_DIRECTORY_UNAVAILABLE` (or decorator exhausts), if local user+eligible profile exists with `synced_at` within `STALE_DAYS`, proceed with resolve using profile fields (and form name). Log/mark source=`stale`.

**Acceptance criteria:**
- [ ] Stale eligible profile → user resolved / upserted successfully
- [ ] Missing user, ineligible, or stale `synced_at` → still UNAVAILABLE (JSON fallback off)
- [ ] Live success path unchanged

**Verification:**
- [ ] Focused identity tests (Task 5)
- [ ] `php artisan test --filter=GuestRegistration` regression

**Dependencies:** Task 1 (config); soft-dep Task 2  

**Files likely touched:**
- `app/Services/Students/StudentIdentityService.php`

**Estimated scope:** M

---

## Task 5: Stale path tests

**Description:** Feature tests for stale success and rejection edges with directory stubbed to throw UNAVAILABLE.

**Acceptance criteria:**
- [ ] Stale success case
- [ ] Reject: no profile / ineligible / old synced_at
- [ ] Live NOT_FOUND still 404 when directory returns null

**Verification:**
- [ ] `php artisan test --filter=StudentIdentity`

**Dependencies:** Task 4  

**Files likely touched:**
- `tests/Feature/StudentIdentityServiceTest.php`

**Estimated scope:** S

---

### Checkpoint: Stale

- [ ] Unknown codes still fail closed
- [ ] Guest flows green

---

## Task 6: JSON fallback storage + decorator

**Description:** Add `system_settings`, `JsonStudentDirectory`, and `FallbackJsonStudentDirectory` wrapping HTTP: on `STUDENT_DIRECTORY_UNAVAILABLE`, if switch on and file present, lookup JSON (miss → null / NOT_FOUND).

**Acceptance criteria:**
- [ ] Fallback on + HTTP unavailable + code in file → record returned (`directory_source=json` logged)
- [ ] Fallback on + miss → null (identity → NOT_FOUND)
- [ ] Fallback off → UNAVAILABLE rethrown
- [ ] Fake / loadtest bindings unchanged

**Verification:**
- [ ] Tests in Task 8
- [ ] Pint dirty

**Dependencies:** None for JSON slice (soft-dep cache decorator later)

**Files likely touched:**
- `database/migrations/*_create_system_settings_table.php`
- `app/Models/SystemSetting.php`
- `app/Services/Students/JsonStudentDirectory.php`
- `app/Services/Students/FallbackJsonStudentDirectory.php`
- `app/Services/Students/StudentDirectoryJsonFallback.php`
- `app/Providers/AppServiceProvider.php`

**Estimated scope:** M

---

## Task 7: Staff UI + guest banner

**Description:** Livewire `/staff/system/student-directory` for upload + toggle (`system.manage`). Banner on club detail + my-registration when fallback switch is on.

**Acceptance criteria:**
- [ ] Banner visible iff JSON fallback enabled
- [ ] Cannot enable without a valid uploaded file
- [ ] Invalid JSON rejected with Thai errors
- [ ] Flash for UNAVAILABLE remains user-readable Thai

**Verification:**
- [ ] Livewire / feature assertion on banner + auth
- [ ] Manual glance on club show

**Dependencies:** Task 6  

**Files likely touched:**
- `app/Livewire/Staff/StudentDirectorySettings.php`
- `resources/views/livewire/staff/student-directory-settings.blade.php`
- `routes/web.php`, console nav
- `app/Livewire/Clubs/ClubShow.php` and/or blade
- `resources/views/livewire/registrations/my-registration.blade.php`

**Estimated scope:** M

---

## Task 8: JSON fallback tests

**Description:** Cover JSON fallback on/off/miss, staff auth, invalid upload.

**Acceptance criteria:**
- [ ] Fallback on → resolve from JSON when HTTP unavailable
- [ ] Miss → NOT_FOUND; off → UNAVAILABLE
- [ ] `system.manage` required; invalid JSON rejected
- [ ] Existing guest tests still pass

**Verification:**
- [ ] `php artisan test --filter=JsonFallback`
- [ ] `php artisan test --filter=StudentIdentity`

**Dependencies:** Tasks 6–7  

**Files likely touched:**
- `tests/Feature/JsonStudentDirectoryFallbackTest.php`
- `tests/Feature/StudentDirectorySettingsTest.php`

**Estimated scope:** S

---

### Checkpoint: JSON fallback

- [ ] No silent fallback without switch + file
- [ ] Banner only when on

---

## Task 9: Resync job

**Description:** Job (optional `php artisan students:resync-profiles`) that re-fetches directory for profiles with null/old `synced_at` or `directory_source` in `json`/`stale`. Update faculty/major/year/eligible; flag or log codes now unknown in SIS.

**Acceptance criteria:**
- [ ] Successful SIS → updates profile + `synced_at`
- [ ] SIS 404 → log/flag without deleting user silently (policy: mark ineligible or leave + log — document choice in job docblock)
- [ ] Chunked / rate-limited enough not to hammer SIS

**Verification:**
- [ ] Feature test with Http::fake
- [ ] Job idempotent on second run

**Dependencies:** Task 6  

**Files likely touched:**
- `app/Jobs/ResyncStudentProfilesJob.php`
- `app/Console/Commands/...` (optional)
- `tests/Feature/ResyncStudentProfilesTest.php`

**Estimated scope:** M

---

## Task 10: Ops docs + README index + pint

**Description:** Document open-day runbook (prepare JSON, enable switch, disable after recovery, never use fake driver), update `STUDENT_DIRECTORY_UNAVAILABLE` docs, link JSON fallback intent. Run Pint on dirty PHP.

**Acceptance criteria:**
- [ ] `docs/deploy-checklist.md` and/or `deploy-hestia.md` list JSON fallback steps
- [ ] `docs/README.md` status/artifact/error rows updated
- [ ] Intent/spec linked
- [ ] Pint clean on touched files

**Verification:**
- [ ] Docs reviewed by human
- [ ] `vendor/bin/pint --dirty`
- [ ] `php artisan test`

**Dependencies:** Tasks 1–9  

**Files likely touched:**
- `docs/README.md`
- `docs/deploy-checklist.md`
- `docs/deploy-hestia.md`
- `.env.example` (if anything missed)

**Estimated scope:** S

---

### Checkpoint: Complete

- [ ] Spec success criteria 1–7 satisfied
- [ ] Full test suite green
- [ ] Ready for human review / staging drill (kill SIS URL, confirm cache→stale→JSON)
