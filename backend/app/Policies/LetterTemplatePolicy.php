<?php

namespace App\Policies;

use App\Models\LetterTemplate;
use App\Models\User;

class LetterTemplatePolicy
{
    /**
     * Every authenticated role may use templates when drafting.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin', 'staf_tu', 'kepala_sekolah');
    }

    public function view(User $user): bool
    {
        return $user->hasRole('admin', 'staf_tu', 'kepala_sekolah');
    }

    /**
     * Only Admin and Staf TU manage the template registry.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'staf_tu');
    }

    public function update(User $user, LetterTemplate $template): bool
    {
        return $user->hasRole('admin', 'staf_tu');
    }

    public function delete(User $user, LetterTemplate $template): bool
    {
        return $user->hasRole('admin', 'staf_tu');
    }
}
