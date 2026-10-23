<?php

namespace App\Console\Commands;

use App\Models\Disposition;
use App\Models\UserNotification;
use App\Services\NotificationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('notifications:deadline-reminders')]
#[Description('Send deduplicated reminders for approaching and overdue dispositions')]
class SendDeadlineReminders extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $sent = 0;
        $today = now()->startOfDay();

        Disposition::query()
            ->whereIn('status', [Disposition::STATUS_PENDING, Disposition::STATUS_IN_PROGRESS])
            ->whereNotNull('due_at')
            ->where('due_at', '<=', now()->addDays(3))
            ->with(['toUser', 'incomingLetter'])
            ->each(function (Disposition $disposition) use ($today, &$sent): void {
                $type = $disposition->due_at->isPast()
                    ? 'disposition.deadline_overdue'
                    : 'disposition.deadline_approaching';

                $alreadySent = UserNotification::query()
                    ->where('user_id', $disposition->to_user_id)
                    ->where('type', $type)
                    ->where('related_type', 'disposition')
                    ->where('related_id', $disposition->id)
                    ->where('created_at', '>=', $today)
                    ->exists();

                if ($alreadySent) {
                    return;
                }

                NotificationService::sendToUser(
                    $disposition->toUser,
                    $type,
                    $type === 'disposition.deadline_overdue' ? 'Disposisi melewati deadline' : 'Deadline disposisi mendekat',
                    "Disposisi untuk surat {$disposition->incomingLetter->registration_number} perlu ditindaklanjuti.",
                    $disposition,
                );
                $sent++;
            });

        $this->info("{$sent} pengingat deadline dikirim.");

        return self::SUCCESS;
    }
}
