<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'student_code' => fake()->unique()->numerify('65######'),
            'password' => static::$password ??= Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }
}
