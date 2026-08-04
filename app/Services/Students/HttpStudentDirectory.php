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
                ->get($baseUrl.'/get_user/'.urlencode($studentCode).'?api_token='.$token);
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

        if (! is_array($data) || empty($data['student_code'])) {
            throw new DomainException('STUDENT_DIRECTORY_UNAVAILABLE', 'บริการตรวจสอบรหัสนักศึกษาตอบกลับผิดรูปแบบ', 503);
        }

        return new StudentRecord(
            studentCode: (string) $data['student_code'],
            eligible: (bool) ($data['eligible'] ?? false),
            displayName: isset($data['name']) ? (string) $data['name'] : null,
            facultyCode: isset($data['faculty_code']) ? (string) $data['faculty_code'] : null,
            majorCode: isset($data['major_code']) ? (string) $data['major_code'] : null,
            studyYear: isset($data['study_year']) ? (int) $data['study_year'] : null,
        );
    }
}
