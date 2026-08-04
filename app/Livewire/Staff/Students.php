<?php

namespace App\Livewire\Staff;

use App\Models\StudentProfile;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.console')]
#[Title('นักศึกษา')]
class Students extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPermission('students.view'), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $query = StudentProfile::query()
            ->with('user')
            ->orderByDesc('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        if ($this->search !== '') {
            $term = '%'.$this->search.'%';
            $query->whereHas('user', function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('student_code', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        return view('livewire.staff.students', [
            'profiles' => $query->paginate(30),
        ]);
    }
}
