<?php

namespace Database\Factories;

use App\Models\Disposition;
use App\Models\IncomingLetter;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Disposition>
 */
class DispositionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'incoming_letter_id' => IncomingLetter::factory(),
            'from_user_id' => User::factory(),
            'to_user_id' => User::factory(),
            'instruction' => fake()->sentence(10),
            'status' => Disposition::STATUS_PENDING,
        ];
    }
}
