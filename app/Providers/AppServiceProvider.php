<?php

namespace App\Providers;

use App\Auth\OidcSocialiteProvider;
use App\Contracts\StudentDirectory;
use App\Models\User;
use App\Services\Students\FakeStudentDirectory;
use App\Services\Students\HttpStudentDirectory;
use App\Services\Students\StudentRecord;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(StudentDirectory::class, function ($app) {
            $driver = config('services.student_directory.driver', 'fake');

            if ($driver === 'http') {
                return $app->make(HttpStudentDirectory::class);
            }

            $directory = new FakeStudentDirectory;

            foreach (config('services.student_directory.fake_students', []) as $row) {
                $directory->seed(new StudentRecord(
                    studentCode: (string) $row['student_code'],
                    eligible: (bool) ($row['eligible'] ?? true),
                    displayName: $row['name'] ?? null,
                    facultyCode: $row['faculty_code'] ?? null,
                    majorCode: $row['major_code'] ?? null,
                    studyYear: isset($row['study_year']) ? (int) $row['study_year'] : null,
                ));
            }

            return $directory;
        });
    }

    public function boot(): void
    {
        Gate::before(function (User $user, string $ability) {
            if ($user->hasPermission($ability)) {
                return true;
            }

            return null;
        });

        $this->app->make(SocialiteFactory::class)->extend('oidc', function ($app) {
            $config = $app['config']['services.oidc'];

            return new OidcSocialiteProvider(
                $app['request'],
                (string) ($config['client_id'] ?? ''),
                (string) ($config['client_secret'] ?? ''),
                (string) ($config['redirect'] ?? ''),
            );
        });
    }
}
