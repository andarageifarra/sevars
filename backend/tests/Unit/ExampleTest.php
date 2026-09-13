<?php

namespace Tests\Unit;

use App\Models\Archive;
use App\Models\Disposition;
use PHPUnit\Framework\TestCase;

class DomainRulesTest extends TestCase
{
    public function test_disposition_requires_stepwise_transition(): void
    {
        $this->assertTrue(Disposition::canTransition('pending', 'in_progress'));
        $this->assertTrue(Disposition::canTransition('in_progress', 'completed'));
        $this->assertFalse(Disposition::canTransition('pending', 'completed'));
        $this->assertFalse(Disposition::canTransition('completed', 'in_progress'));
        $this->assertFalse(Disposition::canTransition('pending', 'pending'));
    }

    public function test_archive_phase_helper(): void
    {
        $archive = new Archive([
            'retention_active_years' => null,
        ]);
        $archive->archived_at = now();
        $archive->expires_at = null;

        $this->assertSame(Archive::PHASE_ACTIVE, $archive->phase());
    }
}
