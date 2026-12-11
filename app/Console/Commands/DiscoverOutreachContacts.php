<?php

namespace App\Console\Commands;

use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Services\Outreach\CacheWriteCheck;
use App\Services\Outreach\ContactDiscovery;
use App\Services\Outreach\OutreachQueue;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Runs contact discovery inline, entity by entity. Without --entity it walks
 * unclaimed pages with no email contact, those with no Instagram account
 * either first (a found address is the only way to reach them), then most
 * popular first; --unreachable keeps only those. Skips any
 * checked within the recheck window (a search that failed is tried again).
 * Writes pending suggestions only.
 *
 * Not scheduled: run by hand, starting with --dry-run.
 */
class DiscoverOutreachContacts extends Command
{
    protected $signature = 'outreach:discover {--entity= : slug or id} {--limit=50} {--recheck-days=} {--unreachable : only pages with no Instagram account either} {--dry-run}';

    protected $description = 'Look for contact addresses on unclaimed pages\' own sites and queue them for review';

    public function handle(ContactDiscovery $discovery, OutreachQueue $queue, CacheWriteCheck $cache): int
    {
        $unwritable = $cache->unwritableFolder();
        if ($unwritable !== null) {
            $user = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? 'this user') : 'this user';
            $owner = function_exists('posix_getpwuid') ? (posix_getpwuid((int) fileowner($unwritable))['name'] ?? 'its owner') : 'its owner';
            $this->error("The cache folder {$unwritable} can't be written by {$user}, so every site whose cache entry lands there would fail.");
            $this->line("Run the command as {$owner}, for example: sudo -u {$owner} php artisan outreach:discover");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $entities = $this->entities($queue);
        if ($entities === null) {
            $this->error('No page found for '.$this->option('entity').'.');

            return self::FAILURE;
        }

        $counts = array_fill_keys([
            EntityOutreach::DISCOVERY_FOUND,
            EntityOutreach::DISCOVERY_NONE,
            EntityOutreach::DISCOVERY_BLOCKED,
            EntityOutreach::DISCOVERY_ERROR,
            EntityOutreach::DISCOVERY_NO_LINKS,
        ], 0);
        $suggested = 0;

        foreach ($entities as $entity) {
            $label = $entity->name.' ('.$entity->slug.')';

            try {
                $result = $discovery->discover($entity, $dryRun);
            } catch (Throwable $e) {
                report($e);
                $counts[EntityOutreach::DISCOVERY_ERROR]++;
                $this->line($label.': ERROR '.$e->getMessage());

                continue;
            }

            $counts[$result->status] = ($counts[$result->status] ?? 0) + 1;
            $suggested += count($result->suggested);

            $this->line($label.': '.match ($result->status) {
                EntityOutreach::DISCOVERY_FOUND => 'FOUND '.count($result->suggested),
                EntityOutreach::DISCOVERY_NONE => 'NONE',
                EntityOutreach::DISCOVERY_BLOCKED => 'BLOCKED',
                EntityOutreach::DISCOVERY_ERROR => 'ERROR '.$result->detail,
                EntityOutreach::DISCOVERY_NO_LINKS => 'NO LINKS',
                default => strtoupper($result->status),
            });

            if ($dryRun) {
                foreach ($result->suggested as $s) {
                    $this->line('    '.$s['email'].' ('.$s['found_via'].', '.$s['source_url'].')');
                }
            }
        }

        $this->line(sprintf(
            '%d checked: %d found (%d %s), %d none, %d blocked, %d error, %d no links.%s',
            $entities->count(),
            $counts[EntityOutreach::DISCOVERY_FOUND],
            $suggested,
            $suggested === 1 ? 'address' : 'addresses',
            $counts[EntityOutreach::DISCOVERY_NONE],
            $counts[EntityOutreach::DISCOVERY_BLOCKED],
            $counts[EntityOutreach::DISCOVERY_ERROR],
            $counts[EntityOutreach::DISCOVERY_NO_LINKS],
            $dryRun ? ' Dry run: nothing written.' : '',
        ));

        return self::SUCCESS;
    }

    /**
     * The one entity named by --entity (null when not found), or the next
     * candidates in popularity order.
     *
     * @return Collection<int, Entity>|null
     */
    private function entities(OutreachQueue $queue): ?Collection
    {
        $option = trim((string) $this->option('entity'));

        if ($option !== '') {
            $entity = Entity::where('slug', $option)->first();
            if ($entity === null && ctype_digit($option)) {
                $entity = Entity::find((int) $option);
            }

            return $entity ? new Collection([$entity]) : null;
        }

        $limit = max(0, (int) $this->option('limit'));
        $recheck = $this->option('recheck-days');
        $days = ($recheck === null || $recheck === '') ? (int) config('outreach.recheck_days', 90) : max(0, (int) $recheck);

        $q = $queue->withoutEmailContact($queue->unclaimed($queue->candidates()))
            ->whereDoesntHave('outreach', fn ($o) => $o->whereNotNull('do_not_contact_at'));

        if ($days > 0) {
            $since = Carbon::now()->subDays($days);
            $q->whereDoesntHave('outreach', fn ($o) => $o->where('discovery_checked_at', '>=', $since)
                ->where('discovery_status', '!=', EntityOutreach::DISCOVERY_ERROR));
        }

        if ($this->option('unreachable')) {
            $q->where(fn ($w) => $w->whereNull('entities.instagram_username')->orWhere('entities.instagram_username', ''));
        }

        return $q->select('entities.*')
            ->withPopularityScore(config('outreach.popularity_range'))
            ->orderByRaw("(entities.instagram_username IS NULL OR entities.instagram_username = '') DESC")
            ->orderByDesc('popularity_score')
            ->orderBy('entities.name')
            ->limit($limit)
            ->get();
    }
}
