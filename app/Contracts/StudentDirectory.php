<?php

namespace App\Contracts;

use App\Services\Students\StudentRecord;

interface StudentDirectory
{
    public function findByStudentCode(string $studentCode): ?StudentRecord;
}
