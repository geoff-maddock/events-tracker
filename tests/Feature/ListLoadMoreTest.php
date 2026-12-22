<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Entity;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Series;
use App\Models\Tag;
use App\Models\Thread;
use App\Models\User;
use App\Models\Visibility;
use App\Services\EventDateRange;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * What resources/assets/js/infinite-list.js reads to load a list's next page on
 * scroll: the rows, the next page's address and the list's state (#2592).
 */
class ListLoadMoreTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    /** @return array<string, array{string}> */
    public static function lists(): array
    {
        return [
            'events' => ['/events'],
            'events of a type' => ['/events/type/TYPE'],
            'entities' => ['/entities'],
            'series' => ['/series'],
            'tags' => ['/tags'],
            'threads' => ['/threads'],
            'blogs' => ['/blogs'],
        ];
    }

    #[DataProvider('lists')]
    public function test_a_paged_list_marks_its_rows_and_its_next_page(string $url): void
    {
        $this->fillLists();
        $limit = $url === '/tags' ? 10 : 5;
        $url = str_replace('TYPE', rawurlencode((string) EventType::findOrFail(1)->slug), $url);

        $first = $this->page($url.'?limit='.$limit);

        $this->assertSame($limit, $first['rows'], $url);
        $this->assertStringContainsString('page=2', $first['next']);

        // the second page holds the same list
        $second = $this->page($first['next']);
        $this->assertGreaterThan(0, $second['rows']);
        $this->assertSame($first['state'], $second['state']);
    }

    public function test_a_list_on_one_page_has_nothing_to_load(): void
    {
        $this->get('/events')->assertOk()->assertDontSee('data-list-more', false);
    }

    public function test_the_home_page_loads_the_days_after_its_last_one(): void
    {
        $this->events(1);
        Event::factory()->create(['start_at' => now()->addDays(30), 'end_at' => null]);
        EventDateRange::forget();

        $home = $this->page('/');
        $this->assertStringContainsString('/events/upcoming/', $home['next']);

        // no day is on both
        $days = fn (string $url): array => preg_match_all('/<section id="(day-[\d-]+)"/', (string) $this->get($url)->getContent(), $found) ? $found[1] : [];
        $this->assertCount($home['rows'], $days('/'));
        $this->assertSame([], array_intersect($days('/'), $days($home['next'])));
        $this->assertSame($home['rows'], $this->page($home['next'])['rows']);
    }

    public function test_the_last_days_have_nothing_after_them(): void
    {
        Event::query()->delete();
        $this->events(1);

        EventDateRange::forget();
        $url = '/';
        for ($step = 0; $url !== '' && $step < 300; $step++) {
            $url = $this->page($url)['next'];
        }

        $this->assertSame('', $url);
    }

    public function test_the_last_page_has_no_next_page(): void
    {
        $this->events(7);

        $this->assertSame('', $this->page('/events?limit=5&page=2')['next']);
    }

    public function test_the_state_changes_with_the_order_the_filters_and_the_page_size(): void
    {
        $this->events(25);

        $states = array_map(fn (string $query): string => $this->page('/events?'.$query)['state'], [
            'limit=5&sort=events.start_at&direction=asc',
            'limit=5&sort=events.start_at&direction=desc',
            'limit=5&sort=events.name&direction=desc',
            'limit=10',
            'filters[name]=Show',
        ]);

        $this->assertCount(5, array_unique($states));
    }

    public function test_events_at_the_same_time_each_show_once_across_the_pages(): void
    {
        $ids = $this->events(23);

        foreach (['asc', 'desc'] as $direction) {
            $seen = [];
            for ($page = 1; $page <= 5; $page++) {
                $html = $this->get("/events?limit=5&sort=events.start_at&direction={$direction}&page={$page}")->assertOk()->getContent();
                preg_match_all('/id="event-card-(\d+)"/', $html, $matches);
                array_push($seen, ...array_map('intval', $matches[1]));
            }

            // the id settles a tie, in the direction of the sort
            $this->assertSame($direction === 'asc' ? $ids : array_reverse($ids), $seen, $direction);
        }
    }

    public function test_a_tags_events_at_the_same_time_still_go_by_name(): void
    {
        $tag = Tag::factory()->create();
        $start = now()->addDays(3)->startOfHour();
        foreach (['Bravo', 'Alpha', 'Charlie'] as $name) {
            Event::factory()->create(['name' => $name.' night', 'start_at' => $start, 'end_at' => null])->tags()->attach($tag->id);
        }

        $this->get('/events/tag/'.$tag->slug)->assertOk()->assertSeeInOrder(['Alpha night', 'Bravo night', 'Charlie night']);
    }

    /** @return array<int, int> the ids, lowest first */
    private function events(int $count): array
    {
        $venue = Entity::factory()->venue()->create();
        $user = User::factory()->create();

        return Event::factory()->count($count)
            ->sequence(fn ($sequence) => ['name' => 'Show '.$sequence->index])
            ->create([
                'start_at' => now()->addDays(3)->startOfHour(),
                'end_at' => null,
                'event_type_id' => 1,
                'venue_id' => $venue->id,
                'promoter_id' => $venue->id,
                'created_by' => $user->id,
                'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            ])->pluck('id')->sort()->values()->all();
    }

    private function fillLists(): void
    {
        $this->events(7);
        $user = User::factory()->create();
        $public = ['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'created_by' => $user->id];
        Series::factory()->count(7)->create($public + ['cancelled_at' => null]);
        Entity::factory()->count(7)->create();
        Tag::factory()->count(12)->create();
        Thread::factory()->count(7)->create($public);
        Blog::factory()->count(7)->create($public);
    }

    /** @return array{rows: int, state: string, next: string} */
    private function page(string $url): array
    {
        $dom = new DOMDocument();
        @$dom->loadHTML((string) $this->get($url)->assertOk()->getContent());
        $xpath = new DOMXPath($dom);

        $items = $xpath->query('//*[@data-list-items]');
        $more = $xpath->query('//*[@data-list-more]');
        $this->assertNotFalse($items);
        $this->assertNotFalse($more);
        $this->assertCount(1, $items, $url);
        $this->assertCount(1, $more, $url);
        $list = $items->item(0);
        $loader = $more->item(0);
        $this->assertInstanceOf(DOMElement::class, $list);
        $this->assertInstanceOf(DOMElement::class, $loader);

        return [
            'rows' => (int) $xpath->evaluate('count(./*)', $list),
            'state' => $list->getAttribute('data-list-items'),
            'next' => $loader->getAttribute('data-next'),
        ];
    }
}
