<?php

namespace App\Policies;

use App\Models\Retention;
use App\Models\User;

class RetentionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin', 'staf_tu', 'kepala_sekolah');
    }

    public function view(User $user): bool
    {
        return $user->hasRole('admin', 'staf_tu', 'kepala_sekolah');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'staf_tu');
    }

    public function update(User $user, Retention $retention): bool
    {
        return $user->hasRole('admin', 'staf_tu');
    }

    public function delete(User $user, Retention $retention): bool
    {
        return $user->hasRole('admin', 'staf_tu');
    }
}
