<?php

namespace App\Models;

use Database\Factories\IncomingLetterFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class IncomingLetter extends Model
{
    /** @use HasFactory<IncomingLetterFactory> */
    use HasFactory;

    // Lifecycle: Pencatatan → Disposisi → Proses → (Arsip, later phase).
    public const STATUS_REGISTERED = 'registered';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_DISPOSED = 'disposed';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_ARCHIVED = 'archived';

    public const PRIORITY_NORMAL = 'normal';

    public const PRIORITY_IMPORTANT = 'important';

    public const PRIORITY_URGENT = 'urgent';

    /**
     * @return string[]
     */
    public static function allowedStatuses(): array
    {
        return [
            self::STATUS_REGISTERED,
            self::STATUS_VERIFIED,
            self::STATUS_DISPOSED,
            self::STATUS_IN_PROGRESS,
            self::STATUS_COMPLETED,
            self::STATUS_ARCHIVED,
        ];
    }

    /**
     * @return string[]
     */
    public static function allowedPriorities(): array
    {
        return [
            self::PRIORITY_NORMAL,
            self::PRIORITY_IMPORTANT,
            self::PRIORITY_URGENT,
        ];
    }

    /**
     * Values printed as SS/S/R on the incoming control card.
     *
     * @return list<string>
     */
    public static function allowedLetterNatures(): array
    {
        return ['normal', 'very_urgent', 'urgent', 'confidential'];
    }

    /**
     * User-controlled fields. Status and file metadata are system-managed.
     *
     * @var list<string>
     */
    protected $fillable = [
        'registration_number',
        'agenda_sequence',
        'agenda_year',
        'classification_code_id',
        'letter_number',
        'letter_date',
        'received_date',
        'sender',
        'subject',
        'description',
        'priority',
        'letter_nature',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'letter_date' => 'date',
            'received_date' => 'date',
            'agenda_sequence' => 'integer',
            'agenda_year' => 'integer',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Disposition, $this>
     */
    public function dispositions(): HasMany
    {
        return $this->hasMany(Disposition::class)->orderByDesc('id');
    }

    /**
     * @return BelongsTo<ClassificationCode, $this>
     */
    public function classificationCode(): BelongsTo
    {
        return $this->belongsTo(ClassificationCode::class);
    }

    /**
     * Safety net: deleting a letter removes its archive row so no
     * dangling morph reference survives. (Policies already block
     * deleting archived letters via the API.)
     */
    protected static function booted(): void
    {
        static::deleting(fn (IncomingLetter $letter) => $letter->archive()->delete());
    }

    /**
     * @return MorphOne<Archive, $this>
     */
    public function archive(): MorphOne
    {
        return $this->morphOne(Archive::class, 'archivable');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Role visibility shared by listings, reports, and exports.
     * Kepala Sekolah sees verified letters awaiting their disposition,
     * plus letters they have sent or received through the disposition flow.
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasRole('admin', 'staf_tu', 'kepala_tu')) {
            return;
        }

        $query->where(function (Builder $visible) use ($user): void {
            $visible->where('status', self::STATUS_VERIFIED)
                ->orWhereHas('dispositions', fn ($q) => $q
                    ->where('to_user_id', $user->id)
                    ->orWhere('from_user_id', $user->id));
        });
    }

    public function hasFile(): bool
    {
        return $this->file_path !== null;
    }
}
