<?php

namespace Tests\Feature;

use App\Contracts\StudentDirectory;
use App\Exceptions\DomainException;
use App\Models\SystemSetting;
use App\Services\Students\StudentDirectoryJsonFallback;
use App\Services\Students\StudentIdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JsonStudentDirectoryFallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        config([
            'services.student_directory.driver' => 'http',
            'services.student_directory.base_url' => '',
            'services.student_directory.token' => '',
            'services.student_directory.timeout' => 3,
        ]);

        $this->app->forgetInstance(StudentDirectory::class);
    }

    public function test_falls_back_to_json_when_sis_unavailable_and_enabled(): void
    {
        $this->storeJsonFile([
            [
                'student_code' => '65019999',
                'eligible' => true,
                'name' => 'Backup Student',
                'faculty_code' => 'ENG',
                'major_code' => 'CPE',
                'study_year' => 2,
            ],
        ]);

        app(StudentDirectoryJsonFallback::class)->enable();

        $user = app(StudentIdentityService::class)->resolve('65019999', 'Form Name');

        $this->assertSame('65019999', $user->student_code);
        $this->assertSame('Form Name', $user->name);
        $this->assertSame('ENG', $user->studentProfile->faculty_code);
    }

    public function test_json_miss_is_not_found_not_unavailable(): void
    {
        $this->storeJsonFile([
            ['student_code' => '65019999', 'eligible' => true, 'name' => 'Backup'],
        ]);
        app(StudentDirectoryJsonFallback::class)->enable();

        try {
            app(StudentIdentityService::class)->resolve('00000000', 'A');
            $this->fail('Expected DomainException');
        } catch (DomainException $e) {
            $this->assertSame('STUDENT_NOT_FOUND', $e->errorCode);
        }
    }

    public function test_does_not_use_json_when_fallback_disabled(): void
    {
        $this->storeJsonFile([
            ['student_code' => '65019999', 'eligible' => true, 'name' => 'Backup'],
        ]);

        try {
            app(StudentIdentityService::class)->resolve('65019999', 'A');
            $this->fail('Expected DomainException');
        } catch (DomainException $e) {
            $this->assertSame('STUDENT_DIRECTORY_UNAVAILABLE', $e->errorCode);
        }
    }

    public function test_http_success_skips_json_even_when_enabled(): void
    {
        config([
            'services.student_directory.base_url' => 'https://sis.example.test/api',
            'services.student_directory.token' => 'test-token',
        ]);
        $this->app->forgetInstance(StudentDirectory::class);

        Http::fake([
            'sis.example.test/api/get_user/*' => Http::response([
                'code' => '65018888',
                'status' => 'active',
                'prefix_th' => 'นาย',
                'first_name_th' => 'สด',
                'last_name_th' => 'จากซิส',
                'faculty_id' => 'ENG',
                'department_id' => 'CPE',
                'study_year' => 1,
            ], 200),
        ]);

        $this->storeJsonFile([
            ['student_code' => '65018888', 'eligible' => true, 'faculty_code' => 'WRONG'],
        ]);
        app(StudentDirectoryJsonFallback::class)->enable();

        $user = app(StudentIdentityService::class)->resolve('65018888', 'Live Name');

        $this->assertSame('ENG', $user->studentProfile->faculty_code);
    }

    public function test_cannot_enable_without_file(): void
    {
        try {
            app(StudentDirectoryJsonFallback::class)->enable();
            $this->fail('Expected DomainException');
        } catch (DomainException $e) {
            $this->assertSame('VALIDATION_FAILED', $e->errorCode);
        }

        $this->assertFalse(SystemSetting::getBool(StudentDirectoryJsonFallback::SETTING_ENABLED));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function storeJsonFile(array $rows): void
    {
        Storage::disk('local')->put(
            StudentDirectoryJsonFallback::RELATIVE_PATH,
            json_encode($rows, JSON_UNESCAPED_UNICODE),
        );

        SystemSetting::setValue(StudentDirectoryJsonFallback::SETTING_RECORD_COUNT, (string) count($rows));
        SystemSetting::setValue(StudentDirectoryJsonFallback::SETTING_UPLOADED_AT, now()->toIso8601String());
    }
}
