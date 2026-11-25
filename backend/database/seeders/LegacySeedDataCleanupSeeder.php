<?php

namespace Database\Seeders;

use App\Models\IncomingLetter;
use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use Illuminate\Database\Seeder;

class LegacySeedDataCleanupSeeder extends Seeder
{
    public function run(): void
    {
        IncomingLetter::query()
            ->whereIn('registration_number', ['SEED-REG-0001', 'SEED-REG-0002'])
            ->delete();

        OutgoingLetter::query()
            ->where('registration_number', 'SEED-OUT-0001')
            ->delete();

        LetterTemplate::query()
            ->where('name', 'TEST-QA Template Surat')
            ->where('status', LetterTemplate::STATUS_INACTIVE)
            ->whereDoesntHave('outgoingLetters')
            ->delete();
    }
}
