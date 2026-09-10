<?php

namespace Database\Factories;

use App\Models\Archive;
use App\Models\IncomingLetter;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Archive>
 */
class ArchiveFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'archivable_type' => IncomingLetter::class,
            'archivable_id' => IncomingLetter::factory(),
            'archived_at' => now(),
            'archived_by' => User::factory(),
        ];
    }
}
