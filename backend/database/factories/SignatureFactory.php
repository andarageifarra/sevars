<?php

namespace Database\Factories;

use App\Models\OutgoingLetter;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Signature>
 */
class SignatureFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outgoing_letter_id' => OutgoingLetter::factory(),
            'signer_id' => User::factory(),
            'mode' => Signature::MODE_SEQUENTIAL,
            'sign_order' => 1,
            'status' => Signature::STATUS_PENDING,
        ];
    }
}
