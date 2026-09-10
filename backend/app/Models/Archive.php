<?php

namespace App\Models;

use Database\Factories\ArchiveFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Archive extends Model
{
    /** @use HasFactory<ArchiveFactory> */
    use HasFactory;

    // Date-driven lifecycle phases.
    public const PHASE_ACTIVE = 'active';

    public const PHASE_INACTIVE = 'inactive';

    public const PHASE_EXPIRED = 'expired';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
            'expires_at' => 'date',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function archivable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<ClassificationCode, $this>
     */
    public function classificationCode(): BelongsTo
    {
        return $this->belongsTo(ClassificationCode::class);
    }

    /**
     * @return BelongsTo<Retention, $this>
     */
    public function retention(): BelongsTo
    {
        return $this->belongsTo(Retention::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /**
     * Active → within the active retention window (or unscheduled).
     * Inactive → past the active window but before expiry.
     * Expired → past the total retention schedule.
     */
    public function phase(): string
    {
        $archivedAt = $this->archived_at ?? $this->created_at;

        if ($this->expires_at !== null && now()->greaterThan($this->expires_at->endOfDay())) {
            return self::PHASE_EXPIRED;
        }

        if ($this->retention_active_years !== null && $archivedAt !== null
            && now()->greaterThan($archivedAt->copy()->addYears($this->retention_active_years))) {
            return self::PHASE_INACTIVE;
        }

        return self::PHASE_ACTIVE;
    }
}
