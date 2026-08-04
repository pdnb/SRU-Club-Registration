<?php

namespace App\Services\Students;

readonly class StudentRecord
{
    public function __construct(
        public string $studentCode,
        public bool $eligible,
        public ?string $displayName = null,
        public ?string $facultyCode = null,
        public ?string $majorCode = null,
        public ?int $studyYear = null,
    ) {}
}
