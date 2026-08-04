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

    public function resolve(string $studentCode, string $name, string $phone): User
    {
        $studentCode = trim($studentCode);
        $name = trim($name);
        $phone = self::normalizePhone($phone);

        if ($studentCode === '' || $name === '' || $phone === '') {
            throw new DomainException('VALIDATION_FAILED', 'กรุณากรอกรหัสนักศึกษา ชื่อ-นามสกุล และเบอร์โทรศัพท์', 422);
        }

        $record = $this->directory->findByStudentCode($studentCode);

        if ($record === null) {
            throw new DomainException('STUDENT_NOT_FOUND', 'ไม่พบรหัสนักศึกษา', 404);
        }

        if (! $record->eligible) {
            throw new DomainException('STUDENT_NOT_ELIGIBLE', 'สถานะนักศึกษาไม่สามารถสมัครได้', 403);
        }

        return DB::transaction(function () use ($record, $name, $phone) {
            $user = User::query()->where('student_code', $record->studentCode)->first();

            if ($user === null) {
                $user = User::query()->create([
                    'name' => $name,
                    'student_code' => $record->studentCode,
                    'phone' => $phone,
                    'password' => null,
                    'auth_provider' => 'student_code',
                    'is_active' => true,
                ]);
            } else {
                $user->forceFill([
                    'name' => $name,
                    'phone' => $phone,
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

    public function findByStudentCodeAndPhone(string $studentCode, string $phone): ?User
    {
        $studentCode = trim($studentCode);
        $phone = self::normalizePhone($phone);

        if ($studentCode === '' || $phone === '') {
            return null;
        }

        $user = User::query()
            ->where('student_code', $studentCode)
            ->where('phone', $phone)
            ->with('studentProfile')
            ->first();

        return $user;
    }

    public static function normalizePhone(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? '';
    }
}
