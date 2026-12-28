<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Delete expired sessions from the schedule. The session lottery is off
 * (config/session.php), so no web request does this.
 */
class PruneExpiredSessions extends Command
{
    protected $signature = 'session:prune-expired';

    protected $description = 'Delete sessions idle for longer than the session lifetime';

    public function handle(): int
    {
        $seconds = (int) config('session.lifetime') * 60;
        $removed = app('session')->driver()->getHandler()->gc($seconds);

        $this->info('Removed '.(int) $removed.' expired session(s)');

        return self::SUCCESS;
    }
}
