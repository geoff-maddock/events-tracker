<?php

namespace Tests\Feature;

use App\Mail\WeeklyEssentials;
use App\Mail\WeeklyUpdate;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\User;
use App\Services\Essentials;
use App\Services\SubjectWrappedBuilder;
use App\Services\UserWrappedService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The Wrapped line in the weekly emails (#2583).
 */
class WrappedWeeklyEmailTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // the one weekly send between January 1 and 7
        Carbon::setTestNow(Carbon::parse('2027-01-04 05:00:00', 'America/New_York'));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function memberWithShow(): User
    {
        $user = User::factory()->create();
        $event = Event::factory()->create(['start_at' => '2026-05-01 20:00:00', 'end_at' => null]);
        EventResponse::factory()->create(['event_id' => $event->id, 'user_id' => $user->id]);

        return $user;
    }

    private function siteHasAYear(): void
    {
        Event::factory()->count(SubjectWrappedBuilder::MIN_EVENTS)->create(['start_at' => '2026-05-02 20:00:00', 'end_at' => null]);
    }

    private function weekly(User $user): string
    {
        return (new WeeklyUpdate('http://localhost/', 'Arcane City', 'a@example.com', 'r@example.com', $user, new Collection(), [], []))->render();
    }

    private function essentials(User $user): string
    {
        return (new WeeklyEssentials('http://localhost/', 'Arcane City', 'a@example.com', 'r@example.com', $user, new Essentials(new Collection(), new Collection(), new Collection())))->render();
    }

    public function test_a_member_with_shows_is_sent_to_their_own_wrapped(): void
    {
        $user = $this->memberWithShow();

        foreach ([$this->weekly($user), $this->essentials($user)] as $html) {
            $this->assertStringContainsString('Your 2026 in shows:</strong>', $html);
            $this->assertStringContainsString('Open your Wrapped</a>', $html);
            $this->assertStringContainsString(rawurlencode('/users/'.$user->id.'/wrapped/2026?utm_source=email'), $html);
            $this->assertStringContainsString('utm_campaign%3Dwrapped2026', $html);
        }
    }

    public function test_a_member_with_no_shows_is_sent_to_the_sites_wrapped(): void
    {
        $this->siteHasAYear();
        $user = User::factory()->create();

        foreach ([$this->weekly($user), $this->essentials($user)] as $html) {
            $this->assertStringContainsString('Watch the 2026 Wrapped</a>', $html);
            $this->assertStringContainsString(rawurlencode('/wrapped/2026?utm_source=email'), $html);
            $this->assertStringNotContainsString('Your 2026 in shows', $html);
        }
    }

    public function test_a_member_who_closed_the_prompt_is_not_offered_their_own_again(): void
    {
        $this->siteHasAYear();
        $user = $this->memberWithShow();
        app(UserWrappedService::class)->dismiss($user, 2026);

        $html = $this->weekly($user);

        $this->assertStringNotContainsString('Open your Wrapped', $html);
        $this->assertStringContainsString('Watch the 2026 Wrapped</a>', $html);
    }

    public function test_the_line_is_only_in_the_first_week_of_january(): void
    {
        $user = $this->memberWithShow();

        foreach (['2026-12-28', '2027-01-11'] as $monday) {
            Carbon::setTestNow(Carbon::parse($monday.' 05:00:00', 'America/New_York'));

            $this->assertStringNotContainsString('Wrapped', $this->weekly($user), $monday);
        }
    }
}
