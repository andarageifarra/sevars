<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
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

    public function update(User $user, Category $category): bool
    {
        return $user->hasRole('admin', 'staf_tu');
    }

    public function delete(User $user, Category $category): bool
    {
        return $user->hasRole('admin', 'staf_tu');
    }
}
