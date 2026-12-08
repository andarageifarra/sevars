<?php

namespace App\Models;

use App\Policies\OutgoingLetterPolicy;
use Database\Factories\OutgoingLetterFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class OutgoingLetter extends Model
{
    /** @use HasFactory<OutgoingLetterFactory> */
    use HasFactory;

    // Template → Draft → Review → (Persetujuan/Issue/Signature/Arsip: Phase 7+).
    public const STATUS_DRAFT = 'draft';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_REVIEWED = 'reviewed';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_SIGNED = 'signed';

    public const STATUS_ARCHIVED = 'archived';

    /**
     * @return string[]
     */
    public static function allowedStatuses(): array
    {
        return [
            self::STATUS_DRAFT,
            self::STATUS_IN_REVIEW,
            self::STATUS_REVIEWED,
            self::STATUS_APPROVED,
            self::STATUS_REJECTED,
            self::STATUS_ISSUED,
            self::STATUS_SIGNED,
            self::STATUS_ARCHIVED,
        ];
    }

    /**
     * User-controlled fields. Status, snapshot metadata, and audit
     * fields are system-managed through workflow endpoints.
     *
     * @var list<string>
     */
    protected $fillable = [
        'registration_number',
        'agenda_sequence',
        'agenda_year',
        'category_id',
        'classification_code_id',
        'classification_code_snapshot',
        'security_classification',
        'subject',
        'content',
        'introductory_text',
        'closing_text',
        'priority',
        'recipient_name',
        'recipient_position',
        'recipient_institution',
        'recipient_address',
        'recipient_alignment',
        'attachment_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'placeholder_values' => 'array',
            'attachments' => 'array',
            'approved_at' => 'datetime',
            'issued_at' => 'datetime',
            'signed_at' => 'datetime',
            'signed_file_size' => 'integer',
            'agenda_sequence' => 'integer',
            'agenda_year' => 'integer',
            'official_sequence' => 'integer',
            'official_year' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<LetterTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(LetterTemplate::class, 'template_id');
    }

    /**
     * @return BelongsTo<ClassificationCode, $this>
     */
    public function classificationCode(): BelongsTo
    {
        return $this->belongsTo(ClassificationCode::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Kepala Sekolah account that confirmed the electronic signature. */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    /**
     * @return HasMany<OutgoingLetterReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(OutgoingLetterReview::class)->orderByDesc('id');
    }

    /**
     * @return MorphOne<Archive, $this>
     */
    public function archive(): MorphOne
    {
        return $this->morphOne(Archive::class, 'archivable');
    }

    /**
     * @return HasMany<OutgoingLetterApproval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(OutgoingLetterApproval::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<Signature, $this>
     */
    public function signatures(): HasMany
    {
        return $this->hasMany(Signature::class)->orderBy('sign_order')->orderBy('id');
    }

    /**
     * @return HasOne<QrVerification, $this>
     */
    public function qrVerification(): HasOne
    {
        return $this->hasOne(QrVerification::class);
    }

    /**
     * Safety net: deleting a letter removes its archive row so no
     * dangling morph reference survives. (Policies already block
     * deleting archived letters via the API.)
     */
    protected static function booted(): void
    {
        static::deleting(fn (OutgoingLetter $letter) => $letter->archive()->delete());
    }

    /**
     * Role visibility shared by listings, reports, and exports.
     * Kepala Sekolah only sees post-review letters.
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasRole('admin', 'staf_tu')) {
            return;
        }

        $query->whereIn('status', OutgoingLetterPolicy::kepalaVisibleStatuses());
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REJECTED], true);
    }

    public function isSubmittable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REJECTED], true);
    }
}
