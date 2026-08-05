<?php

namespace App\Services\Students;

use App\Contracts\StudentDirectory;

/**
 * Pattern-based directory for staging load tests.
 * Accepts student codes matching LT###### (e.g. LT000001).
 */
class LoadTestStudentDirectory implements StudentDirectory
{
    public const CODE_PATTERN = '/^LT\d{6}$/';

    public function findByStudentCode(string $studentCode): ?StudentRecord
    {
        $studentCode = trim($studentCode);

        if ($studentCode === '' || preg_match(self::CODE_PATTERN, $studentCode) !== 1) {
            return null;
        }

        return new StudentRecord(
            studentCode: $studentCode,
            eligible: true,
            displayName: 'Load Test '.$studentCode,
            facultyCode: 'LT',
            majorCode: 'LOAD',
            studyYear: 1,
        );
    }
}
