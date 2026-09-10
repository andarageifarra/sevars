<?php

namespace Database\Factories;

use App\Models\OutgoingLetter;
use App\Models\OutgoingLetterReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutgoingLetterReview>
 */
class OutgoingLetterReviewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outgoing_letter_id' => OutgoingLetter::factory(),
            'reviewer_id' => User::factory(),
            'decision' => OutgoingLetterReview::DECISION_APPROVE,
            'note' => fake()->optional()->sentence(),
        ];
    }
}
