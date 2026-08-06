<?php

namespace App\Livewire\Staff;

use App\Exceptions\DomainException;
use App\Services\Students\StudentDirectoryJsonFallback;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.console')]
#[Title('Student Directory')]
class StudentDirectorySettings extends Component
{
    use WithFileUploads;

    public $upload;

    public ?string $flashMessage = null;

    public ?string $flashTone = 'info';

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPermission('system.manage'), 403);
    }

    public function saveUpload(StudentDirectoryJsonFallback $fallback): void
    {
        abort_unless(Auth::user()?->hasPermission('system.manage'), 403);

        $this->validate([
            'upload' => ['required', 'file', 'max:10240'],
        ], [], [
            'upload' => 'ไฟล์ JSON',
        ]);

        try {
            $count = $fallback->storeUpload($this->upload, Auth::user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'upload' => $e->getMessage(),
            ]);
        }

        $this->reset('upload');
        $this->flashTone = 'info';
        $this->flashMessage = 'อัปโหลดสำเร็จ — '.$count.' รายชื่อ';
    }

    public function enableFallback(StudentDirectoryJsonFallback $fallback): void
    {
        abort_unless(Auth::user()?->hasPermission('system.manage'), 403);

        try {
            $fallback->enable();
        } catch (DomainException $e) {
            $this->flashTone = 'danger';
            $this->flashMessage = $e->getMessage();

            return;
        } catch (InvalidArgumentException $e) {
            $this->flashTone = 'danger';
            $this->flashMessage = $e->getMessage();

            return;
        }

        $this->flashTone = 'info';
        $this->flashMessage = 'เปิด JSON fallback แล้ว — ระบบจะใช้ไฟล์สำรองเมื่อ SIS ไม่พร้อม';
    }

    public function disableFallback(StudentDirectoryJsonFallback $fallback): void
    {
        abort_unless(Auth::user()?->hasPermission('system.manage'), 403);

        $fallback->disable();
        $this->flashTone = 'info';
        $this->flashMessage = 'ปิด JSON fallback แล้ว';
    }

    public function render(StudentDirectoryJsonFallback $fallback)
    {
        return view('livewire.staff.student-directory-settings', [
            'status' => $fallback->status(),
        ]);
    }
}
