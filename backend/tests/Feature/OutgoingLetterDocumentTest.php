<?php

namespace Tests\Feature;

use App\Models\OutgoingLetter;
use App\Models\QrVerification;
use App\Services\OutgoingLetterDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OutgoingLetterDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_final_pdf_is_generated_with_backend_logo_asset(): void
    {
        Storage::fake('local');
        $letter = OutgoingLetter::factory()->create([
            'letter_number' => '421/12/SMK11/X/2026',
            'issued_at' => now(),
        ]);
        QrVerification::forceCreate([
            'outgoing_letter_id' => $letter->id,
            'code' => 'SEVARS-TESTCODE01',
            'is_active' => true,
            'activated_at' => now(),
        ]);

        $path = app(OutgoingLetterDocumentService::class)->ensureStored($letter);

        Storage::disk('local')->assertExists($path);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($path));
    }
}
