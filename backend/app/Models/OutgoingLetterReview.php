<?php

namespace App\Models;

use Database\Factories\OutgoingLetterReviewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutgoingLetterReview extends Model
{
    /** @use HasFactory<OutgoingLetterReviewFactory> */
    use HasFactory;

    public const DECISION_APPROVE = 'approve';

    public const DECISION_REJECT = 'reject';

    /**
     * @return string[]
     */
    public static function allowedDecisions(): array
    {
        return [self::DECISION_APPROVE, self::DECISION_REJECT];
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'decision',
        'note',
    ];

    /**
     * @return BelongsTo<OutgoingLetter, $this>
     */
    public function outgoingLetter(): BelongsTo
    {
        return $this->belongsTo(OutgoingLetter::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
