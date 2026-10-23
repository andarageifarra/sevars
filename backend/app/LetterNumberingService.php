<?php

namespace App;

use App\Models\LetterNumberCounter;
use App\Models\OutgoingLetter;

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
        $counter = LetterNumberCounter::query()
            ->where('series', $series)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if ($counter === null) {
            $counter = LetterNumberCounter::query()->create([
                'series' => $series,
                'year' => $year,
                'last_number' => 0,
            ]);
            $counter = LetterNumberCounter::query()->whereKey($counter->id)->lockForUpdate()->firstOrFail();
        }

        $counter->increment('last_number');

        return $counter->fresh()->last_number;
    }

    private function romanMonth(int $month): string
    {
        return [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ][$month];
    }
}
