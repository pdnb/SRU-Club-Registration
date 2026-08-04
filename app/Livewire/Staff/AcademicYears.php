<?php

namespace App\Livewire\Staff;

use App\Models\AcademicYear;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.console')]
#[Title('จัดการปีการศึกษา')]
class AcademicYears extends Component
{
    public string $newCode = '';

    public string $newName = '';

    public bool $newIsActive = false;

    /** @var array<int, array{code: string, name: string, is_active: bool}> */
    public array $edits = [];

    public ?string $flashMessage = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPermission('academic_years.manage'), 403);
        $this->reloadEdits();
    }

    public function createYear(AuditLogger $audit): void
    {
        $user = Auth::user();
        abort_unless($user?->hasPermission('academic_years.manage'), 403);

        $data = $this->validate([
            'newCode' => ['required', 'string', 'max:16', 'alpha_dash', 'unique:academic_years,code'],
            'newName' => ['required', 'string', 'max:255'],
            'newIsActive' => ['boolean'],
        ]);

        if ($data['newIsActive']) {
            AcademicYear::query()->where('is_active', true)->update(['is_active' => false]);
        }

        $year = AcademicYear::query()->create([
            'code' => $data['newCode'],
            'name' => $data['newName'],
            'is_active' => (bool) $data['newIsActive'],
        ]);

        $audit->log($user, 'academic_year.created', $year, [
            'code' => $year->code,
            'is_active' => $year->is_active,
        ]);

        $this->newCode = '';
        $this->newName = '';
        $this->newIsActive = false;
        $this->resetValidation(['newCode', 'newName']);
        $this->reloadEdits();
        $this->flashMessage = $year->name.' สร้างแล้ว';
    }

    public function saveYear(int $yearId, AuditLogger $audit): void
    {
        $user = Auth::user();
        abort_unless($user?->hasPermission('academic_years.manage'), 403);

        $year = AcademicYear::query()->findOrFail($yearId);
        $edit = $this->edits[$yearId] ?? null;
        abort_unless(is_array($edit), 404);

        $validated = validator($edit, [
            'code' => [
                'required',
                'string',
                'max:16',
                'alpha_dash',
                Rule::unique('academic_years', 'code')->ignore($year->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ])->validate();

        $before = $year->only(['code', 'name', 'is_active']);

        if ($validated['is_active'] && ! $year->is_active) {
            AcademicYear::query()->where('is_active', true)->where('id', '!=', $year->id)->update(['is_active' => false]);
        }

        $year->update([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'is_active' => (bool) $validated['is_active'],
        ]);

        $audit->log($user, 'academic_year.updated', $year, [
            'before' => $before,
            'after' => $year->fresh()->only(['code', 'name', 'is_active']),
        ]);

        $this->reloadEdits();
        $this->flashMessage = $year->name.' บันทึกแล้ว';
    }

    public function render()
    {
        $years = AcademicYear::query()->orderByDesc('code')->get();

        return view('livewire.staff.academic-years', [
            'years' => $years,
        ]);
    }

    private function reloadEdits(): void
    {
        $this->edits = [];

        foreach (AcademicYear::query()->orderByDesc('code')->get() as $year) {
            $this->edits[$year->id] = [
                'code' => $year->code,
                'name' => $year->name,
                'is_active' => (bool) $year->is_active,
            ];
        }
    }
}
