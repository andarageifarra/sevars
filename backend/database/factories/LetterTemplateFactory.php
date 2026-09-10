<?php

namespace Database\Factories;

use App\Models\LetterTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LetterTemplate>
 */
class LetterTemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'category' => fake()->optional()->word(),
            'type' => 'resmi',
            'body' => "Yth. {{nama}},\n\n".fake()->paragraph(),
            'status' => LetterTemplate::STATUS_ACTIVE,
            'created_by' => User::factory(),
        ];
    }
}
