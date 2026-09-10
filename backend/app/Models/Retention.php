<?php

namespace App\Models;

use Database\Factories\RetentionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Retention extends Model
{
    /** @use HasFactory<RetentionFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    /**
     * @return string[]
     */
    public static function allowedStatuses(): array
    {
        return [self::STATUS_ACTIVE, self::STATUS_INACTIVE];
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'classification_code_id',
        'active_years',
        'inactive_years',
        'status',
        'description',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active_years' => 'integer',
            'inactive_years' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ClassificationCode, $this>
     */
    public function classificationCode(): BelongsTo
    {
        return $this->belongsTo(ClassificationCode::class);
    }

    /**
     * @return HasMany<Archive, $this>
     */
    public function archives(): HasMany
    {
        return $this->hasMany(Archive::class);
    }

    public function totalYears(): int
    {
        return (int) $this->active_years + (int) $this->inactive_years;
    }
}
