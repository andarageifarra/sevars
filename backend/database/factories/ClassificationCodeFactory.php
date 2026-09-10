<?php

namespace Database\Factories;

use App\Models\ClassificationCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassificationCode>
 */
class ClassificationCodeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('??.##'),
            'title' => fake()->words(3, true),
            'description' => fake()->optional()->sentence(),
        ];
    }
}
