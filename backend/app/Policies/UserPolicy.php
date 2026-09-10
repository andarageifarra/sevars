<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Only admins manage the user registry.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Admins view any account; anyone views their own.
     */
    public function view(User $user, User $model): bool
    {
        return $user->isAdmin() || $user->id === $model->id;
    }

    /**
     * Only admins create accounts directly.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Admins update any account; users update their own profile
     * (role/status changes are stripped for non-admins in validation).
     */
    public function update(User $user, User $model): bool
    {
        return $user->isAdmin() || $user->id === $model->id;
    }

    /**
     * Admins delete accounts, never themselves.
     */
    public function delete(User $user, User $model): bool
    {
        return $user->isAdmin() && $user->id !== $model->id;
    }

    /**
     * Only admins approve pending registrations.
     */
    public function approve(User $user, User $model): bool
    {
        return $user->isAdmin()
            && $model->status === User::STATUS_PENDING
            && $user->id !== $model->id;
    }

    /**
     * Only admins reject pending registrations, never themselves.
     */
    public function reject(User $user, User $model): bool
    {
        return $user->isAdmin()
            && $model->status === User::STATUS_PENDING
            && $user->id !== $model->id;
    }

    /**
     * Only admins suspend active accounts, never themselves.
     */
    public function suspend(User $user, User $model): bool
    {
        return $user->isAdmin()
            && $model->status === User::STATUS_ACTIVE
            && $user->id !== $model->id;
    }

    /**
     * Only admins reactivate suspended or rejected accounts.
     */
    public function reactivate(User $user, User $model): bool
    {
        return $user->isAdmin()
            && in_array($model->status, [User::STATUS_SUSPENDED, User::STATUS_REJECTED], true);
    }
}
