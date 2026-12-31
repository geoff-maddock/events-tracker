<?php

namespace App\Jobs;

use App\Services\AttendeeNotifier;
use App\Services\EventSnapshot;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Emails the people who were going to an event that was deleted (#2621). The
 * event and its RSVPs are gone when this runs, so it carries what it needs.
 */
class NotifyAttendeesOfRemoval implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    // a retry after a partial run would email the same people twice
    public int $tries = 1;

    public int $timeout = 600;

    /** @param array<int, int> $userIds */
    public function __construct(public string $eventName, public EventSnapshot $was, public array $userIds)
    {
        $this->afterCommit();
    }

    public function handle(AttendeeNotifier $notifier): void
    {
        $notifier->sendRemoval($this->eventName, $this->was, $this->userIds);
    }
}
