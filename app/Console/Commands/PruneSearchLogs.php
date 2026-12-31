<?php

namespace App\Console\Commands;

use App\Models\SearchLog;
use Illuminate\Console\Command;

/**
 * Deletes the records of searches older than the retention period (#2624), the one the
 * privacy policy gives. The admin page of searches (SearchReport) looks back no further.
 */
class PruneSearchLogs extends Command
{
    /**
     * @var string
     */
    protected $signature = 'searches:prune
                            {--dry-run : Report what would be removed without deleting}';

    /**
     * @var string
     */
    protected $description = 'Delete search records older than '.SearchLog::RETENTION_DAYS.' days';

    public function handle(): int
    {
        $cutoff = SearchLog::retentionCutoff();
        // one definition of what is pruned, for the dry run and the delete
        $expired = fn () => SearchLog::where('created_at', '<', $cutoff);

        if ($this->option('dry-run')) {
            $this->info("Would remove {$expired()->count()} search(es) from before {$cutoff->toDateString()}.");

            return self::SUCCESS;
        }

        // in batches, so the table is never locked for long
        $count = 0;
        do {
            $deleted = $expired()->limit(5000)->delete();
            $count += $deleted;
        } while ($deleted > 0);

        $this->info("Removed {$count} search(es) from before {$cutoff->toDateString()}.");

        return self::SUCCESS;
    }
}
