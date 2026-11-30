<?php

namespace App\Policies;

use App\Models\Blueprint;
use App\Models\User;

class BlueprintPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('blueprints.view');
    }

    public function view(User $user, Blueprint $blueprint): bool
    {
        return $user->can('blueprints.view');
    }

    public function create(User $user): bool
    {
        return $user->can('blueprints.create');
    }

    public function update(User $user, Blueprint $blueprint): bool
    {
        return $user->can('blueprints.update');
    }

    public function delete(User $user, Blueprint $blueprint): bool
    {
        return $user->can('blueprints.delete');
    }
}
