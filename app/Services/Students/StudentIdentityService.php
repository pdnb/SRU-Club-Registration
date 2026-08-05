<?php

namespace App\Services\Students;

use App\Contracts\StudentDirectory;
use App\Exceptions\DomainException;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StudentIdentityService
{
    public function __construct(
        private readonly StudentDirectory $directory,
    ) {}

    public function resolve(string $studentCode, string $name): User
    {
        $studentCode = trim($studentCode);
        $name = trim($name);

        if ($studentCode === '' || $name === '') {
            throw new DomainException('VALIDATION_FAILED', 'กรุณากรอกรหัสนักศึกษาและชื่อ-นามสกุล', 422);
        }

        $record = $this->directory->findByStudentCode($studentCode);

        if ($record === null) {
            throw new DomainException('STUDENT_NOT_FOUND', 'ไม่พบรหัสนักศึกษา', 404);
        }

        if (! $record->eligible) {
            throw new DomainException('STUDENT_NOT_ELIGIBLE', 'สถานะนักศึกษาไม่สามารถสมัครได้', 403);
        }

        return DB::transaction(function () use ($record, $name) {
            $user = User::query()->where('student_code', $record->studentCode)->first();

            if ($user === null) {
                $user = User::query()->create([
                    'name' => $name,
                    'student_code' => $record->studentCode,
                    'password' => null,
                    'auth_provider' => 'student_code',
                    'is_active' => true,
                ]);
            } else {
                $user->forceFill([
                    'name' => $name,
                    'is_active' => true,
                ])->save();
            }

            $profile = $user->studentProfile()->first();
            $profileAttributes = [
                'status' => 'eligible',
                'faculty_code' => $record->facultyCode,
                'major_code' => $record->majorCode,
                'study_year' => $record->studyYear,
                'synced_at' => now(),
            ];

            if ($profile === null) {
                StudentProfile::query()->create([
                    'user_id' => $user->id,
                    ...$profileAttributes,
                ]);
            } else {
                $profile->forceFill($profileAttributes)->save();
            }

            return $user->fresh(['studentProfile']);
        });
    }

    public function findByStudentCode(string $studentCode): ?User
    {
        $studentCode = trim($studentCode);

        if ($studentCode === '') {
            return null;
        }

        return User::query()
            ->where('student_code', $studentCode)
            ->with('studentProfile')
            ->first();
    }
}
