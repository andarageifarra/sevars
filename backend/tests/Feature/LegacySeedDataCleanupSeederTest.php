<?php

namespace Tests\Feature;

use App\Models\IncomingLetter;
use App\Models\OutgoingLetter;
use Database\Seeders\LegacySeedDataCleanupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacySeedDataCleanupSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_cleanup_removes_only_known_legacy_sample_letters(): void
    {
        IncomingLetter::factory()->create(['registration_number' => 'SEED-REG-0001']);
        IncomingLetter::factory()->create(['registration_number' => 'SEED-REG-0002']);
        IncomingLetter::factory()->create(['registration_number' => 'REAL-REG-001']);
        OutgoingLetter::factory()->create(['registration_number' => 'SEED-OUT-0001']);
        OutgoingLetter::factory()->create(['registration_number' => 'REAL-OUT-001']);

        $this->seed(LegacySeedDataCleanupSeeder::class);

        $this->assertDatabaseMissing('incoming_letters', ['registration_number' => 'SEED-REG-0001']);
        $this->assertDatabaseMissing('incoming_letters', ['registration_number' => 'SEED-REG-0002']);
        $this->assertDatabaseHas('incoming_letters', ['registration_number' => 'REAL-REG-001']);
        $this->assertDatabaseMissing('outgoing_letters', ['registration_number' => 'SEED-OUT-0001']);
        $this->assertDatabaseHas('outgoing_letters', ['registration_number' => 'REAL-OUT-001']);
    }
}
