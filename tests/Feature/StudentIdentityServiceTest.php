<?php

namespace Tests\Feature;

use App\Contracts\StudentDirectory;
use App\Exceptions\DomainException;
use App\Services\Students\FakeStudentDirectory;
use App\Services\Students\StudentIdentityService;
use App\Services\Students\StudentRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentIdentityServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_upserts_user_and_profile_from_directory_and_form(): void
    {
        $directory = new FakeStudentDirectory([
            new StudentRecord(
                studentCode: '65010001',
                eligible: true,
                displayName: 'API Name',
                facultyCode: 'ENG',
                majorCode: 'CPE',
                studyYear: 2,
            ),
        ]);
        $this->app->instance(StudentDirectory::class, $directory);

        $user = app(StudentIdentityService::class)->resolve(
            studentCode: '65010001',
            name: 'Form Name',
        );

        $this->assertSame('65010001', $user->student_code);
        $this->assertSame('Form Name', $user->name);
        $this->assertNull($user->phone);
        $this->assertNull($user->password);
        $this->assertTrue($user->isEligibleStudent());
        $this->assertSame('ENG', $user->studentProfile->faculty_code);
        $this->assertSame('CPE', $user->studentProfile->major_code);
        $this->assertSame(2, $user->studentProfile->study_year);
    }

    public function test_rejects_unknown_student_code(): void
    {
        $this->app->instance(StudentDirectory::class, new FakeStudentDirectory([]));

        try {
            app(StudentIdentityService::class)->resolve('99999999', 'A');
            $this->fail('Expected DomainException');
        } catch (DomainException $e) {
            $this->assertSame('STUDENT_NOT_FOUND', $e->errorCode);
        }
    }

    public function test_rejects_ineligible_student(): void
    {
        $this->app->instance(StudentDirectory::class, new FakeStudentDirectory([
            new StudentRecord(studentCode: '65010002', eligible: false),
        ]));

        try {
            app(StudentIdentityService::class)->resolve('65010002', 'A');
            $this->fail('Expected DomainException');
        } catch (DomainException $e) {
            $this->assertSame('STUDENT_NOT_ELIGIBLE', $e->errorCode);
        }
    }

    public function test_updates_existing_user_by_student_code(): void
    {
        $directory = new FakeStudentDirectory([
            new StudentRecord(studentCode: '65010001', eligible: true, facultyCode: 'ENG'),
        ]);
        $this->app->instance(StudentDirectory::class, $directory);

        $first = app(StudentIdentityService::class)->resolve('65010001', 'Old');
        $second = app(StudentIdentityService::class)->resolve('65010001', 'New');

        $this->assertSame($first->id, $second->id);
        $this->assertSame('New', $second->name);
        $this->assertSame(1, \App\Models\User::query()->count());
    }

    public function test_find_by_student_code(): void
    {
        $directory = new FakeStudentDirectory([
            new StudentRecord(studentCode: '65010001', eligible: true),
        ]);
        $this->app->instance(StudentDirectory::class, $directory);

        app(StudentIdentityService::class)->resolve('65010001', 'สมชาย');

        $found = app(StudentIdentityService::class)->findByStudentCode('65010001');
        $this->assertNotNull($found);
        $this->assertSame('สมชาย', $found->name);

        $this->assertNull(app(StudentIdentityService::class)->findByStudentCode('99999999'));
    }
}
