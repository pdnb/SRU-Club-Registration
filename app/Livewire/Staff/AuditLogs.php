<?php

namespace App\Livewire\Staff;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.console')]
#[Title('Audit Logs')]
class AuditLogs extends Component
{
    use WithPagination;

    #[Url]
    public string $action = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPermission('audit.view'), 403);
    }

    public function updatingAction(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $query = AuditLog::query()
            ->with('actor')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($this->action !== '') {
            $query->where('action', 'like', '%'.$this->action.'%');
        }

        return view('livewire.staff.audit-logs', [
            'logs' => $query->paginate(25),
        ]);
    }
}
