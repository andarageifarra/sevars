<?php

namespace Database\Factories;

use App\Models\IncomingLetter;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IncomingLetter>
 */
class IncomingLetterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'registration_number' => 'REG-'.fake()->unique()->numerify('######'),
            'letter_number' => fake()->numerify('421/###/SMK11/').fake()->randomElement(['I', 'II', 'III']).'/2026',
            'letter_date' => fake()->date(),
            'received_date' => fake()->date(),
            'sender' => fake()->company(),
            'subject' => fake()->sentence(6),
            'description' => fake()->optional()->paragraph(),
            'priority' => fake()->randomElement(IncomingLetter::allowedPriorities()),
            'status' => IncomingLetter::STATUS_REGISTERED,
            'created_by' => User::factory(),
        ];
    }
}
