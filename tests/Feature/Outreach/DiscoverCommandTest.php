<?php

namespace Tests\Feature\Outreach;

use App\Jobs\DiscoverEntityContacts;
use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Models\EntityStatus;
use App\Models\JobStatus;
use App\Models\Link;
use App\Models\OutreachSuggestion;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\Http\PublicAddressGuard;
use App\Services\Outreach\JunkEmailFilter;
use App\Services\Outreach\PageFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DiscoverCommandTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();

        $fetcher = new PageFetcher(
            new PublicAddressGuard(fn (string $host) => ['93.184.216.34']),
            new JunkEmailFilter(),
        );
        $fetcher->setSleeper(function (int $microseconds): void {
        });
        $this->app->instance(PageFetcher::class, $fetcher);

        Http::preventStrayRequests();
        Http::fake([
            '*/robots.txt' => Http::response('', 404),
            '*' => Http::response('<html><body><a href="mailto:booking@band.test">Booking</a> hello@band.test</body></html>', 200, ['Content-Type' => 'text/html']),
        ]);
    }

    /** An unclaimed page with no email contact and one own-site link. */
    private function page(string $name): Entity
    {
        $entity = Entity::factory()->create(['name' => $name, 'entity_status_id' => EntityStatus::ACTIVE]);
        $entity->syncOwners([]);

        $url = 'https://'.strtolower(str_replace(' ', '-', $name)).'.test/';
        $link = Link::create(['url' => $url, 'text' => $name, 'title' => $name, 'is_primary' => 0]);
        $entity->links()->attach($link->id);

        return $entity;
    }

    #[Test]
    public function skips_entities_checked_within_the_recheck_window(): void
    {
        $fresh = $this->page('Fresh Band');
        $recent = $this->page('Recent Band');
        $old = $this->page('Old Band');
        $checkedAt = Carbon::now()->subDays(10)->startOfSecond();
        EntityOutreach::for($recent)->update(['discovery_checked_at' => $checkedAt, 'discovery_status' => EntityOutreach::DISCOVERY_NONE]);
        EntityOutreach::for($old)->update(['discovery_checked_at' => Carbon::now()->subDays(100), 'discovery_status' => EntityOutreach::DISCOVERY_NONE]);

        $this->artisan('outreach:discover', ['--recheck-days' => 30])
            ->expectsOutputToContain('Fresh Band')
            ->expectsOutputToContain('Old Band')
            ->doesntExpectOutputToContain('Recent Band')
            ->assertExitCode(0);

        $this->assertSame(EntityOutreach::DISCOVERY_FOUND, EntityOutreach::where('entity_id', $fresh->id)->value('discovery_status'));
        $this->assertSame(EntityOutreach::DISCOVERY_FOUND, EntityOutreach::where('entity_id', $old->id)->value('discovery_status'));
        $recentRow = EntityOutreach::where('entity_id', $recent->id)->first();
        $this->assertSame(EntityOutreach::DISCOVERY_NONE, $recentRow->discovery_status);
        $this->assertTrue($recentRow->discovery_checked_at->equalTo($checkedAt));
        $this->assertFalse(OutreachSuggestion::where('entity_id', $recent->id)->exists());
    }

    #[Test]
    public function limit_is_respected(): void
    {
        $this->page('Band One');
        $this->page('Band Two');
        $this->page('Band Three');

        $this->artisan('outreach:discover', ['--limit' => 2])->assertExitCode(0);

        $this->assertSame(2, EntityOutreach::whereNotNull('discovery_checked_at')->count());
    }

    #[Test]
    public function entity_option_accepts_slug_or_id(): void
    {
        $bySlug = $this->page('Slug Band');
        $byId = $this->page('Id Band');
        $other = $this->page('Other Band');

        $this->artisan('outreach:discover', ['--entity' => $bySlug->slug])
            ->expectsOutputToContain('FOUND 2')
            ->assertExitCode(0);
        $this->artisan('outreach:discover', ['--entity' => (string) $byId->id])->assertExitCode(0);

        $this->assertSame(EntityOutreach::DISCOVERY_FOUND, EntityOutreach::where('entity_id', $bySlug->id)->value('discovery_status'));
        $this->assertSame(EntityOutreach::DISCOVERY_FOUND, EntityOutreach::where('entity_id', $byId->id)->value('discovery_status'));
        $this->assertFalse(EntityOutreach::where('entity_id', $other->id)->exists());
        $this->assertSame(2, OutreachSuggestion::where('entity_id', $bySlug->id)->count());
    }

    #[Test]
    public function an_unknown_entity_fails(): void
    {
        $this->artisan('outreach:discover', ['--entity' => 'no-such-page'])->assertExitCode(1);
    }

    #[Test]
    public function the_job_runs_discovery_and_tracks_its_status(): void
    {
        $entity = $this->page('Job Band');
        $admin = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        $job = new DiscoverEntityContacts($entity->id, $admin->id);
        $status = JobStatus::find($job->jobStatusId);
        $this->assertSame('outreach-discovery', $status->type);
        $this->assertSame('Find contacts: Job Band', $status->label);
        $this->assertSame(JobStatus::STATUS_QUEUED, $status->status);

        dispatch($job);

        $status->refresh();
        $this->assertSame(JobStatus::STATUS_SUCCEEDED, $status->status);
        $this->assertSame(2, $status->result['suggested']);
        $this->assertSame(2, OutreachSuggestion::where('entity_id', $entity->id)->pending()->count());
    }

    #[Test]
    public function dry_run_prints_and_writes_nothing(): void
    {
        $entity = $this->page('Dry Band');

        $this->artisan('outreach:discover', ['--entity' => $entity->slug, '--dry-run' => true])
            ->expectsOutputToContain('FOUND 2')
            ->expectsOutputToContain('booking@band.test')
            ->assertExitCode(0);

        $this->assertSame(0, OutreachSuggestion::count());
        $this->assertFalse(EntityOutreach::where('entity_id', $entity->id)->exists());
    }
}
