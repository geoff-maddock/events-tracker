<?php

namespace Tests\Feature;

use App\Filters\HasPhotoFilter;
use App\Models\Entity;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Photo;
use App\Models\Series;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The "has a photo" filter of the event, entity and series lists, on the web
 * and in the API (#2461).
 */
class HasPhotoFilterTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();

        // a prefix no generated name contains: "ZZ" also found "Lizzie"
        $event = $this->publicEvent('Zqx Pictured Event');
        $event->photos()->attach(Photo::factory()->create(['is_primary' => 1])->id);
        $this->publicEvent('Zqx Bare Event');

        $entity = Entity::factory()->create(['name' => 'Zqx Pictured Entity']);
        // any linked photo counts, primary or not
        $entity->photos()->attach(Photo::factory()->create(['is_primary' => 0])->id);
        Entity::factory()->create(['name' => 'Zqx Bare Entity']);

        $series = $this->publicSeries('Zqx Pictured Series');
        $series->photos()->attach(Photo::factory()->create(['is_primary' => 1])->id);
        $this->publicSeries('Zqx Bare Series');
    }

    private function publicEvent(string $name): Event
    {
        return Event::factory()->create([
            'name' => $name,
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'event_type_id' => EventType::query()->value('id'),
            'start_at' => now()->addDays(3),
        ]);
    }

    private function publicSeries(string $name): Series
    {
        return Series::factory()->create([
            'name' => $name,
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
        ]);
    }

    /**
     * @return array<string, array{mixed, ?bool}>
     */
    public static function values(): array
    {
        return [
            'one' => ['1', true],
            'true' => ['TRUE', true],
            'yes' => ['yes', true],
            'zero' => ['0', false],
            'false' => ['false', false],
            'no' => [' No ', false],
            'empty' => ['', null],
            'null' => [null, null],
            'junk' => ['maybe', null],
            'array' => [['0'], null],
        ];
    }

    #[DataProvider('values')]
    public function test_values_are_read_as_with_without_or_neither(mixed $value, ?bool $expected): void
    {
        $this->assertSame($expected, HasPhotoFilter::parse($value));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function apiLists(): array
    {
        return [
            'events' => ['/api/events', 'Event'],
            'entities' => ['/api/entities', 'Entity'],
            'series' => ['/api/series', 'Series'],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function apiNames(string $url, string $value): array
    {
        $token = User::factory()->create(['user_status_id' => UserStatus::ACTIVE])->createToken('test')->plainTextToken;
        $response = $this->withToken($token)
            ->getJson($url.'?'.http_build_query(['filters' => ['name' => 'Zqx', 'has_photo' => $value], 'limit' => 100]));
        $response->assertOk();

        return collect($response->json('data'))->pluck('name')->sort()->values()->all();
    }

    #[DataProvider('apiLists')]
    public function test_api_lists_only_records_without_a_photo(string $url, string $kind): void
    {
        $this->assertSame(["Zqx Bare {$kind}"], $this->apiNames($url, '0'));
    }

    #[DataProvider('apiLists')]
    public function test_api_lists_only_records_with_a_photo(string $url, string $kind): void
    {
        $this->assertSame(["Zqx Pictured {$kind}"], $this->apiNames($url, '1'));
    }

    #[DataProvider('apiLists')]
    public function test_api_ignores_a_value_it_does_not_know(string $url, string $kind): void
    {
        $this->assertSame(["Zqx Bare {$kind}", "Zqx Pictured {$kind}"], $this->apiNames($url, 'maybe'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function webLists(): array
    {
        return [
            'events' => ['events.filter', 'Event'],
            'entities' => ['entities.filter', 'Entity'],
            'series' => ['series.filter', 'Series'],
        ];
    }

    private function filterWebList(string $route, string $value): TestResponse
    {
        return $this->post(route($route), ['filters' => ['has_photo' => $value]])->assertOk();
    }

    #[DataProvider('webLists')]
    public function test_web_list_shows_only_records_without_a_photo(string $route, string $kind): void
    {
        $this->filterWebList($route, 'no')
            ->assertSee("Zqx Bare {$kind}")
            ->assertDontSee("Zqx Pictured {$kind}")
            ->assertSee('name="filters[has_photo]"', false)
            ->assertSee('No photo</span>', false);
    }

    #[DataProvider('webLists')]
    public function test_web_list_shows_only_records_with_a_photo(string $route, string $kind): void
    {
        $this->filterWebList($route, 'yes')
            ->assertSee("Zqx Pictured {$kind}")
            ->assertDontSee("Zqx Bare {$kind}");
    }

    public function test_calendar_feed_reads_the_filter(): void
    {
        $response = $this->getJson('/calendar?'.http_build_query([
            'start' => now()->subDay()->toDateString(),
            'end' => now()->addDays(10)->toDateString(),
            'filters' => ['has_photo' => 'no'],
        ]));

        $response->assertOk();
        $titles = collect($response->json())->pluck('title');
        $this->assertTrue($titles->contains('Zqx Bare Event'));
        $this->assertFalse($titles->contains('Zqx Pictured Event'));
    }
}
