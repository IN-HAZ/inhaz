<?php

namespace Database\Factories;

use App\Enums\DriverProfileStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+2126'.fake()->numerify('########'),
            'phone_verified_at' => now(),
            'role' => 'client',
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the user's phone is not verified yet.
     */
    public function unverifiedPhone(): static
    {
        return $this->state(fn (array $attributes) => [
            'phone_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the account has been suspended by an administrator.
     */
    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Indicate that the user is a driver.
     */
    public function driver(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'driver',
        ]);
    }

    /**
     * A driver in driver mode with an APPROVED driver profile — the only kind
     * of user allowed to bid (OfferPolicy::create).
     */
    public function approvedDriver(): static
    {
        return $this->driver()->afterCreating(function (User $user) {
            $user->driverProfile()->firstOrCreate([], [
                'status' => DriverProfileStatus::Approved,
                'approved_at' => now(),
            ]);
        });
    }

    /**
     * Indicate that the user is an administrator.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'admin',
        ]);
    }
}
