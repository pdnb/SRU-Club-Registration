<?php

namespace App\Services\Students;

use App\Contracts\StudentDirectory;
use App\Exceptions\DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class HttpStudentDirectory implements StudentDirectory
{
    public function findByStudentCode(string $studentCode): ?StudentRecord
    {
        $baseUrl = rtrim((string) config('services.student_directory.base_url'), '/');
        $token = (string) config('services.student_directory.token', '');
        $timeout = (float) config('services.student_directory.timeout', 3);

        if ($baseUrl === '' || $token === '') {
            throw new DomainException('STUDENT_DIRECTORY_UNAVAILABLE', 'บริการตรวจสอบรหัสนักศึกษายังไม่ได้ตั้งค่า', 503);
        }

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withToken((string) config('services.student_directory.token', ''))
                ->get($baseUrl.'/get_user/'.urlencode($studentCode).'?api_token='.urlencode($token));
        } catch (ConnectionException $e) {
            throw new DomainException('STUDENT_DIRECTORY_UNAVAILABLE', 'ไม่สามารถติดต่อบริการตรวจสอบรหัสนักศึกษาได้', 503, previous: $e);
        }

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new DomainException('STUDENT_DIRECTORY_UNAVAILABLE', 'บริการตรวจสอบรหัสนักศึกษาตอบกลับผิดพลาด', 503);
        }

        $data = $response->json();

        if (! is_array($data) || empty($data['code'])) {
            throw new DomainException('STUDENT_DIRECTORY_UNAVAILABLE', 'บริการตรวจสอบรหัสนักศึกษาตอบกลับผิดรูปแบบ', 503);
        }

        return new StudentRecord(
            studentCode: (string) $data['code'],
            eligible: ((string) ($data['status'] ?? '')) === 'active',
            displayName: $this->resolveDisplayName($data),
            facultyCode: $this->nullableString($data['faculty_id'] ?? null),
            majorCode: $this->nullableString($data['department_id'] ?? null),
            studyYear: isset($data['study_year']) ? (int) $data['study_year'] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveDisplayName(array $data): ?string
    {
        $thai = $this->joinNameParts(
            $data['prefix_th'] ?? null,
            $data['first_name_th'] ?? null,
            $data['last_name_th'] ?? null,
        );

        if ($thai !== null) {
            return $thai;
        }

        return $this->joinNameParts(
            $data['prefix_en'] ?? null,
            $data['first_name_en'] ?? null,
            $data['last_name_en'] ?? null,
        );
    }

    private function joinNameParts(mixed ...$parts): ?string
    {
        $cleaned = [];

        foreach ($parts as $part) {
            $value = $this->nullableString($part);

            if ($value !== null) {
                $cleaned[] = $value;
            }
        }

        if ($cleaned === []) {
            return null;
        }

        return implode(' ', $cleaned);
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '' || $value === '-') {
            return null;
        }

        return $value;
    }
}
