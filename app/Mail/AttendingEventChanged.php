<?php

namespace App\Mail;

use App\Models\Event;
use App\Models\User;
use App\Services\EventSnapshot;

/** An event the recipient is going to was moved, cancelled or put back on. */
class AttendingEventChanged extends AttendingEventMail
{
    public function __construct(User $user, public Event $event, public EventSnapshot $before, public EventSnapshot $now)
    {
        parent::__construct($user);
    }

    public function build(): static
    {
        $dateMoved = $this->before->dateMoved($this->now);
        $venueMoved = $this->before->venueMoved($this->now);

        $news = match (true) {
            $this->now->cancelled => 'Cancelled',
            $this->before->cancelled => 'Back on',
            $dateMoved && $venueMoved => 'New date and venue',
            $dateMoved => 'New date or time',
            default => 'New venue',
        };

        return $this->compose('emails.attending-event-changed-markdown', $news.' - '.$this->event->name)
            ->with(['dateMoved' => $dateMoved, 'venueMoved' => $venueMoved]);
    }
}
