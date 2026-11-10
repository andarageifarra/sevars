<?php

namespace App\Models;

use Database\Factories\DispositionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Disposition extends Model
{
    /** @use HasFactory<DispositionFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    /**
     * @return array<string, string>
     */
    public static function allowedTargetUnits(): array
    {
        return [
            'wmm' => 'WMM',
            'kesiswaan' => 'Kesiswaan',
            'kurikulum' => 'Kurikulum',
            'sarana_prasarana' => 'Sarana Prasarana',
            'hubin_humas' => 'Hubin/Humas',
            'kepala_tu' => 'Kepala TU',
            'bp_bk' => 'BP/BK',
            'ketua_program' => 'Ketua Program',
        ];
    }

    /**
     * @return list<string>
     */
    public static function allowedInstructions(): array
    {
        return [
            'Proses lebih lanjut',
            'Koordinasi/Konfirmasikan',
            'Masuk ke arsip',
            'Diskusikan dengan Kepala Sekolah',
            'Berikan surat jawaban',
        ];
    }

    /**
     * @return string[]
     */
    public static function allowedStatuses(): array
    {
        return [
            self::STATUS_PENDING,
            self::STATUS_IN_PROGRESS,
            self::STATUS_COMPLETED,
        ];
    }

    /**
     * Stepwise forward-only transitions. Completed is terminal.
     * pending -> in_progress -> completed (no skipping).
     */
    public static function canTransition(string $from, string $to): bool
    {
        $order = array_flip(self::allowedStatuses());

        return isset($order[$from], $order[$to]) && $order[$to] === $order[$from] + 1;
    }

    /**
     * User-controlled fields. Status flow is governed by dedicated endpoints.
     *
     * @var list<string>
     */
    protected $fillable = [
        'instruction',
        'instructions',
        'instruction_note',
        'target_unit',
        'due_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'instructions' => 'array',
            'responded_at' => 'datetime',
            'forwarded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<IncomingLetter, $this>
     */
    public function incomingLetter(): BelongsTo
    {
        return $this->belongsTo(IncomingLetter::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function deadlineStatus(): string
    {
        if ($this->status === self::STATUS_COMPLETED) {
            return 'completed';
        }

        if ($this->due_at === null) {
            return 'none';
        }

        if ($this->due_at->isPast()) {
            return 'overdue';
        }

        return $this->due_at->lte(now()->addDays(3)) ? 'approaching' : 'on_time';
    }
}
