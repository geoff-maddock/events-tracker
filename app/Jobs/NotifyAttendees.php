<?php

namespace App\Jobs;

use App\Services\AttendeeNotifier;
use App\Services\EventSnapshot;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Emails the people going to an event about a change to it, a few minutes after
 * the change (#2621). While one is waiting, a further change to the same event
 * queues nothing: the waiting job holds the details from before the first change
 * and reads the current ones when it runs.
 */
class NotifyAttendees implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const WAIT_MINUTES = 10;

    // a retry after a partial run would email the same people twice
    public int $tries = 1;

    public int $timeout = 600;

    // so a lost job can't silence an event for good
    public int $uniqueFor = 3600;

    public function __construct(public int $eventId, public EventSnapshot $before, public int $editorId)
    {
        $this->afterCommit();
        $this->delay(now()->addMinutes(self::WAIT_MINUTES));
    }

    public function uniqueId(): string
    {
        return (string) $this->eventId;
    }

    public function handle(AttendeeNotifier $notifier): void
    {
        $notifier->sendChange($this->eventId, $this->before, $this->editorId);
    }
}
