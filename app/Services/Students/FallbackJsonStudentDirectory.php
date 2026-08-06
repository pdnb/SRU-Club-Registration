<?php

namespace App\Services\Students;

use App\Contracts\StudentDirectory;
use App\Exceptions\DomainException;
use Illuminate\Support\Facades\Log;

class FallbackJsonStudentDirectory implements StudentDirectory
{
    public function __construct(
        private readonly StudentDirectory $primary,
        private readonly StudentDirectoryJsonFallback $fallback,
    ) {}

    public function findByStudentCode(string $studentCode): ?StudentRecord
    {
        try {
            return $this->primary->findByStudentCode($studentCode);
        } catch (DomainException $e) {
            if ($e->errorCode !== 'STUDENT_DIRECTORY_UNAVAILABLE') {
                throw $e;
            }

            if (! $this->fallback->isEnabled()) {
                throw $e;
            }

            $json = $this->fallback->directory();

            if ($json === null) {
                throw $e;
            }

            $record = $json->findByStudentCode($studentCode);

            if ($record !== null) {
                Log::info('student_directory.resolve', [
                    'directory_source' => 'json',
                    'student_code' => $studentCode,
                ]);
            }

            return $record;
        }
    }
}
