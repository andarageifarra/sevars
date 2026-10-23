<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Eloquent\Model;

class NotificationService
{
    public static function send(
        User $user,
        string $type,
        string $title,
        string $message,
        ?string $relatedType = null,
        ?int $relatedId = null,
    ): UserNotification {
        return UserNotification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'related_type' => $relatedType,
            'related_id' => $relatedId,
        ]);
    }

    public static function sendToRole(
        string $role,
        string $type,
        string $title,
        string $message,
        ?Model $related = null,
        ?int $exceptUserId = null,
    ): void {
        User::query()
            ->where('status', User::STATUS_ACTIVE)
            ->whereHas('role', fn ($query) => $query->where('slug', $role))
            ->when($exceptUserId, fn ($query) => $query->where('id', '!=', $exceptUserId))
            ->each(fn (User $user) => self::send(
                $user,
                $type,
                $title,
                $message,
                self::relatedType($related),
                $related?->getKey(),
            ));
    }

    public static function sendToUser(
        ?User $user,
        string $type,
        string $title,
        string $message,
        ?Model $related = null,
    ): void {
        if ($user?->isActive()) {
            self::send($user, $type, $title, $message, self::relatedType($related), $related?->getKey());
        }
    }

    private static function relatedType(?Model $related): ?string
    {
        return match ($related?->getTable()) {
            'incoming_letters' => 'incoming_letter',
            'outgoing_letters' => 'outgoing_letter',
            'dispositions' => 'disposition',
            default => null,
        };
    }
}
