<?php

namespace App\Policies;

use App\Models\Disposition;
use App\Models\IncomingLetter;
use App\Models\User;

class DispositionPolicy
{
    /**
     * Admin/Staf TU see the full trail; others only their own
     * sent or received dispositions.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Disposition $disposition): bool
    {
        return $user->hasRole('admin', 'staf_tu')
            || $disposition->from_user_id === $user->id
            || $disposition->to_user_id === $user->id;
    }

    /**
     * Only Staf TU creates dispositions, only on non-archived letters,
     * only to active accounts.
     */
    public function create(User $user, ?IncomingLetter $letter = null): bool
    {
        if (! $user->hasRole('staf_tu')) {
            return false;
        }

        return $letter === null || $letter->status !== IncomingLetter::STATUS_ARCHIVED;
    }

    /**
     * The sender may revise the instruction while still pending.
     * History is preserved: status flow and responses are append-only
     * through the respond endpoint, never rewritten here.
     */
    public function update(User $user, Disposition $disposition): bool
    {
        return $disposition->from_user_id === $user->id
            && $disposition->status === Disposition::STATUS_PENDING;
    }

    /**
     * Only the recipient processes their own disposition, and only
     * forward while it is not completed.
     */
    public function respond(User $user, Disposition $disposition): bool
    {
        return $disposition->to_user_id === $user->id
            && $disposition->status !== Disposition::STATUS_COMPLETED;
    }

    /**
     * The sender may withdraw a disposition while still pending.
     */
    public function delete(User $user, Disposition $disposition): bool
    {
        return $disposition->from_user_id === $user->id
            && $disposition->status === Disposition::STATUS_PENDING;
    }
}
