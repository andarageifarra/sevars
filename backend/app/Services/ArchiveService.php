<?php

namespace App\Services;

use App\Models\Archive;
use App\Models\Retention;
use Illuminate\Database\Eloquent\Model;

class ArchiveService
{
    /**
     * File a letter into the archive. The retention schedule is
     * snapshotted onto the archive row so later rule changes never
     * rewrite history.
     *
     * @param  array<string, mixed>  $meta  validated archival metadata
     */
    public static function archive(Model $letter, int $userId, array $meta): Archive
    {
        $retention = isset($meta['retention_id'])
            ? Retention::find($meta['retention_id'])
            : null;

        $archivedAt = now();

        $archive = new Archive(['notes' => $meta['notes'] ?? null]);
        $archive->archivable()->associate($letter);
        $archive->forceFill([
            'category_id' => $meta['category_id'] ?? $letter->category_id ?? null,
            'classification_code_id' => $meta['classification_code_id'] ?? $letter->classification_code_id ?? null,
            'retention_id' => $retention?->id,
            'retention_active_years' => $retention?->active_years,
            'retention_inactive_years' => $retention?->inactive_years,
            'archived_at' => $archivedAt,
            'expires_at' => $retention !== null
                ? $archivedAt->copy()->addYears($retention->totalYears())->toDateString()
                : null,
            'archived_by' => $userId,
        ])->save();

        return $archive;
    }
}
