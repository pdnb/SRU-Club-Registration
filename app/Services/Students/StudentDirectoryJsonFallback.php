<?php

namespace App\Services\Students;

use App\Exceptions\DomainException;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class StudentDirectoryJsonFallback
{
    public const SETTING_ENABLED = 'student_directory.json_fallback_enabled';

    public const SETTING_UPLOADED_AT = 'student_directory.json_uploaded_at';

    public const SETTING_RECORD_COUNT = 'student_directory.json_record_count';

    public const SETTING_UPLOADED_BY = 'student_directory.json_uploaded_by';

    public const RELATIVE_PATH = 'student-directory/students.json';

    public function absolutePath(): string
    {
        return Storage::disk('local')->path(self::RELATIVE_PATH);
    }

    public function relativePath(): string
    {
        return self::RELATIVE_PATH;
    }

    public function isEnabled(): bool
    {
        return SystemSetting::getBool(self::SETTING_ENABLED, false);
    }

    public function hasFile(): bool
    {
        return Storage::disk('local')->exists(self::RELATIVE_PATH);
    }

    public function recordCount(): ?int
    {
        $value = SystemSetting::getValue(self::SETTING_RECORD_COUNT);

        return $value === null ? null : (int) $value;
    }

    public function uploadedAt(): ?string
    {
        $value = SystemSetting::getValue(self::SETTING_UPLOADED_AT);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function uploadedByUserId(): ?int
    {
        $value = SystemSetting::getValue(self::SETTING_UPLOADED_BY);

        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * @return array{enabled: bool, has_file: bool, record_count: ?int, uploaded_at: ?string, uploaded_by: ?int}
     */
    public function status(): array
    {
        return [
            'enabled' => $this->isEnabled(),
            'has_file' => $this->hasFile(),
            'record_count' => $this->recordCount(),
            'uploaded_at' => $this->uploadedAt(),
            'uploaded_by' => $this->uploadedByUserId(),
        ];
    }

    public function directory(): ?JsonStudentDirectory
    {
        if (! $this->hasFile()) {
            return null;
        }

        return JsonStudentDirectory::fromFile($this->absolutePath());
    }

    public function storeUpload(UploadedFile $file, User $actor): int
    {
        $contents = $file->get();

        if ($contents === false || $contents === '') {
            throw new InvalidArgumentException('ไฟล์ว่างหรืออ่านไม่ได้');
        }

        $directory = JsonStudentDirectory::fromJsonString($contents);
        $count = $directory->count();

        if ($count === 0) {
            throw new InvalidArgumentException('ไฟล์ต้องมีรายชื่อนักศึกษาอย่างน้อย 1 คน');
        }

        Storage::disk('local')->makeDirectory('student-directory');
        Storage::disk('local')->put(self::RELATIVE_PATH, $contents);

        SystemSetting::setValue(self::SETTING_UPLOADED_AT, now()->toIso8601String());
        SystemSetting::setValue(self::SETTING_RECORD_COUNT, (string) $count);
        SystemSetting::setValue(self::SETTING_UPLOADED_BY, (string) $actor->id);

        return $count;
    }

    public function enable(): void
    {
        if (! $this->hasFile()) {
            throw new DomainException(
                'VALIDATION_FAILED',
                'ต้องอัปโหลดไฟล์ JSON ก่อนเปิดใช้ fallback',
                422,
            );
        }

        // Ensure file still parses before enabling.
        JsonStudentDirectory::fromFile($this->absolutePath());

        SystemSetting::setBool(self::SETTING_ENABLED, true);
    }

    public function disable(): void
    {
        SystemSetting::setBool(self::SETTING_ENABLED, false);
    }
}
