<?php

namespace Database\Factories;

use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Workspace> */
class WorkspaceFactory extends Factory
{
    protected $model = Workspace::class;

    public function definition(): array
    {
        return ['name' => fake()->company(), 'timezone' => 'UTC'];
    }

    public function connected(): static
    {
        return $this->state(fn () => [
            'waba_id' => (string) fake()->unique()->numerify('1#########'),
            'phone_number_id' => (string) fake()->unique()->numerify('2#########'),
            'display_phone_number' => '+1 555 0100',
            'access_token' => 'test-token',
            'messaging_limit_tier' => 'TIER_1K',
            'whatsapp_connected_at' => now(),
        ]);
    }
}
