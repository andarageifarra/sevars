<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database (development only).
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            UserSeeder::class,
            LegacySeedDataCleanupSeeder::class,
            LetterTemplateSeeder::class,
            ArchiveMasterSeeder::class,
            ClassificationCodeSeeder::class,
        ]);
    }
}
