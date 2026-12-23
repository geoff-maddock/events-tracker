<?php

namespace App\Console\Commands;

use App\Models\Entity;
use App\Models\Profile;
use App\Models\Series;
use App\Rules\InstagramHandle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off clean-up of Instagram handles saved before the forms and the API
 * cleaned them (#2600): a profile address, "@name" or "name/" becomes "name".
 * A value with no handle in it (a street address, say) is listed for a person
 * to correct and left as it is. Writes the column alone, so updated_at and
 * the model events (Discord, notifications) are untouched.
 */
class CleanInstagramHandles extends Command
{
    protected $signature = 'instagram:clean-handles {--dry-run : List the changes without saving them}';

    protected $description = 'Turn saved Instagram links and @names on artists, venues, series and profiles into bare handles';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $fixed = [];
        $unfixable = [];

        $sources = [
            'Artist/venue' => Entity::withUnlisted()->select(['id', 'slug', 'instagram_username']),
            'Series' => Series::query()->select(['id', 'slug', 'instagram_username']),
            'Profile' => Profile::query()->select(['id', 'user_id', 'instagram_username']),
        ];

        foreach ($sources as $label => $query) {
            // by id, so rows changed on the way don't shift the pages
            $query->whereNotNull('instagram_username')
                ->lazyById(200)
                ->each(function (Entity|Series|Profile $model) use ($label, $dryRun, &$fixed, &$unfixable) {
                    $raw = (string) $model->instagram_username;
                    $handle = InstagramHandle::parse($raw);

                    if ($handle === $raw) {
                        return;
                    }

                    // blank is stored as null; anything else with no handle in it waits for a person
                    if ($handle === null && trim($raw) !== '') {
                        $unfixable[] = [$label, $this->describe($model), $raw];

                        return;
                    }

                    $fixed[] = [$label, $this->describe($model), $raw, $handle ?? '(empty)'];
                    if (!$dryRun) {
                        // the columns update themselves (ON UPDATE CURRENT_TIMESTAMP), so keep the old value
                        $model->newQuery()->withoutGlobalScopes()->whereKey($model->getKey())
                            ->toBase()->update(['instagram_username' => $handle, 'updated_at' => DB::raw('`updated_at`')]);
                    }
                });
        }

        $this->info(($dryRun ? 'Would fix ' : 'Fixed ').count($fixed).' handle(s).');
        if ($fixed) {
            $this->table(['Type', 'Which', 'Was', 'Now'], $fixed);
        }

        if ($unfixable) {
            $this->warn(count($unfixable).' value(s) have no Instagram handle in them; correct these by hand:');
            $this->table(['Type', 'Which', 'Value'], $unfixable);
        }

        return self::SUCCESS;
    }

    /**
     * Where a person finds the row to correct it.
     */
    private function describe(Entity|Series|Profile $model): string
    {
        return match (true) {
            $model instanceof Entity => route('entities.show', $model->slug),
            $model instanceof Series => route('series.show', $model->slug),
            default => 'profile of user '.$model->user_id,
        };
    }
}
