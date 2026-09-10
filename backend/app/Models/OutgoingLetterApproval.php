<?php

namespace App\Models;

use Database\Factories\OutgoingLetterApprovalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutgoingLetterApproval extends Model
{
    /** @use HasFactory<OutgoingLetterApprovalFactory> */
    use HasFactory;

    public const DECISION_APPROVED = 'approved';

    public const DECISION_REJECTED = 'rejected';

    /**
     * @return string[]
     */
    public static function allowedDecisions(): array
    {
        return [self::DECISION_APPROVED, self::DECISION_REJECTED];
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
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
