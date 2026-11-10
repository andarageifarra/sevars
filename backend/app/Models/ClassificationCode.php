<?php

namespace App\Models;

use Database\Factories\ClassificationCodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassificationCode extends Model
{
    /** @use HasFactory<ClassificationCodeFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'parent_id',
        'code',
        'title',
        'description',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<ClassificationCode, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<ClassificationCode, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<ClassificationCode, $this>
     */
    public function activeChildren(): HasMany
    {
        return $this->children()->where('is_active', true);
    }

    /**
     * @return list<int>
     */
    public function descendantIds(bool $includeSelf = true): array
    {
        $ids = $includeSelf ? [$this->id] : [];
        $parents = [$this->id];
        $visited = [$this->id => true];

        while ($parents !== []) {
            $children = self::query()
                ->whereIn('parent_id', $parents)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $parents = [];

            foreach ($children as $childId) {
                if (isset($visited[$childId])) {
                    continue;
                }
                $visited[$childId] = true;
                $ids[] = $childId;
                $parents[] = $childId;
            }
        }

        return $ids;
    }

    /**
     * @return HasMany<Archive, $this>
     */
    public function archives(): HasMany
    {
        return $this->hasMany(Archive::class);
    }

    /**
     * @return HasMany<Retention, $this>
     */
    public function retentions(): HasMany
    {
        return $this->hasMany(Retention::class);
    }
}
