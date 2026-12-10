<?php

namespace App\Jobs;

use App\Jobs\Concerns\TracksJobStatus;
use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Services\Outreach\ContactDiscovery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Contact discovery for one entity, queued from its outreach page ("Find
 * contacts") and tracked with a JobStatus row for the admin who asked.
 */
class DiscoverEntityContacts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TracksJobStatus;

    public int $timeout = 120;

    public int $tries = 1;

    public function __construct(public int $entityId, public ?int $userId = null)
    {
        $entity = Entity::find($entityId);

        $this->initJobStatus('outreach-discovery', 'Find contacts: '.($entity->name ?? '#'.$entityId), $entity, $userId);
    }

    public function handle(ContactDiscovery $discovery): void
    {
        $this->markRunning();

        $entity = Entity::find($this->entityId);
        if ($entity === null) {
            $this->markFailed('The page no longer exists.');

            return;
        }

        $result = $discovery->discover($entity);
        $found = count($result->suggested);

        $message = match ($result->status) {
            EntityOutreach::DISCOVERY_FOUND => sprintf('Found %d %s for %s to review.', $found, $found === 1 ? 'address' : 'addresses', $entity->name),
            EntityOutreach::DISCOVERY_NO_LINKS => sprintf('%s has no web links to check.', $entity->name),
            EntityOutreach::DISCOVERY_BLOCKED => sprintf('The sites linked from %s ask not to be crawled.', $entity->name),
            EntityOutreach::DISCOVERY_ERROR => sprintf('Could not fetch the sites linked from %s: %s', $entity->name, $result->detail),
            default => sprintf('No new addresses found for %s.', $entity->name),
        };

        $this->markSucceeded($message, [
            'status' => $result->status,
            'suggested' => $found,
            'pages' => $result->pagesFetched,
            'detail' => $result->detail,
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Outreach contact discovery failed', ['entity_id' => $this->entityId, 'error' => $exception->getMessage()]);

        $this->markFailed('Finding contacts failed.');
    }
}
