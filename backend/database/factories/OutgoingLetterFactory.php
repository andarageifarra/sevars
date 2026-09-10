<?php

namespace Database\Factories;

use App\Models\OutgoingLetter;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutgoingLetter>
 */
class OutgoingLetterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'registration_number' => 'OUT-'.fake()->unique()->numerify('######'),
            'subject' => fake()->sentence(6),
            'content' => fake()->paragraphs(2, true),
            'priority' => 'normal',
            'status' => OutgoingLetter::STATUS_DRAFT,
            'created_by' => User::factory(),
        ];
    }
}
