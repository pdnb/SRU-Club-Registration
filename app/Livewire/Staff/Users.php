<?php

namespace App\Livewire\Staff;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.console')]
#[Title('จัดการผู้ใช้')]
class Users extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $filter = 'pending';

    /** @var list<string> */
    public array $assignableRoles = ['admin', 'staff', 'club_officer'];

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPermission('users.manage'), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilter(): void
    {
        $this->resetPage();
    }

    public function assignRole(int $userId, string $roleName): void
    {
        abort_unless(Auth::user()?->hasPermission('users.manage'), 403);

        if (! in_array($roleName, $this->assignableRoles, true)) {
            return;
        }

        $user = User::query()->findOrFail($userId);
        $role = Role::query()->firstOrCreate(
            ['name' => $roleName],
            ['label' => str_replace('_', ' ', ucfirst($roleName))]
        );

        $user->roles()->syncWithoutDetaching([$role->id]);
    }

    public function removeRole(int $userId, string $roleName): void
    {
        abort_unless(Auth::user()?->hasPermission('users.manage'), 403);

        if (! in_array($roleName, $this->assignableRoles, true)) {
            return;
        }

        $actor = Auth::user();
        if ($actor && $actor->id === $userId && $roleName === 'admin') {
            $this->addError('roles', 'ไม่สามารถถอด role admin ของตัวเองได้');

            return;
        }

        $user = User::query()->findOrFail($userId);
        $role = Role::query()->where('name', $roleName)->first();

        if ($role) {
            $user->roles()->detach($role->id);
        }
    }

    public function render()
    {
        $query = User::query()
            ->with('roles')
            ->orderByDesc('id');

        if ($this->filter === 'pending') {
            $query->whereDoesntHave('roles');
        } elseif ($this->filter === 'active') {
            $query->whereHas('roles');
        }

        if ($this->search !== '') {
            $term = '%'.$this->search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('external_subject', 'like', $term)
                    ->orWhere('student_code', 'like', $term);
            });
        }

        return view('livewire.staff.users', [
            'users' => $query->paginate(30),
        ]);
    }
}
