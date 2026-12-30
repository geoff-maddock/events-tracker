<?php

namespace App\Mail;

use App\Models\User;
use App\Services\EventSnapshot;

/** An event the recipient was going to was deleted from the site. */
class AttendingEventRemoved extends AttendingEventMail
{
    public function __construct(User $user, public string $eventName, public EventSnapshot $was)
    {
        parent::__construct($user);
    }

    public function build(): static
    {
        return $this->compose('emails.attending-event-removed-markdown', 'Removed - '.$this->eventName);
    }
}
