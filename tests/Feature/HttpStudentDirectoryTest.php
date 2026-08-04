<?php

namespace Tests\Feature;

use App\Services\Students\HttpStudentDirectory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HttpStudentDirectoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.student_directory.base_url' => 'https://sis.example.test/api',
            'services.student_directory.token' => 'test-token',
            'services.student_directory.timeout' => 3,
        ]);
    }

    public function test_maps_active_student_payload(): void
    {
        Http::fake([
            'sis.example.test/api/get_user/*' => Http::response($this->samplePayload(), 200),
        ]);

        $record = app(HttpStudentDirectory::class)->findByStudentCode('6807505001035');

        $this->assertNotNull($record);
        $this->assertSame('6807505001035', $record->studentCode);
        $this->assertTrue($record->eligible);
        $this->assertSame('นาย อภิชัย เต๋งจงดี', $record->displayName);
        $this->assertSame('วิทยาลัยสหวิทยาการ เกาะสมุย', $record->facultyCode);
        $this->assertSame('ศิลปะการประกอบอาหารไทยและอาหารนานาชาติ', $record->majorCode);
        $this->assertSame(1, $record->studyYear);
    }

    public function test_marks_non_active_status_ineligible(): void
    {
        Http::fake([
            'sis.example.test/api/get_user/*' => Http::response(
                array_merge($this->samplePayload(), ['status' => 'graduated']),
                200,
            ),
        ]);

        $record = app(HttpStudentDirectory::class)->findByStudentCode('6807505001035');

        $this->assertNotNull($record);
        $this->assertFalse($record->eligible);
    }

    public function test_falls_back_to_english_display_name(): void
    {
        Http::fake([
            'sis.example.test/api/get_user/*' => Http::response(
                array_merge($this->samplePayload(), [
                    'prefix_th' => '-',
                    'first_name_th' => '',
                    'last_name_th' => null,
                ]),
                200,
            ),
        ]);

        $record = app(HttpStudentDirectory::class)->findByStudentCode('6807505001035');

        $this->assertNotNull($record);
        $this->assertSame('Mr. Aphichai Tengjongdee', $record->displayName);
    }

    public function test_returns_null_on_404(): void
    {
        Http::fake([
            'sis.example.test/api/get_user/*' => Http::response(null, 404),
        ]);

        $record = app(HttpStudentDirectory::class)->findByStudentCode('0000000000000');

        $this->assertNull($record);
    }

    /**
     * @return array<string, mixed>
     */
    private function samplePayload(): array
    {
        return [
            'id' => '1195435',
            'code' => '6807505001035',
            'type' => 'student',
            'degree' => 'BACHELOR',
            'prefix_en' => 'Mr.',
            'first_name_en' => 'Aphichai',
            'last_name_en' => 'Tengjongdee',
            'prefix_th' => 'นาย',
            'first_name_th' => 'อภิชัย',
            'last_name_th' => 'เต๋งจงดี',
            'gender' => 'male',
            'faculty_id' => '8',
            'faculty_name_en' => '-',
            'faculty_name_th' => 'วิทยาลัยสหวิทยาการ เกาะสมุย',
            'department_id' => '801',
            'department_name_en' => '-',
            'department_name_th' => 'ศิลปะการประกอบอาหารไทยและอาหารนานาชาติ',
            'study_year' => 1,
            'nickname' => '-',
            'email' => '6807505001035@student.sru.ac.th',
            'status' => 'active',
            'nationality' => 'THAI',
            'picture' => 'https://reg.sru.ac.th/registrar/getstudentimageftp.asp?id=6807505001035',
            'picture_base64' => '',
            'birth_date' => '2006-09-14',
            'last_updated_at' => '2026-08-04 11:16:11',
            'teach' => [],
            'study' => [],
            'custom1' => null,
            'custom2' => null,
            'custom3' => null,
            'campus_id' => 1,
            'curriculum_id' => '202',
            'username' => '6807505001035',
            'citizen_id' => '1849300071611',
            'passport_id' => '',
        ];
    }
}
