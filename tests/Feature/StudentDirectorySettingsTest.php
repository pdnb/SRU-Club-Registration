<?php

namespace Tests\Feature;

use App\Livewire\Staff\StudentDirectorySettings;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Students\StudentDirectoryJsonFallback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class StudentDirectorySettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_requires_system_manage_permission(): void
    {
        $user = $this->makeUser('staff', ['users.manage']);

        $this->actingAs($user)
            ->get(route('staff.system.student-directory'))
            ->assertForbidden();
    }

    public function test_admin_can_upload_enable_and_disable(): void
    {
        $admin = $this->makeUser('admin', ['system.manage']);

        $json = json_encode([
            [
                'student_code' => '65010001',
                'eligible' => true,
                'name' => 'Demo',
                'faculty_code' => 'ENG',
                'major_code' => 'CPE',
                'study_year' => 2,
            ],
        ], JSON_UNESCAPED_UNICODE);

        $file = UploadedFile::fake()->createWithContent('students.json', $json);

        Livewire::actingAs($admin)
            ->test(StudentDirectorySettings::class)
            ->set('upload', $file)
            ->call('saveUpload')
            ->assertHasNoErrors()
            ->call('enableFallback')
            ->assertSee('เปิด JSON fallback', false)
            ->call('disableFallback')
            ->assertSee('ปิด JSON fallback', false);

        $this->assertTrue(Storage::disk('local')->exists(StudentDirectoryJsonFallback::RELATIVE_PATH));
        $this->assertFalse(app(StudentDirectoryJsonFallback::class)->isEnabled());
        $this->assertSame(1, app(StudentDirectoryJsonFallback::class)->recordCount());
    }

    public function test_rejects_invalid_json_upload(): void
    {
        $admin = $this->makeUser('admin', ['system.manage']);
        $file = UploadedFile::fake()->createWithContent('students.json', '{not-json');

        Livewire::actingAs($admin)
            ->test(StudentDirectorySettings::class)
            ->set('upload', $file)
            ->call('saveUpload')
            ->assertHasErrors('upload');

        $this->assertFalse(Storage::disk('local')->exists(StudentDirectoryJsonFallback::RELATIVE_PATH));
    }

    public function test_guest_banner_when_fallback_enabled(): void
    {
        Storage::disk('local')->put(
            StudentDirectoryJsonFallback::RELATIVE_PATH,
            json_encode([['student_code' => '65010001', 'eligible' => true]], JSON_UNESCAPED_UNICODE),
        );
        app(StudentDirectoryJsonFallback::class)->enable();

        $this->get(route('my-registration'))
            ->assertOk()
            ->assertSee('กำลังใช้รายชื่อนักศึกษาสำรอง', false);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function makeUser(string $roleName, array $permissions): User
    {
        $role = Role::query()->firstOrCreate(
            ['name' => $roleName],
            ['label' => str_replace('_', ' ', ucfirst($roleName))],
        );

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['label' => $name],
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user = User::query()->create([
            'name' => ucfirst($roleName).' User',
            'email' => $roleName.uniqid().'@example.test',
            'password' => null,
            'auth_provider' => 'sso',
            'is_active' => true,
        ]);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user->fresh(['roles.permissions']);
    }
}
