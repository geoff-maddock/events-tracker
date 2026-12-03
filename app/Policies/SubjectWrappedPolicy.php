<?php

namespace App\Policies;

use App\Models\Entity;
use App\Models\Series;
use App\Models\SubjectWrapped;
use App\Models\User;

/**
 * Who may watch the Wrapped of an entity, tag, series or the site (#2521).
 * A tag's and the site's are for anyone, signed in or not. An entity's or a
 * series' is for whoever can edit it until one of them makes it public.
 * Admins pass through Gate::before.
 */
class SubjectWrappedPolicy
{
    public function view(?User $viewer, SubjectWrapped $wrapped): bool
    {
        return $wrapped->isPublic() || $this->publish($viewer, $wrapped);
    }

    /**
     * Make an entity's or a series' Wrapped public, or private again.
     */
    public function publish(?User $viewer, SubjectWrapped $wrapped): bool
    {
        if (!$viewer) {
            return false;
        }

        $subject = $wrapped->subject();

        return ($subject instanceof Entity || $subject instanceof Series) && $viewer->can('update', $subject);
    }
}
