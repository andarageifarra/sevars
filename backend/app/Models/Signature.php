<?php

namespace App\Models;

use Database\Factories\SignatureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Signature extends Model
{
    /** @use HasFactory<SignatureFactory> */
    use HasFactory;

    public const MODE_SEQUENTIAL = 'sequential';

    public const MODE_PARALLEL = 'parallel';

    public const STATUS_PENDING = 'pending';

    public const STATUS_SIGNED = 'signed';

    /**
     * @return string[]
     */
    public static function allowedModes(): array
    {
        return [self::MODE_SEQUENTIAL, self::MODE_PARALLEL];
    }

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
        ];
    }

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
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signer_id');
    }

    public function isSigned(): bool
    {
        return $this->status === self::STATUS_SIGNED;
    }

    /**
     * Sequential turn-taking: a signer may sign only when every
     * earlier-order signature on the same letter is signed.
     * Parallel signers may sign in any order.
     */
    public function isTurn(): bool
    {
        if ($this->isSigned()) {
            return false;
        }

        if ($this->mode === self::MODE_PARALLEL) {
            return true;
        }

        return ! static::where('outgoing_letter_id', $this->outgoing_letter_id)
            ->where('status', self::STATUS_PENDING)
            ->where('sign_order', '<', $this->sign_order)
            ->exists();
    }
}
