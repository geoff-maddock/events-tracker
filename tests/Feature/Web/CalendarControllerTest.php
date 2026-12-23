<?php

namespace Tests\Feature\Web;

use App\Models\Event;
use App\Models\EventType;
use App\Models\Follow;
use App\Models\OccurrenceType;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CalendarControllerTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    public function test_index_loads(): void
    {
        $this->get('/calendar')->assertOk();
    }

    public function test_index_eager_loads_series_upcoming_event_without_n_plus_one(): void
    {
        // Several active series, each with a future event, so Series::nextEvent()
        // is called once per series while building the calendar event list.
        for ($i = 1; $i <= 3; $i++) {
            $series = Series::factory()->create([
                'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            ]);
            Event::factory()->create([
                'series_id' => $series->id,
                'start_at' => now()->addDays($i),
                'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            ]);
        }

        DB::enableQueryLog();
        $this->getJson($this->feedUrl())->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');

        // The per-series "next event" lookup must be eager-loaded, not run once per series.
        $perSeriesNextEventQueries = $queries->filter(fn ($q) => str_contains($q, 'from `events`')
            && str_contains($q, 'series_id'));

        $this->assertLessThanOrEqual(
            1,
            $perSeriesNextEventQueries->count(),
            'Series next-event lookups should be eager-loaded, not queried per series (N+1).'
        );
    }

    public function test_feed_says_what_each_item_is_and_which_the_viewer_is_going_to(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $going = $this->publicEvent(['start_at' => now()->addDays(3)]);
        $other = $this->publicEvent(['start_at' => now()->addDays(3)]);
        $series = Series::factory()->create([
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'occurrence_type_id' => OccurrenceType::where('name', 'Weekly')->firstOrFail()->id,
            'founded_at' => now()->addDays(2),
            'cancelled_at' => null,
        ]);
        DB::table('event_responses')->insert([
            'event_id' => $going->id,
            'user_id' => $user->id,
            'response_type_id' => \App\Models\ResponseType::ATTENDING,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // signed out: every event is an event, nobody is going
        $items = collect($this->getJson($this->feedUrl())->assertOk()->json())->keyBy('id');
        $this->assertSame('event', $items['event-'.$going->id]['kind']);
        $this->assertFalse($items['event-'.$going->id]['attending']);

        $items = collect($this->actingAs($user)->getJson($this->feedUrl())->assertOk()->json())->keyBy('id');
        $this->assertTrue($items['event-'.$going->id]['attending']);
        $this->assertFalse($items['event-'.$other->id]['attending']);
        // a series' next date says so, for the calendar's ring
        $this->assertSame('series', $items['series-'.$series->id]['kind']);
        $this->assertFalse($items['series-'.$series->id]['attending']);
    }

    public function test_calendar_page_is_the_themed_calendar_with_its_legend(): void
    {
        $html = $this->get('/calendar')->assertOk()->getContent();

        // the shared partial: the themed wrapper, the legend, a list under 640px, three bars a day
        $this->assertStringContainsString('class="calendar-tw ', $html);
        $this->assertStringContainsString('Series, next date', $html);
        $this->assertStringNotContainsString('calendar-dot-going-tw', $html);
        // a feed that fails says so
        $this->assertStringContainsString('eventSourceFailure', $html);
        $this->assertStringContainsString("return 'listWeek'", $html);
        $this->assertStringContainsString('dayMaxEvents: 3', $html);
        // a date opens its day view
        $this->assertStringContainsString('navLinks: true', $html);
        // no styles of its own in the page
        $this->assertStringNotContainsString('.fc .fc-button-primary', $html);

        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $this->actingAs($user)->get('/calendar')->assertOk()->assertSee('calendar-dot-going-tw', false);
        // the tag calendar's feed doesn't say who is going, so its legend doesn't offer it
        $this->get('/tag-calendar')->assertOk()->assertSee('class="calendar-tw ', false)->assertDontSee('calendar-dot-going-tw', false);
    }

    private function feedUrl(string $query = '', int $daysBack = 1, int $daysAhead = 30): string
    {
        $start = now()->subDays($daysBack)->startOfDay()->toIso8601String();
        $end = now()->addDays($daysAhead)->endOfDay()->toIso8601String();

        return '/calendar?'.ltrim($query.'&', '&').'start='.urlencode($start).'&end='.urlencode($end);
    }

    private function publicEvent(array $attributes = []): Event
    {
        return Event::factory()->create(array_merge([
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'event_type_id' => EventType::query()->value('id'),
        ], $attributes));
    }

    public function test_calendar_page_does_not_inline_events(): void
    {
        $event = $this->publicEvent(['name' => 'ZZ Inline Check Event', 'start_at' => now()->addDays(2)]);

        $response = $this->get('/calendar?filters[name]=ZZ')->assertOk();

        $response->assertDontSee($event->name);
        // the feed carries the page's filters; FullCalendar appends start/end
        $response->assertSee('filters%5Bname%5D=ZZ', false);
    }

    public function test_feed_returns_only_events_in_the_requested_range(): void
    {
        $inRange = $this->publicEvent(['name' => 'ZZ In Range', 'start_at' => now()->addDays(3)]);
        $outOfRange = $this->publicEvent(['name' => 'ZZ Far Future', 'start_at' => now()->addDays(200)]);

        $ids = collect($this->getJson($this->feedUrl())->assertOk()->json())->pluck('id');

        $this->assertTrue($ids->contains('event-'.$inRange->id));
        $this->assertFalse($ids->contains('event-'.$outOfRange->id));
    }

    public function test_feed_applies_the_page_filters(): void
    {
        $match = $this->publicEvent(['name' => 'ZZ Techno Night', 'start_at' => now()->addDays(3)]);
        $other = $this->publicEvent(['name' => 'ZZ Folk Evening', 'start_at' => now()->addDays(3)]);

        $ids = collect($this->getJson($this->feedUrl('filters[name]=Techno'))->assertOk()->json())->pluck('id');

        $this->assertTrue($ids->contains('event-'.$match->id));
        $this->assertFalse($ids->contains('event-'.$other->id));
    }

    public function test_feed_applies_the_age_and_price_filters(): void
    {
        $allAgesFree = $this->publicEvent(['start_at' => now()->addDays(3), 'min_age' => 0, 'door_price' => 0]);
        $allAgesPaid = $this->publicEvent(['start_at' => now()->addDays(3), 'min_age' => 0, 'door_price' => 15]);
        $barShow = $this->publicEvent(['start_at' => now()->addDays(3), 'min_age' => 21, 'door_price' => 0]);

        $ids = fn (string $query) => collect($this->getJson($this->feedUrl($query))->assertOk()->json())->pluck('id');

        $allAges = $ids('filters[age]=all_ages');
        $this->assertTrue($allAges->contains('event-'.$allAgesFree->id));
        $this->assertTrue($allAges->contains('event-'.$allAgesPaid->id));
        $this->assertFalse($allAges->contains('event-'.$barShow->id));

        $allAgesAndFree = $ids('filters[age]=all_ages&filters[price]=free');
        $this->assertTrue($allAgesAndFree->contains('event-'.$allAgesFree->id));
        $this->assertFalse($allAgesAndFree->contains('event-'.$allAgesPaid->id));
        $this->assertFalse($allAgesAndFree->contains('event-'.$barShow->id));
    }

    public function test_feed_leaves_out_a_cancelled_series(): void
    {
        $weekly = \App\Models\OccurrenceType::where('name', 'Weekly')->firstOrFail()->id;
        $scheduled = fn (array $attributes) => Series::factory()->create(array_merge([
            'visibility_id' => Visibility::VISIBILITY_PUBLIC, 'occurrence_type_id' => $weekly, 'founded_at' => now()->addDays(2),
        ], $attributes));
        $running = $scheduled(['cancelled_at' => null]);
        $cancelled = $scheduled(['cancelled_at' => now()->subDay()]);

        $ids = collect($this->getJson($this->feedUrl())->assertOk()->json())->pluck('id');

        $this->assertTrue($ids->contains('series-'.$running->id));
        $this->assertFalse($ids->contains('series-'.$cancelled->id));
    }

    public function test_feed_applies_the_series_filter(): void
    {
        $series = Series::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'slug' => 'zz-feed-series']);
        $inSeries = $this->publicEvent(['start_at' => now()->addDays(3), 'series_id' => $series->id]);
        $other = $this->publicEvent(['start_at' => now()->addDays(3)]);

        $ids = collect($this->getJson($this->feedUrl('filters[series]=zz-feed-series'))->assertOk()->json())->pluck('id');

        $this->assertTrue($ids->contains('event-'.$inSeries->id));
        $this->assertFalse($ids->contains('event-'.$other->id));
    }

    public function test_feed_applies_the_recommended_display_type(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $tag = Tag::factory()->create();
        Follow::create(['object_id' => $tag->id, 'object_type' => 'tag', 'user_id' => $user->id]);

        $recommended = $this->publicEvent(['start_at' => now()->addDays(3)]);
        $recommended->tags()->attach($tag);
        $other = $this->publicEvent(['start_at' => now()->addDays(3)]);

        $ids = collect($this->actingAs($user)->getJson($this->feedUrl('filters[display_type]=recommended'))->assertOk()->json())->pluck('id');

        $this->assertTrue($ids->contains('event-'.$recommended->id));
        $this->assertFalse($ids->contains('event-'.$other->id));
    }

    public function test_calendar_page_shows_the_display_type_options_and_badge(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        $html = $this->actingAs($user)->get('/calendar?filters[display_type]=recommended')
            ->assertOk()
            ->assertSee('Events Not Created')
            ->getContent();

        $this->assertMatchesRegularExpression('#<option value="recommended"\s+selected>Recommended Events</option>#', $html);
        // the active-filter badge
        $this->assertMatchesRegularExpression('#<span[^>]*>\s*Recommended Events\s*</span>#', $html);
    }

    public function test_calendar_page_shows_the_new_filter_fields(): void
    {
        $this->get('/calendar?filters[age]=21_plus')
            ->assertOk()
            ->assertSee('name="filters[age]"', false)
            ->assertSee('name="filters[promoter]"', false)
            ->assertSee('Ages: 21+ only');
    }

    public function test_feed_range_is_capped(): void
    {
        $late = $this->publicEvent(['start_at' => now()->addDays(150)]);

        // asks for a year; the cap stops well before day 150
        $ids = collect($this->getJson($this->feedUrl('', 1, 365))->assertOk()->json())->pluck('id');

        $this->assertFalse($ids->contains('event-'.$late->id));
    }

    public function test_api_calendar_feeds_validate_dates_and_return_events(): void
    {
        $event = $this->publicEvent(['start_at' => now()->addDays(2)]);
        $start = urlencode(now()->subDay()->toIso8601String());
        $end = urlencode(now()->addDays(10)->toIso8601String());

        $ids = collect($this->getJson("/api/tag-calendar-events?start={$start}&end={$end}")->assertOk()->json())->pluck('id');
        $this->assertTrue($ids->contains('event-'.$event->id));

        // garbage dates fall back to the current month instead of reaching the query
        $this->getJson('/api/tag-calendar-events?start=not-a-date&end=1)%20OR%201=1')->assertOk();
    }

    public function test_api_calendar_feed_query_count_does_not_grow_with_series(): void
    {
        $start = urlencode(now()->subDay()->toIso8601String());
        $end = urlencode(now()->addDays(10)->toIso8601String());
        $url = "/api/tag-calendar-events?start={$start}&end={$end}";

        // biweekly: a two-period schedule looks up the series' latest event, once
        // for the list and not once per series (the factory's random schedule made this flaky)
        $biweekly = ['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'occurrence_type_id' => OccurrenceType::where('name', 'Biweekly')->value('id')];
        $this->assertNotNull($biweekly['occurrence_type_id']);

        Series::factory()->count(2)->create($biweekly);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($url)->assertOk();
        $few = count(DB::getQueryLog());

        Series::factory()->count(8)->create($biweekly);
        DB::flushQueryLog();
        $this->getJson($url)->assertOk();
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($few, $many, "queries: 2 series = {$few}, 10 series = {$many}");
    }
}
