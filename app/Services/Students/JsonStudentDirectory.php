<?php

namespace App\Services\Students;

use App\Contracts\StudentDirectory;
use App\Exceptions\DomainException;
use InvalidArgumentException;

class JsonStudentDirectory implements StudentDirectory
{
    /** @var array<string, StudentRecord> */
    private array $byCode = [];

    /**
     * @param  iterable<StudentRecord>  $records
     */
    public function __construct(iterable $records = [])
    {
        foreach ($records as $record) {
            $this->byCode[$record->studentCode] = $record;
        }
    }

    public static function fromFile(string $absolutePath): self
    {
        if (! is_file($absolutePath)) {
            throw new DomainException(
                'STUDENT_DIRECTORY_UNAVAILABLE',
                'ไม่พบไฟล์รายชื่อนักศึกษาสำรอง',
                503,
            );
        }

        $raw = file_get_contents($absolutePath);

        if ($raw === false) {
            throw new DomainException(
                'STUDENT_DIRECTORY_UNAVAILABLE',
                'ไม่สามารถอ่านไฟล์รายชื่อนักศึกษาสำรองได้',
                503,
            );
        }

        return self::fromJsonString($raw);
    }

    public static function fromJsonString(string $json): self
    {
        $decoded = json_decode($json, true);

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('ไฟล์ JSON ต้องเป็นอาเรย์ของรายชื่อนักศึกษา');
        }

        if ($decoded !== [] && array_is_list($decoded) === false) {
            throw new InvalidArgumentException('ไฟล์ JSON ต้องเป็นอาเรย์ของรายชื่อนักศึกษา');
        }

        $records = [];

        foreach ($decoded as $index => $row) {
            if (! is_array($row)) {
                throw new InvalidArgumentException('รายการที่ '.($index + 1).' ต้องเป็นออบเจ็กต์');
            }

            $records[] = self::recordFromRow($row, $index + 1);
        }

        return new self($records);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function recordFromRow(array $row, int $line): StudentRecord
    {
        $code = isset($row['student_code']) ? trim((string) $row['student_code']) : '';

        if ($code === '') {
            throw new InvalidArgumentException('รายการที่ '.$line.' ต้องมี student_code');
        }

        $name = $row['name'] ?? $row['display_name'] ?? null;
        $displayName = null;

        if (is_string($name) || is_numeric($name)) {
            $trimmed = trim((string) $name);
            $displayName = $trimmed === '' ? null : $trimmed;
        }

        return new StudentRecord(
            studentCode: $code,
            eligible: (bool) ($row['eligible'] ?? true),
            displayName: $displayName,
            facultyCode: self::nullableString($row['faculty_code'] ?? null),
            majorCode: self::nullableString($row['major_code'] ?? null),
            studyYear: isset($row['study_year']) && $row['study_year'] !== '' && $row['study_year'] !== null
                ? (int) $row['study_year']
                : null,
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    public function findByStudentCode(string $studentCode): ?StudentRecord
    {
        return $this->byCode[$studentCode] ?? null;
    }

    public function count(): int
    {
        return count($this->byCode);
    }
}
