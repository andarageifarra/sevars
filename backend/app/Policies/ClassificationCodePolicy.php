<?php

namespace App\Policies;

use App\Models\ClassificationCode;
use App\Models\User;

class ClassificationCodePolicy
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

    public function update(User $user, ClassificationCode $code): bool
    {
        return $user->hasRole('admin', 'staf_tu');
    }

    public function delete(User $user, ClassificationCode $code): bool
    {
        return $user->hasRole('admin', 'staf_tu');
    }
}
