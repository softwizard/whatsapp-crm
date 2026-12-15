<?php

namespace Database\Factories;

use App\Models\MessageTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MessageTemplate> */
class MessageTemplateFactory extends Factory
{
    protected $model = MessageTemplate::class;

    public function definition(): array
    {
        return [
            'name' => 'payment_reminder_'.fake()->unique()->numberBetween(1, 99999),
            'language' => 'en',
            'category' => 'UTILITY',
            'status' => 'APPROVED',
            'body' => 'Hi {{1}}, your payment for {{2}} is due.',
        ];
    }
}
