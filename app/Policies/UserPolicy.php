<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('users.view');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, User $model): bool
    {
        return $user->can('users.view');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('users.create');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, User $model): bool
    {
        return $user->can('users.update');
    }

    public function changeRole(User $user, User $model): bool
    {
        return $user->can('users.manage')
            && ! $this->isLastActiveAdministrator($model);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, User $model): bool
    {
        if (! $user->can('users.delete') || $user->is($model) || ! $model->is_active) {
            return false;
        }

        if ($model->hasRole('Administrator') && $this->isLastActiveAdministrator($model)) {
            return false;
        }

        return true;
    }

    public function isLastActiveAdministrator(User $model): bool
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', 'Administrator')->where('guard_name', 'web'))
            ->whereKey($model->id)
            ->exists()
            && User::query()
                ->where('is_active', true)
                ->whereHas('roles', fn ($query) => $query->where('name', 'Administrator')->where('guard_name', 'web'))
                ->count() === 1;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, User $model): bool
    {
        return $user->can('users.update') && ! $model->is_active;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }
}
