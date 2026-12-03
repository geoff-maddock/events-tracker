<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserWrapped;

/**
 * A Wrapped is private to its owner, whatever the profile's public setting
 * (#2507). Admins pass through Gate::before.
 */
class UserWrappedPolicy
{
    public function view(User $viewer, UserWrapped $wrapped): bool
    {
        return $viewer->id === (int) $wrapped->user_id;
    }

    /**
     * Dismissing the prompt is the owner's choice alone; an admin passes the
     * gate, so the controller also compares the ids.
     */
    public function dismiss(User $viewer, UserWrapped $wrapped): bool
    {
        return $viewer->id === (int) $wrapped->user_id;
    }
}
