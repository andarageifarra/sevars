<?php

namespace App\Policies;

use App\Models\IncomingLetter;
use App\Models\User;

class IncomingLetterPolicy
{
    /**
     * Admin and Staf TU list everything; Kepala Sekolah lists letters
     * that carry a disposition addressed to them (scoped in controller).
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin', 'staf_tu', 'kepala_sekolah');
    }

    /**
     * Admin/Staf TU view any letter; Kepala Sekolah only letters with
     * a disposition addressed to them.
     */
    public function view(User $user, IncomingLetter $letter): bool
    {
        if ($user->hasRole('admin', 'staf_tu')) {
            return true;
        }

        return $letter->dispositions()->where('to_user_id', $user->id)->exists();
    }

    /**
     * Only Staf TU registers incoming letters. Admin is oversight-only
     * and Kepala Sekolah works through dispositions.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('staf_tu');
    }

    /**
     * Only Staf TU edits letter records (never archived ones).
     */
    public function update(User $user, IncomingLetter $letter): bool
    {
        return $user->hasRole('staf_tu')
            && $letter->status !== IncomingLetter::STATUS_ARCHIVED;
    }

    /**
     * Only Staf TU deletes letter records (never archived ones).
     */
    public function delete(User $user, IncomingLetter $letter): bool
    {
        return $user->hasRole('staf_tu')
            && $letter->status !== IncomingLetter::STATUS_ARCHIVED;
    }

    /**
     * Only Staf TU archives processed letters. Archiving is terminal:
     * the letter leaves the operational workflow.
     */
    public function archive(User $user, IncomingLetter $letter): bool
    {
        return $user->hasRole('staf_tu')
            && in_array($letter->status, [
                IncomingLetter::STATUS_DISPOSED,
                IncomingLetter::STATUS_IN_PROGRESS,
            ], true);
    }

    /**
     * File access mirrors letter visibility — never a separate hole.
     */
    public function download(User $user, IncomingLetter $letter): bool
    {
        return $this->view($user, $letter);
    }
}
