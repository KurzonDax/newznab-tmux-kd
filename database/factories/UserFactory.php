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
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<User>
     */
    protected $model = User::class;

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'roles_id' => 1,
            'api_token' => md5(Str::random(32)),
            'grabs' => 0,
            'invites' => 0,
            'notes' => '',
            'movieview' => true,
            'xxxview' => false,
            'musicview' => true,
            'consoleview' => true,
            'bookview' => true,
            'gameview' => true,
            'verified' => true,
            'can_post' => true,
            'rate_limit' => 60,
            'email_verified_at' => now(),
        ];
    }
}
