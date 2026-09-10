<?php

namespace Database\Factories;

use App\Models\OutgoingLetter;
use App\Models\OutgoingLetterApproval;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutgoingLetterApproval>
 */
class OutgoingLetterApprovalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outgoing_letter_id' => OutgoingLetter::factory(),
            'approver_id' => User::factory(),
            'decision' => OutgoingLetterApproval::DECISION_APPROVED,
            'note' => fake()->optional()->sentence(),
        ];
    }
}
