<?php

namespace Database\Factories;

use App\Models\ClassificationCode;
use App\Models\Retention;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Retention>
 */
class RetentionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'classification_code_id' => ClassificationCode::factory(),
            'active_years' => 2,
            'inactive_years' => 3,
            'status' => Retention::STATUS_ACTIVE,
        ];
    }
}
