<?php

namespace Database\Factories;

use App\Models\OutgoingLetter;
use App\Models\QrVerification;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<QrVerification>
 */
class QrVerificationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outgoing_letter_id' => OutgoingLetter::factory(),
            'code' => 'SEVARS-'.Str::upper(Str::random(12)),
            'is_active' => false,
        ];
    }
}
