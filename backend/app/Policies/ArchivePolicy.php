<?php

namespace App\Policies;

use App\Models\Archive;
use App\Models\User;

class ArchivePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin', 'staf_tu', 'kepala_sekolah');
    }

    /**
     * Archive visibility mirrors the underlying letter's visibility —
     * archiving never widens access.
     */
    public function view(User $user, Archive $archive): bool
    {
        $archivable = $archive->archivable;

        if ($archivable === null) {
            return $user->hasRole('admin', 'staf_tu');
        }

        return $user->can('view', $archivable);
    }
}
