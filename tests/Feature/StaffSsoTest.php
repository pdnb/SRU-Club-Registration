<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Staff\Users;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\SsoUserProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class StaffSsoTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_shows_sso_cta_when_oidc_configured(): void
    {
        config([
            'services.oidc.client_id' => 'test-client',
            'services.oidc.client_secret' => 'test-secret',
            'services.oidc.authorize_url' => 'https://uapp.example.test/oauth/authorize',
            'services.oidc.token_url' => 'https://uapp.example.test/oauth/token',
            'services.oidc.userinfo_url' => 'https://uapp.example.test/api/v2/me',
            'services.auth.local_login_enabled' => true,
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('เข้าสู่ระบบด้วย SSO มหาวิทยาลัย')
            ->assertSee('รหัสผู้ใช้');
    }

    public function test_local_password_form_hidden_when_disabled(): void
    {
        config([
            'services.oidc.client_id' => 'test-client',
            'services.oidc.client_secret' => 'test-secret',
            'services.oidc.authorize_url' => 'https://uapp.example.test/oauth/authorize',
            'services.oidc.token_url' => 'https://uapp.example.test/oauth/token',
            'services.oidc.userinfo_url' => 'https://uapp.example.test/api/v2/me',
            'services.auth.local_login_enabled' => false,
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('เข้าสู่ระบบด้วย SSO มหาวิทยาลัย')
            ->assertDontSee('รหัสผู้ใช้');
    }

    public function test_sso_redirect_uses_authorize_url(): void
    {
        config([
            'services.oidc.client_id' => 'test-client',
            'services.oidc.client_secret' => 'test-secret',
            'services.oidc.redirect' => 'https://app.test/auth/sso/callback',
            'services.oidc.authorize_url' => 'https://uapp.example.test/oauth/authorize',
            'services.oidc.token_url' => 'https://uapp.example.test/oauth/token',
            'services.oidc.userinfo_url' => 'https://uapp.example.test/api/v2/me',
        ]);

        $response = $this->get(route('auth.sso.redirect'));

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertNotNull($location);
        $this->assertStringStartsWith('https://uapp.example.test/oauth/authorize?', $location);
        $this->assertStringContainsString('client_id=test-client', $location);
        $this->assertStringContainsString('redirect_uri=', $location);
    }

    public function test_sso_callback_jits_user_and_lands_on_pending(): void
    {
        $this->mockOidcUser('sub-100', 'newstaff@sru.ac.th', 'New Staff');

        $this->get(route('auth.sso.callback'))
            ->assertRedirect(route('auth.pending'));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'external_subject' => 'sub-100',
            'email' => 'newstaff@sru.ac.th',
            'auth_provider' => 'sso',
        ]);

        $user = User::query()->where('external_subject', 'sub-100')->first();
        $this->assertNotNull($user);
        $this->assertCount(0, $user->roles);
    }

    public function test_sso_callback_finds_existing_by_external_subject(): void
    {
        $user = User::query()->create([
            'name' => 'Existing',
            'email' => 'existing@sru.ac.th',
            'auth_provider' => 'sso',
            'external_subject' => 'sub-200',
            'is_active' => true,
        ]);
        $this->attachRole($user, 'staff', ['metrics.view']);

        $this->mockOidcUser('sub-200', 'existing@sru.ac.th', 'Existing Updated');

        $this->get(route('auth.sso.callback'))
            ->assertRedirect(route('staff.dashboard'));

        $this->assertAuthenticatedAs($user->fresh());
        $this->assertSame('Existing Updated', $user->fresh()->name);
        $this->assertSame(1, User::query()->where('external_subject', 'sub-200')->count());
    }

    public function test_sso_links_existing_local_user_by_email(): void
    {
        $user = User::query()->create([
            'name' => 'Local Admin',
            'email' => 'admin@sru.ac.th',
            'student_code' => 'ADMIN01',
            'password' => Hash::make('password'),
            'auth_provider' => 'local',
            'external_subject' => null,
            'is_active' => true,
        ]);
        $this->attachRole($user, 'admin', ['metrics.view', 'users.manage']);

        $this->mockOidcUser('sub-admin', 'admin@sru.ac.th', 'Local Admin');

        $this->get(route('auth.sso.callback'))
            ->assertRedirect(route('staff.dashboard'));

        $user->refresh();
        $this->assertSame('sub-admin', $user->external_subject);
        $this->assertSame('sso', $user->auth_provider);
        $this->assertSame(1, User::query()->where('email', 'admin@sru.ac.th')->count());
    }

    public function test_inactive_sso_user_is_rejected(): void
    {
        User::query()->create([
            'name' => 'Inactive',
            'email' => 'inactive@sru.ac.th',
            'auth_provider' => 'sso',
            'external_subject' => 'sub-inactive',
            'is_active' => false,
        ]);

        $this->mockOidcUser('sub-inactive', 'inactive@sru.ac.th', 'Inactive');

        $this->get(route('auth.sso.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('sso');

        $this->assertGuest();
    }

    public function test_pending_user_cannot_access_staff_routes(): void
    {
        $user = User::query()->create([
            'name' => 'Pending',
            'email' => 'pending@sru.ac.th',
            'auth_provider' => 'sso',
            'external_subject' => 'sub-pending',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('staff.dashboard'))
            ->assertRedirect(route('auth.pending'));
    }

    public function test_admin_can_assign_and_remove_roles(): void
    {
        $admin = $this->makeUser('admin', ['users.manage', 'metrics.view']);
        $pending = User::query()->create([
            'name' => 'Pending Officer',
            'email' => 'officer@sru.ac.th',
            'auth_provider' => 'sso',
            'external_subject' => 'sub-officer',
            'is_active' => true,
        ]);
        Role::query()->firstOrCreate(['name' => 'club_officer'], ['label' => 'Club Officer']);

        $this->actingAs($admin);

        Livewire::test(Users::class)
            ->assertSee('Pending Officer')
            ->call('assignRole', $pending->id, 'club_officer')
            ->assertHasNoErrors();

        $this->assertTrue($pending->fresh()->hasRole('club_officer'));

        Livewire::test(Users::class)
            ->set('filter', 'active')
            ->call('removeRole', $pending->id, 'club_officer')
            ->assertHasNoErrors();

        $this->assertFalse($pending->fresh()->hasRole('club_officer'));
    }

    public function test_users_page_requires_permission(): void
    {
        $staff = $this->makeUser('staff', ['metrics.view']);

        $this->actingAs($staff)
            ->get(route('staff.users'))
            ->assertForbidden();
    }

    public function test_local_login_still_works_when_enabled(): void
    {
        config(['services.auth.local_login_enabled' => true]);

        $user = $this->makeUser('staff', ['metrics.view']);
        $user->forceFill([
            'student_code' => 'STAFF01',
            'password' => Hash::make('password'),
        ])->save();

        Livewire::test(Login::class)
            ->set('student_code', 'STAFF01')
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('staff.dashboard'));
    }

    public function test_provisioner_requires_subject(): void
    {
        $this->expectException(ValidationException::class);

        app(SsoUserProvisioner::class)->findOrCreateFromOidc(null, 'a@b.c', 'Name');
    }

    /**
     * @param  list<string>  $permissions
     */
    private function makeUser(string $roleName, array $permissions): User
    {
        $user = User::query()->create([
            'name' => ucfirst($roleName).' '.uniqid(),
            'email' => $roleName.uniqid().'@example.ac.th',
            'student_code' => substr($roleName, 0, 4).uniqid(),
            'password' => Hash::make('password'),
            'auth_provider' => 'local',
            'is_active' => true,
        ]);

        return $this->attachRole($user, $roleName, $permissions);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function attachRole(User $user, string $roleName, array $permissions): User
    {
        $role = Role::query()->firstOrCreate(
            ['name' => $roleName],
            ['label' => ucfirst($roleName)]
        );

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user->fresh(['roles.permissions']);
    }

    private function mockOidcUser(string $id, string $email, string $name): void
    {
        $socialiteUser = Mockery::mock(SocialiteUserContract::class);
        $socialiteUser->shouldReceive('getId')->andReturn($id);
        $socialiteUser->shouldReceive('getEmail')->andReturn($email);
        $socialiteUser->shouldReceive('getName')->andReturn($name);

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andReturn($socialiteUser);
        $provider->shouldReceive('redirect')->andReturn(redirect('https://idp.example.test/authorize'));

        Socialite::shouldReceive('driver')->with('oidc')->andReturn($provider);
    }
}
