<?php

namespace App\Services\Students;

use App\Contracts\StudentDirectory;

class FakeStudentDirectory implements StudentDirectory
{
    /** @var array<string, StudentRecord> */
    private array $byCode = [];

    /**
     * @param  iterable<StudentRecord>  $records
     */
    public function __construct(iterable $records = [])
    {
        foreach ($records as $record) {
            $this->seed($record);
        }
    }

    public function seed(StudentRecord $record): void
    {
        $this->byCode[$record->studentCode] = $record;
    }

    public function findByStudentCode(string $studentCode): ?StudentRecord
    {
        return $this->byCode[$studentCode] ?? null;
    }
}
