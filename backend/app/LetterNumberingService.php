<?php

namespace App;

use App\Models\Archive;
use App\Models\LetterNumberCounter;
use App\Models\OutgoingLetter;
use Illuminate\Support\Facades\DB;

class LetterNumberingService
{
    public function nextAgenda(string $direction, int $year): array
    {
        $series = $direction === 'incoming' ? 'agenda-in' : 'agenda-out';
        $counter = $this->nextCounter($series, $year);

        return [
            'sequence' => $counter,
            'year' => $year,
            'number' => sprintf('%s-%d-%04d', $direction === 'incoming' ? 'IN' : 'OUT', $year, $counter),
        ];
    }

    public function previewAgenda(string $direction, int $year): string
    {
        $series = $direction === 'incoming' ? 'agenda-in' : 'agenda-out';
        $next = (int) LetterNumberCounter::query()
            ->where('series', $series)
            ->where('year', $year)
            ->value('last_number') + 1;

        return sprintf('%s-%d-%04d', $direction === 'incoming' ? 'IN' : 'OUT', $year, $next);
    }

    public function previewClassifiedOutgoingAgenda(int $classificationCodeId, string $code): string
    {
        $next = max(
            (int) LetterNumberCounter::query()
                ->where('series', $this->classifiedOutgoingSeries($classificationCodeId))
                ->where('year', 0)
                ->value('last_number'),
            $this->classifiedOutgoingBaseline($classificationCodeId),
        ) + 1;

        return sprintf('%s/%04d', $code, $next);
    }

    /**
     * Allocate a classification-specific outgoing agenda sequence.
     *
     * @return array{sequence: int, number: string}
     */
    public function nextClassifiedOutgoingAgenda(int $classificationCodeId, string $code): array
    {
        $series = $this->classifiedOutgoingSeries($classificationCodeId);
        $baseline = $this->classifiedOutgoingBaseline($classificationCodeId);

        DB::table('letter_number_counters')->insertOrIgnore([
            'series' => $series,
            'year' => 0,
            'last_number' => $baseline,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $counter = LetterNumberCounter::query()
            ->where('series', $series)
            ->where('year', 0)
            ->lockForUpdate()
            ->firstOrFail();

        if ($counter->last_number < $baseline) {
            $counter->last_number = $baseline;
            $counter->save();
        }

        $counter->increment('last_number');
        $sequence = (int) $counter->fresh()->last_number;

        return [
            'sequence' => $sequence,
            'number' => sprintf('%s/%04d', $code, $sequence),
        ];
    }

    public function previewOfficialNumber(string $code, string $security, int $year, int $month): string
    {
        $next = (int) LetterNumberCounter::query()
            ->where('series', 'official-out')
            ->where('year', $year)
            ->value('last_number') + 1;

        return sprintf('%s/%s/%03d-SMKN11BDG/%s/%d', $security, $code, $next, $this->romanMonth($month), $year);
    }

    public function nextOfficialNumber(OutgoingLetter $letter, int $year, int $month): array
    {
        $sequence = $this->nextCounter('official-out', $year);
        $code = $letter->classification_code_snapshot ?? $letter->classificationCode->code;

        return [
            'sequence' => $sequence,
            'year' => $year,
            'number' => sprintf('%s/%s/%03d-SMKN11BDG/%s/%d', $letter->security_classification ?: 'B', $code, $sequence, $this->romanMonth($month), $year),
        ];
    }

    private function nextCounter(string $series, int $year): int
    {
        return DB::transaction(function () use ($series, $year): int {
            DB::table('letter_number_counters')->insertOrIgnore([
                'series' => $series,
                'year' => $year,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $counter = LetterNumberCounter::query()
                ->where('series', $series)
                ->where('year', $year)
                ->lockForUpdate()
                ->firstOrFail();

            $counter->increment('last_number');

            return (int) $counter->fresh()->last_number;
        });
    }

    private function classifiedOutgoingSeries(int $classificationCodeId): string
    {
        return 'agenda-out-class-'.$classificationCodeId;
    }

    private function classifiedOutgoingBaseline(int $classificationCodeId): int
    {
        return max(
            Archive::query()->where('classification_code_id', $classificationCodeId)->count(),
            (int) OutgoingLetter::query()
                ->where('classification_code_id', $classificationCodeId)
                ->max('agenda_sequence'),
        );
    }

    private function romanMonth(int $month): string
    {
        return [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ][$month];
    }
}
