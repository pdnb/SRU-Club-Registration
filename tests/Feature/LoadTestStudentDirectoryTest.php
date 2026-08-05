<?php

namespace Tests\Feature;

use App\Contracts\StudentDirectory;
use App\Services\Students\LoadTestStudentDirectory;
use RuntimeException;
use Tests\TestCase;

class LoadTestStudentDirectoryTest extends TestCase
{
    public function test_loadtest_driver_accepts_lt_pattern_codes(): void
    {
        config(['services.student_directory.driver' => 'loadtest']);

        $this->app->forgetInstance(StudentDirectory::class);

        $directory = $this->app->make(StudentDirectory::class);

        $this->assertInstanceOf(LoadTestStudentDirectory::class, $directory);

        $record = $directory->findByStudentCode('LT000042');

        $this->assertNotNull($record);
        $this->assertTrue($record->eligible);
        $this->assertSame('LT000042', $record->studentCode);
        $this->assertNull($directory->findByStudentCode('65010001'));
    }

    public function test_loadtest_driver_is_rejected_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['services.student_directory.driver' => 'loadtest']);

        $this->app->forgetInstance(StudentDirectory::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('loadtest is not allowed');

        $this->app->make(StudentDirectory::class);
    }
}
