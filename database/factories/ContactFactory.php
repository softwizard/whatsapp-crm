<?php

namespace Database\Factories;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Contact> */
class ContactFactory extends Factory
{
    protected $model = Contact::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+44770090'.fake()->unique()->numerify('####'),
            'country_code' => 'GB',
        ];
    }

    public function optedIn(): static
    {
        return $this->state(fn () => ['opted_in_at' => now()->subWeek(), 'opt_in_source' => 'form']);
    }

    public function windowOpen(): static
    {
        return $this->state(fn () => ['last_inbound_at' => now()->subHour()]);
    }
}
