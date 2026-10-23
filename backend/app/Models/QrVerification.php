<?php

namespace App\Models;

use Database\Factories\QrVerificationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

class QrVerification extends Model
{
    /** @use HasFactory<QrVerificationFactory> */
    use HasFactory;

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
            'is_active' => 'boolean',
            'activated_at' => 'datetime',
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
     * Find or create the verification record for a letter.
     * Creation is system-managed via forceFill, never mass-assigned.
     * Race-safe: concurrent callers fall back to the existing row on unique violation.
     */
    public static function ensureFor(int $outgoingLetterId): self
    {
        $existing = static::where('outgoing_letter_id', $outgoingLetterId)->first();
        if ($existing !== null) {
            return $existing;
        }

        do {
            $code = 'SEVARS-'.Str::upper(Str::random(12));
        } while (static::where('code', $code)->exists());

        try {
            $qr = new self;
            $qr->forceFill([
                'outgoing_letter_id' => $outgoingLetterId,
                'code' => $code,
            ])->save();

            return $qr;
        } catch (QueryException $e) {
            // Concurrent creation won the race — return the winner.
            return static::where('outgoing_letter_id', $outgoingLetterId)->firstOrFail();
        }
    }
}
