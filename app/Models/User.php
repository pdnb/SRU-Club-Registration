<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name',
    'email',
    'student_code',
    'phone',
    'password',
    'auth_provider',
    'external_subject',
    'is_active',
    'last_login_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function registrationIntents(): HasMany
    {
        return $this->hasMany(RegistrationIntent::class);
    }

    public function clubs(): BelongsToMany
    {
        return $this->belongsToMany(Club::class)->withPivot('title')->withTimestamps();
    }

    public function hasRole(string $role): bool
    {
        $this->loadMissing('roles');

        return $this->roles->contains('name', $role);
    }

    public function hasPermission(string $permission): bool
    {
        $this->loadMissing('roles.permissions');

        foreach ($this->roles as $role) {
            if ($role->name === 'admin') {
                return true;
            }

            if ($role->permissions->contains('name', $permission)) {
                return true;
            }
        }

        return false;
    }

    public function canPrintClubQr(Club $club): bool
    {
        if (! $this->hasPermission('clubs.print_qr')) {
            return false;
        }

        if ($this->hasRole('admin') || $this->hasRole('staff')) {
            return true;
        }

        return $this->clubs()->where('clubs.id', $club->id)->exists();
    }

    public function canManageClubInviteCodes(Club $club): bool
    {
        if (! $this->hasPermission('clubs.manage_invite_codes')) {
            return false;
        }

        if ($this->hasRole('admin') || $this->hasRole('staff') || $this->hasPermission('clubs.manage')) {
            return true;
        }

        return $this->clubs()->where('clubs.id', $club->id)->exists();
    }

    public function canViewClubMembers(Club $club): bool
    {
        if (! $this->hasPermission('clubs.view_members')) {
            return false;
        }

        if ($this->hasRole('admin') || $this->hasRole('staff') || $this->hasPermission('clubs.manage')) {
            return true;
        }

        return $this->clubs()->where('clubs.id', $club->id)->exists();
    }

    public function canViewClubWaitlist(Club $club): bool
    {
        if (! $this->hasPermission('waitlist.view_own_club') && ! $this->hasPermission('waitlist.manage')) {
            return false;
        }

        if ($this->hasRole('admin') || $this->hasRole('staff') || $this->hasPermission('waitlist.manage')) {
            return true;
        }

        return $this->clubs()->where('clubs.id', $club->id)->exists();
    }

    public function canAccessOfficerTools(): bool
    {
        return $this->hasPermission('clubs.view_members')
            || $this->hasPermission('waitlist.view_own_club')
            || $this->hasPermission('reports.export_own_club')
            || $this->hasPermission('clubs.manage_invite_codes');
    }

    public function canAccessStaffConsole(): bool
    {
        return $this->hasPermission('rounds.manage')
            || $this->hasPermission('quotas.manage')
            || $this->hasPermission('metrics.view')
            || $this->hasPermission('clubs.manage')
            || $this->hasPermission('academic_years.manage')
            || $this->hasPermission('audit.view')
            || $this->hasPermission('students.view')
            || $this->hasPermission('users.manage')
            || $this->hasPermission('system.manage')
            || $this->canAccessOfficerTools();
    }

    /**
     * Clubs this user may open for member/waitlist tools.
     */
    public function accessibleMemberClubs()
    {
        $query = Club::query();

        if ($this->hasRole('admin') || $this->hasRole('staff') || $this->hasPermission('clubs.manage')) {
            return $query;
        }

        return $query->whereIn('id', $this->clubs()->select('clubs.id'));
    }

    public function isEligibleStudent(): bool
    {
        return $this->studentProfile?->status === 'eligible';
    }
}
